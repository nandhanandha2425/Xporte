<?php

namespace App\Domain\Quotations;

use App\Domain\Security\SecureFiles;
use App\Enums\ModerationStatus;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Models\Media;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\User;
use App\Notifications\QuotationOfferSent;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

final class OfferDelivery
{
    public const string VERIFICATION_PATTERN = 'qp1_[a-f0-9]{64}';

    public function __construct(
        private readonly DatabaseContext $context,
        private readonly QuotationIdempotency $idempotency,
        private readonly QuotationWorkflow $workflow,
        private readonly OfferPdf $pdf,
        private readonly SecureFiles $files,
    ) {}

    public function send(User $staff, Quotation $quotation, QuotationOffer $draft, string $key): void
    {
        Gate::forUser($staff)->authorize('sendOffer', $quotation);
        $stored = null;

        try {
            $this->idempotency->run('staff:'.$staff->id, 'send-quotation', $key, hash('sha256', "$quotation->id:$draft->id"), function () use ($staff, $quotation, $draft, &$stored): array {
                $locked = Quotation::query()->lockForUpdate()->findOrFail($quotation->id);
                $offer = $locked->offers()->latest('revision')->lockForUpdate()->firstOrFail();
                $staff = User::query()->findOrFail($staff->id);
                Gate::forUser($staff)->authorize('sendOffer', $locked);
                if ($locked->lock_version !== $quotation->lock_version || $offer->id !== $draft->id
                    || $offer->lock_version !== $draft->lock_version || $offer->status !== OfferStatus::Draft || $offer->pdf_media_id !== null) {
                    throw new ConflictHttpException('The offer or quotation changed. Refresh before sending.');
                }

                $token = 'qp1_'.bin2hex(random_bytes(32));
                $url = rtrim((string) config('app.url'), '/').route('storefront.quotations.verify', ['token' => $token], absolute: false);
                $bytes = $this->pdf->render($offer, $url);
                $stored = $offer->addMediaFromString($bytes)->usingFileName($offer->number.'.pdf')
                    ->withProperties(['moderation_status' => ModerationStatus::Clean])->toMediaCollection('offer_pdfs', 'local');
                $offer->forceFill([
                    'pdf_media_id' => $stored->id,
                    'pdf_sha256' => hash('sha256', $bytes),
                    'verification_token_hash' => hash('sha256', $token),
                ])->save();
                $this->workflow->transition($locked, QuotationStatus::QuoteSent, $staff, offer: $offer);
                activity('quotation')->performedOn($offer)->causedBy($staff)->event('offer_sent')->log('Sent a quotation offer');

                $customer = $locked->customer;
                if ($customer?->isActive() && strcasecmp($customer->email, $locked->contact_email) === 0) {
                    $customer->notify((new QuotationOfferSent($offer->number, (string) $locked->code, $customer->is_guest))->afterCommit());
                }

                return ['offer_id' => $offer->id];
            });
        } catch (Throwable $exception) {
            if ($stored instanceof Media) {
                Storage::disk('local')->delete($stored->getPathRelativeToRoot());
            }

            throw $exception;
        }
    }

    public function preview(QuotationOffer $offer, User $staff): string
    {
        $quotation = $offer->quotation;
        abort_unless($quotation !== null && $offer->status === OfferStatus::Draft, 404);
        Gate::forUser($staff)->authorize('buildOffer', $quotation);

        return $this->pdf->render($offer);
    }

    public function download(QuotationOffer $offer, User $viewer): StreamedResponse
    {
        return $this->context->asSystem(function () use ($offer, $viewer): StreamedResponse {
            $quotation = $offer->quotation()->first();
            abort_unless($quotation !== null && $offer->sent_at !== null && $offer->pdf_sha256 !== null, 404);
            $viewer = User::query()->findOrFail($viewer->id);
            Gate::forUser($viewer)->authorize('downloadPdf', $quotation);
            $media = $offer->pdf()->first();
            abort_unless($media instanceof Media && $media->model_type === $offer->getMorphClass()
                && (int) $media->model_id === $offer->id && $media->disk === 'local'
                && $media->moderation_status === ModerationStatus::Clean, 404);
            $path = Storage::disk('local')->path($media->getPathRelativeToRoot());
            abort_unless(is_file($path) && hash_equals($offer->pdf_sha256, (string) hash_file('sha256', $path)), 404);
            $response = $this->files->response($media);
            activity('quotation')->performedOn($offer)->causedBy($viewer)->event('offer_pdf_downloaded')->log('Downloaded a quotation PDF');

            return $response;
        });
    }

    /** @return array{number: string, status: string, valid_until: ?string}|null */
    public function authenticity(#[SensitiveParameter] string $token): ?array
    {
        return $this->context->asSystem(function () use ($token): ?array {
            $offer = QuotationOffer::query()->where('verification_token_hash', hash('sha256', $token))
                ->whereNotNull('sent_at')->first(['number', 'status', 'valid_until']);
            if ($offer === null) {
                return null;
            }

            return [
                'number' => $offer->number,
                'status' => $offer->status === OfferStatus::Sent && $offer->valid_until?->isBefore(today()) ? 'Expired' : $offer->status->getLabel(),
                'valid_until' => $offer->valid_until?->format('j F Y'),
            ];
        });
    }
}
