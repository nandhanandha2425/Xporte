<?php

namespace App\Domain\Quotations;

use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Moderation\RejectedUpload;
use App\Domain\Moderation\UploadType;
use App\Domain\Security\EmailOtp;
use App\Domain\Security\OtpResult;
use App\Domain\Security\QuotationSpamGuard;
use App\Enums\AccountType;
use App\Enums\OfferingType;
use App\Enums\OtpPurpose;
use App\Enums\QuotationSource;
use App\Enums\QuotationStatus;
use App\Enums\UserStatus;
use App\Jobs\SendQuotationReceipt;
use App\Models\Quotation;
use App\Models\User;
use App\Settings\QuotationSettings;
use App\Support\Auth\AuthRequirements;
use App\Support\Database\DatabaseContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final class SubmissionService
{
    public function __construct(
        private readonly DatabaseContext $context,
        private readonly QuotationIdempotency $idempotency,
        private readonly QuotationSpamGuard $spam,
        private readonly OfferingEligibility $eligibility,
        private readonly QuotationWorkflow $workflow,
        private readonly EmailOtp $otp,
        private readonly QuarantineUploads $uploads,
        private readonly QuotationSettings $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $input  Validated quote form fields
     * @return array{id: int, code: ?string, pending: bool, warning: ?string}
     */
    public function submit(
        ?User $actor,
        string $scope,
        #[SensitiveParameter] array $input,
        #[SensitiveParameter] ?string $ip,
        ?UploadedFile $file,
    ): array {
        abort_if($actor !== null && (! $actor->isActive() || ! $actor->isCustomer()), 403);
        $email = mb_strtolower(trim($actor === null ? (string) $input['email'] : $actor->email));
        $phone = preg_replace('/\D/', '', (string) $input['phone']);
        $phone = $phone === null || $phone === '' ? null : '+91'.substr($phone, -10);
        $proof = array_diff_key($input, array_flip(['key', 'started', 'challenge', 'website']));
        $proof['file_hash'] = $file ? hash_file('sha256', $file->getPathname()) : null;
        ksort($proof);

        /** @var array{id: int, code: ?string, pending: bool, warning: ?string} $result */
        $result = $this->idempotency->run($scope, 'submit', (string) $input['key'], $this->digest($proof), function () use (
            $actor, $scope, $input, $ip, $file, $email, $phone,
        ): array {
            $slug = $input['product'] ?? null;
            $productName = trim((string) ($input['product_name'] ?? ''));
            $this->spam->admit(
                $scope, (string) $input['started'], (string) ($input['challenge'] ?? ''), $email, $phone, $ip,
                (string) ($slug ?? mb_strtolower($productName)), $actor === null, filled($input['website'] ?? null),
            );

            $this->lockEmail($email);
            $account = User::query()->where('email', $email)->lockForUpdate()->first();
            $this->checkCustomer($account);
            abort_if($actor !== null && $account?->id !== $actor->id, 403);

            $expectedBy = isset($input['expected_by']) ? Carbon::parse((string) $input['expected_by']) : null;
            $quantity = (int) $input['quantity'];
            $type = OfferingType::tryFrom((string) ($input['offering'] ?? ''));
            if (is_string($slug)) {
                if ($type === null) {
                    throw ValidationException::withMessages(['offering' => 'Select an available sourcing type.']);
                }
                $item = $this->eligibility->forSubmission($slug, $type, $quantity, $expectedBy);
            } else {
                $item = ['product_name' => $productName, 'quantity' => $quantity, 'unit' => 'piece', 'offering_type' => $type?->value, 'warning' => null];
            }
            if (! AuthRequirements::requireEmailVerification()) {
                if ($account === null) {
                    User::query()->insertOrIgnore([
                        'name' => trim((string) $input['name']),
                        'email' => $email,
                        'phone' => $phone,
                        'account_type' => AccountType::Customer->value,
                        'status' => UserStatus::Active->value,
                        'is_guest' => true,
                        'email_verified_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $account = User::query()->where('email', $email)->lockForUpdate()->sole();
                    $this->checkCustomer($account);
                } elseif ($account->email_verified_at === null) {
                    $account->forceFill(['email_verified_at' => now()])->save();
                }
            }

            $pending = AuthRequirements::requireEmailVerification() && ($actor === null || $account->email_verified_at === null);

            // A guest's unverified submission cannot modify an existing verified quotation.
            $duplicate = ! $pending ? $this->recentRequest($email, $item) : null;
            if ($duplicate instanceof Quotation) {
                $this->mergeDetails($duplicate, $input, $file);

                return $this->result($duplicate, $item['warning']);
            }

            $destination = (string) $input['destination'];
            $spamScore = $this->spam->score($item['product_name'], $input['requirements'] ?? null);
            $quotation = new Quotation([
                'contact_name' => trim((string) $input['name']),
                'contact_company' => $input['company'] ?? null,
                'contact_email' => $email,
                'contact_phone' => $phone,
                'contact_gstin' => $input['gstin'] ?? null,
                'delivery_city' => $input['city'] ?? null,
                'delivery_state_code' => $destination === 'international' ? null : $destination,
                'delivery_pincode' => $input['pincode'] ?? null,
                'delivery_country_code' => $destination === 'international' ? strtoupper((string) $input['country']) : 'IN',
                'expected_by' => $expectedBy,
                'requirements' => $input['requirements'] ?? null,
                'target_budget' => $input['budget'] ?? null,
            ]);
            $quotation->forceFill([
                'customer_id' => $actor?->id,
                'status' => QuotationStatus::PendingVerification,
                'source' => $actor === null ? QuotationSource::Guest : QuotationSource::Customer,
                'ip_hash' => $ip === null ? null : $this->spam->hash('ip', $ip),
                'spam_score' => $spamScore,
                'flagged_spam' => $spamScore >= 3,
            ])->save();
            $quotation->items()->create([
                ...array_diff_key($item, ['warning' => true]),
                'customer_id' => $actor?->id,
                'variant_notes' => isset($input['variants']) ? implode(', ', (array) $input['variants']) : null,
            ]);
            $this->storeFile($quotation, $file);

            if ($pending) {
                DB::afterCommit(fn () => $this->sendCode($quotation, $ip));
            } elseif ($account !== null) {
                $quotation = $this->workflow->activate($quotation, $account);
                SendQuotationReceipt::dispatch($quotation->id, $actor === null)->afterCommit();
            }

            return $this->result($quotation, $item['warning']);
        });

        return $result;
    }

    public function sendCode(Quotation $quotation, ?string $ip): OtpResult
    {
        return $this->otp->send($quotation->contact_email, OtpPurpose::QuotationVerification, $quotation, $ip);
    }

    public function getPending(int $id, ?User $actor): ?Quotation
    {
        return $this->context->asSystem(fn (): ?Quotation => Quotation::query()->whereKey($id)
            ->where('status', QuotationStatus::PendingVerification)
            ->where('customer_id', $actor?->id)
            ->where('created_at', '>', now()->subHours($this->settings->unverified_retention_hours))
            ->first());
    }

    /** @return array{code: ?string, result: string} */
    public function verify(?User $actor, string $scope, int $id, string $key, #[SensitiveParameter] string $code, #[SensitiveParameter] ?string $ip = null): array
    {
        /** @var array{code: ?string, result: string} $result */
        $result = $this->idempotency->run($scope, 'verify', $key, $this->digest([$id, $code]), function () use ($actor, $id, $code, $ip): array {
            $quotation = $this->getPending($id, $actor);
            abort_unless($quotation instanceof Quotation, 404);
            $this->lockEmail($quotation->contact_email);
            $locked = Quotation::query()->whereKey($quotation->id)->where('status', QuotationStatus::PendingVerification)
                ->lockForUpdate()->firstOrFail();
            $customer = User::query()->where('email', $locked->contact_email)->lockForUpdate()->first();
            $this->checkCustomer($customer);
            abort_if($actor !== null && $actor->id !== $customer?->id, 403);
            $check = $this->otp->verify($locked->contact_email, OtpPurpose::QuotationVerification, $code, $locked, $ip);
            if ($check !== OtpResult::Verified) {
                // Commit the attempt count along with its replay result.
                return ['code' => null, 'result' => $check->value];
            }

            if ($customer === null) {
                User::query()->insertOrIgnore([
                    'name' => $locked->contact_name,
                    'email' => $locked->contact_email,
                    'phone' => $locked->contact_phone,
                    'account_type' => AccountType::Customer->value,
                    'status' => UserStatus::Active->value,
                    'is_guest' => true,
                    'email_verified_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $customer = User::query()->where('email', $locked->contact_email)->lockForUpdate()->sole();
                $this->checkCustomer($customer);
            }

            if ($customer->email_verified_at === null) {
                $customer->forceFill(['email_verified_at' => now()])->save();
            }

            $item = $locked->items()->firstOrFail();
            $duplicate = $this->recentRequest($locked->contact_email, [
                'product_id' => $item->product_id, 'product_name' => $item->product_name, 'offering_type' => $item->offering_type?->value,
            ]);
            if ($duplicate instanceof Quotation) {
                $this->mergeDetails($duplicate, ['requirements' => $locked->requirements], null);
                $locked->media()->update(['model_id' => $duplicate->id, 'customer_id' => $customer->id]);
                $locked->delete();
                $active = $duplicate;
            } else {
                $active = $this->workflow->activate($locked, $customer);
            }

            SendQuotationReceipt::dispatch($active->id, $actor === null)->afterCommit();

            return ['code' => $active->code, 'result' => OtpResult::Verified->value];
        });

        return $result;
    }

    private function checkCustomer(?User $account): void
    {
        if ($account !== null && (! $account->isCustomer() || ! $account->isActive())) {
            throw ValidationException::withMessages(['email' => 'This address cannot be used for a buyer quotation.']);
        }
    }

    private function lockEmail(string $email): void
    {
        $this->idempotency->lock('quote-email:'.$this->spam->hash('email', $email));
    }

    private function storeFile(Quotation $quotation, ?UploadedFile $file): void
    {
        if ($file === null) {
            return;
        }

        try {
            $type = UploadType::verify($file->getPathname(), $file->getClientOriginalName());
            $collection = in_array($type, [UploadType::Jpeg, UploadType::Png, UploadType::Webp], true) ? 'reference_images' : 'specifications';
            $this->uploads->store($quotation, $file, $collection);
        } catch (RejectedUpload $error) {
            throw ValidationException::withMessages(['attachment' => $error->getMessage()]);
        }
    }

    /** @param array<string, mixed> $item */
    private function recentRequest(string $email, array $item): ?Quotation
    {
        return Quotation::query()->where('contact_email', $email)
            ->whereIn('status', [QuotationStatus::New, QuotationStatus::UnderReview])
            ->where('created_at', '>=', now()->subMinutes($this->settings->duplicate_window_minutes))
            ->whereHas('items', function ($query) use ($item): void {
                $query->where('offering_type', $item['offering_type'] ?? null)->where('product_id', $item['product_id'] ?? null);
                if (($item['product_id'] ?? null) === null) {
                    $query->whereRaw('lower(product_name) = ?', [mb_strtolower((string) $item['product_name'])]);
                }
            })
            ->latest('id')->lockForUpdate()->first();
    }

    /** @param array<string, mixed> $input */
    private function mergeDetails(Quotation $quote, array $input, ?UploadedFile $file): void
    {
        $incoming = trim((string) ($input['requirements'] ?? ''));
        if ($incoming !== '' && ! str_contains((string) $quote->requirements, $incoming)) {
            $requirements = mb_substr(trim($quote->requirements."\n\n".$incoming), 0, 8000);
            $score = $this->spam->score('', $requirements);
            $quote->forceFill([
                'requirements' => $requirements,
                'spam_score' => max($score, (int) $quote->spam_score),
                'flagged_spam' => $quote->flagged_spam || $score >= 3,
                'lock_version' => $quote->lock_version + 1,
            ])->save();
        }
        $this->storeFile($quote, $file);
    }

    /** @param array<mixed> $input */
    private function digest(array $input): string
    {
        return $this->spam->hash('idem', json_encode($input, JSON_THROW_ON_ERROR));
    }

    /** @return array{id: int, code: ?string, pending: bool, warning: ?string} */
    private function result(Quotation $quote, ?string $warning): array
    {
        return ['id' => $quote->id, 'code' => $quote->code, 'pending' => $quote->status === QuotationStatus::PendingVerification, 'warning' => $warning];
    }
}
