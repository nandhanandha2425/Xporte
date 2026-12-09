<?php

namespace App\Domain\Quotations;

use App\Enums\OfferStatus;
use App\Enums\QuotationSource;
use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Models\QuotationTrackingToken;
use App\Models\User;
use App\Settings\QuotationSettings;
use App\Support\Database\DatabaseContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

final class GuestTracking
{
    public const string SESSION_GRANT = 'quotation_tracking.grant';

    public const string TOKEN_PATTERN = 'qt1_[A-Za-z0-9_-]{43}';

    public function __construct(
        private readonly DatabaseContext $context,
        private readonly QuotationSettings $settings,
    ) {}

    /** Issue a new link after email verification or an authorized renewal, replacing previous links. */
    public function issue(Quotation $quotation): string
    {
        return $this->context->asSystem(fn () => DB::transaction(function () use ($quotation): string {
            $record = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->canTrack($record), 404);

            $this->revokeTokens($record->trackingTokens()->getQuery(), 'link_replaced');

            $token = 'qt1_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $record->trackingTokens()->create([
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays($this->settings->tracking_link_days),
            ]);

            return rtrim((string) config('app.url'), '/').route('storefront.quote.track', absolute: false).'#t='.$token;
        }));
    }

    /** Replace a bearer token with the internal grant ID stored only in the server-side session. */
    public function exchange(#[SensitiveParameter] string $token, ?User $viewer): ?int
    {
        if (preg_match('/\A'.self::TOKEN_PATTERN.'\z/D', $token) !== 1) {
            return null;
        }

        $hash = hash('sha256', $token);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($hash, $viewer): ?int {
            $grant = $this->active()->where('token_hash', $hash)->first();
            if ($grant === null || $grant->quotation === null || ! $this->mayView($grant->quotation, $viewer)) {
                return null;
            }

            // Check again when writing so revocation between selection and exchange wins.
            $updated = $this->active()->whereKey($grant->id)->update(['last_used_at' => now()]);

            return $updated === 1 ? $grant->id : null;
        }));
    }

    public function quotation(int $grantId, ?User $viewer, bool $lock = false): ?Quotation
    {
        return $this->context->asSystem(function () use ($grantId, $viewer, $lock): ?Quotation {
            $query = $this->active()->whereKey($grantId);
            $grant = ($lock ? $query->lockForUpdate() : $query)->first();
            $quotation = $grant?->quotation;

            return $quotation !== null && $this->mayView($quotation, $viewer)
                ? $quotation->load(['items', 'offers' => fn ($query) => $query
                    ->whereIn('status', [OfferStatus::Sent, OfferStatus::Accepted, OfferStatus::Expired])
                    ->latest('revision')->limit(1)])
                : null;
        });
    }

    public function renewable(string $code, #[SensitiveParameter] string $email, ?User $viewer): ?Quotation
    {
        return $this->context->asSystem(function () use ($code, $email, $viewer): ?Quotation {
            $quotation = Quotation::query()
                ->where('code', Str::upper(trim($code)))
                ->whereRaw('lower(contact_email) = ?', [Str::lower(trim($email))])
                ->first();

            return $quotation !== null && $this->mayView($quotation, $viewer) ? $quotation : null;
        });
    }

    public function revoke(Quotation $quotation, string $reason): void
    {
        $this->context->asSystem(fn () => DB::transaction(function () use ($quotation, $reason): void {
            $record = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->first();
            if ($record !== null) {
                $this->revokeTokens($record->trackingTokens()->getQuery(), $reason);
            }
        }));
    }

    public function revokeForCustomer(User $customer, string $reason): void
    {
        $this->context->asSystem(fn () => $this->revokeTokens(
            QuotationTrackingToken::query()->whereIn('quotation_id', Quotation::query()
                ->select('id')->where('customer_id', $customer->id)),
            $reason,
        ));
    }

    /** @return Builder<QuotationTrackingToken> */
    private function active(): Builder
    {
        return QuotationTrackingToken::query()->with('quotation.customer')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now());
    }

    private function mayView(Quotation $quotation, ?User $viewer): bool
    {
        return $this->canTrack($quotation)
            && ($viewer === null || ($viewer->isActive() && $viewer->isCustomer() && $viewer->id === $quotation->customer_id));
    }

    private function canTrack(Quotation $quotation): bool
    {
        return $quotation->source === QuotationSource::Guest
            && $quotation->status !== QuotationStatus::PendingVerification
            && $quotation->closed_at === null
            && $quotation->verified_at !== null
            && $quotation->customer?->isActive() === true
            && $quotation->customer->isCustomer();
    }

    /** @param Builder<QuotationTrackingToken> $query */
    private function revokeTokens(Builder $query, string $reason): void
    {
        $query->whereNull('revoked_at')->update([
            'revoked_at' => now(),
            'revoked_reason' => $reason,
        ]);
    }
}
