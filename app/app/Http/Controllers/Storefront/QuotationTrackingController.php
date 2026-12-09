<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Quotations\GuestTracking;
use App\Domain\Quotations\OfferDecisions;
use App\Domain\Quotations\OfferDelivery;
use App\Domain\Quotations\WorkspaceOperations;
use App\Domain\Security\EmailOtp;
use App\Domain\Security\OtpResult;
use App\Enums\OfferStatus;
use App\Enums\OtpPurpose;
use App\Enums\QuotationStatus;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\User;
use App\Notifications\QuotationTrackingRenewed;
use App\Support\Auth\AuthRequirements;
use App\Support\Database\DatabaseContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class QuotationTrackingController
{
    private const string GRANT = GuestTracking::SESSION_GRANT;

    private const string RENEWAL = 'quotation_tracking.renewal';

    private const string DECISION = 'quotation_tracking.decision';

    public function show(Request $request, GuestTracking $tracking, WorkspaceOperations $workspace, DatabaseContext $context): Response
    {
        $quotation = $this->trackedQuotation($request, $tracking);
        if ($quotation === null) {
            $request->session()->forget([self::GRANT, self::DECISION]);
        }
        $offer = $quotation?->offers->first();
        $decision = $request->session()->get(self::DECISION);
        $messages = $quotation === null
            ? collect()
            : $context->asSystem(fn () => $quotation->customer !== null ? $workspace->customerMessages($quotation, $quotation->customer) : collect());

        return response()->view('storefront.quote.tracking', [
            'quotation' => $quotation,
            'offer' => $offer,
            'messages' => $messages,
            'canDecide' => $quotation !== null && $offer !== null && $this->canDecide($quotation, $offer),
            'pendingDecision' => is_array($decision) && $offer !== null && $decision['offer'] === $offer->id && $decision['expires'] > now()->timestamp
                ? QuotationStatus::tryFrom($decision['action']) : null,
            'renewing' => $request->session()->has(self::RENEWAL),
        ])->withHeaders([
            'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'",
        ]);
    }

    public function exchange(Request $request, GuestTracking $tracking): JsonResponse|RedirectResponse
    {
        $allowed = $this->attempt($request, 'exchange', 12, 60);
        $token = ($request->isJson() ? $request->json()->all() : $request->request->all())['token'] ?? null;
        $grant = $allowed && is_string($token) ? $tracking->exchange($token, $this->viewer($request)) : null;
        if ($grant === null) {
            $request->session()->forget([self::GRANT, self::DECISION]);
            $message = 'This tracking link could not be opened. Request a new link and try again.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], $allowed ? 422 : 429)
                : to_route('storefront.quote.track')->with('tracking_error', $message);
        }

        $request->session()->regenerate(destroy: true);
        $request->session()->put(self::GRANT, $grant);
        $request->session()->forget([self::RENEWAL, self::DECISION]);

        return $request->expectsJson()
            ? response()->json(['url' => route('storefront.quote.track', absolute: false)])
            : to_route('storefront.quote.track');
    }

    public function revoke(Request $request, GuestTracking $tracking): RedirectResponse
    {
        $grant = $request->session()->pull(self::GRANT);
        $request->session()->forget(self::DECISION);
        $quotation = is_int($grant) ? $tracking->quotation($grant, $this->viewer($request)) : null;
        if ($quotation !== null) {
            $tracking->revoke($quotation, 'customer_revoked');
        }

        return to_route('storefront.quote.track')->with('tracking_status', 'Tracking access has been cleared.');
    }

    public function renew(Request $request, GuestTracking $tracking, EmailOtp $otp): RedirectResponse
    {
        $input = Validator::make($request->only('code', 'email'), [
            'code' => ['required', 'string', 'regex:/\AQT-[0-9]{1,17}\z/i'],
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);
        if (! $this->attempt($request, 'renew', 8, 900) || $input->fails()) {
            return to_route('storefront.quote.track')->with('tracking_error', 'Enter a valid quotation number and email, or try again later.');
        }

        $details = $input->validated();
        $quotation = $tracking->renewable($details['code'], $details['email'], $this->viewer($request));
        if (! AuthRequirements::requireEmailVerification() && $quotation !== null) {
            return redirect()->to($tracking->issue($quotation));
        }

        $request->session()->put(self::RENEWAL, ['id' => $quotation?->id, 'expires' => now()->addMinutes(15)->timestamp]);
        if ($quotation !== null) {
            $otp->send($quotation->contact_email, OtpPurpose::TrackingRenewal, $quotation, $request->ip());
        }

        return to_route('storefront.quote.track')->with('tracking_status', 'If the details match an active request, we’ve emailed a verification code.');
    }

    public function verifyRenewal(Request $request, GuestTracking $tracking, EmailOtp $otp, DatabaseContext $context): RedirectResponse
    {
        $renewal = $request->session()->get(self::RENEWAL);
        $code = $request->input('verification_code');
        if (! is_array($renewal) || now()->timestamp >= $renewal['expires'] || ! is_int($renewal['id'])
            || ! is_string($code) || preg_match('/\A[0-9]{6}\z/', $code) !== 1
            || ! $this->attempt($request, 'verify', 12, 900)) {
            return $this->invalidRenewal();
        }

        $viewer = $this->viewer($request);
        $ip = $request->ip();
        $verified = $context->asSystem(fn () => DB::transaction(function () use ($renewal, $viewer, $tracking, $otp, $code, $ip): bool {
            $quotation = Quotation::query()->whereKey($renewal['id'])->lockForUpdate()->first();
            if ($quotation === null
                || $tracking->renewable((string) $quotation->code, $quotation->contact_email, $viewer) === null
                || $otp->verify($quotation->contact_email, OtpPurpose::TrackingRenewal, $code, $quotation, $ip) !== OtpResult::Verified) {
                return false;
            }

            $url = $tracking->issue($quotation);
            Notification::route('mail', $quotation->contact_email)->notify(new QuotationTrackingRenewed($url));

            return true;
        }));
        if (! $verified) {
            return $this->invalidRenewal();
        }

        $request->session()->forget([self::RENEWAL, self::GRANT, self::DECISION]);

        return to_route('storefront.quote.track')->with('tracking_status', 'Your new tracking link has been emailed to you.');
    }

    public function downloadOffer(Request $request, int $offer, GuestTracking $tracking, OfferDelivery $delivery): StreamedResponse
    {
        [$quotation, $current] = $this->trackedOffer($request, $tracking, $offer);
        $customer = $quotation->customer;
        abort_unless($customer instanceof User, 404);

        return $delivery->download($current, $customer);
    }

    public function sendDecisionCode(
        Request $request,
        int $offer,
        GuestTracking $tracking,
        EmailOtp $otp,
        OfferDecisions $decisions,
        DatabaseContext $context,
    ): RedirectResponse {
        [$quotation, $current] = $this->trackedOffer($request, $tracking, $offer);
        $action = $request->input('decision');
        if (! $this->canDecide($quotation, $current) || ! in_array($action, [QuotationStatus::Accepted->value, QuotationStatus::Rejected->value], true)
            || ! $this->attempt($request, 'offer-decision-send', 8, 900)) {
            return $this->invalidDecision();
        }

        if (! AuthRequirements::requireEmailVerification()) {
            try {
                $recorded = $context->asSystem(fn () => DB::transaction(function () use ($request, $quotation, $offer, $tracking, $action, $decisions): bool {
                    Quotation::query()->lockForUpdate()->findOrFail($quotation->id);
                    [$currentQuote, $currentOffer] = $this->trackedOffer($request, $tracking, $offer, lock: true);
                    $customer = $currentQuote->customer;
                    if ($customer === null || ! $this->canDecide($currentQuote, $currentOffer)) {
                        return false;
                    }

                    $decisions->record($customer, $currentQuote, $currentOffer, QuotationStatus::from($action), (string) Str::uuid());

                    return true;
                }));
            } catch (ValidationException|ConflictHttpException) {
                return $this->invalidDecision();
            }

            return $recorded
                ? to_route('storefront.quote.track')->with('tracking_status', 'Your decision was recorded.')
                : $this->invalidDecision();
        }

        if ($otp->send($quotation->contact_email, OtpPurpose::OfferDecision, $current, $request->ip()) !== OtpResult::Sent) {
            return to_route('storefront.quote.track')->with('tracking_error', 'Wait before requesting another code, or use the code you already received.');
        }
        $request->session()->put(self::DECISION, [
            'offer' => $offer,
            'action' => $action,
            'expires' => now()->addMinutes(15)->timestamp,
            'key' => (string) Str::uuid(),
        ]);

        return to_route('storefront.quote.track')->with('tracking_status', 'Enter the verification code emailed to you to confirm your decision.');
    }

    public function verifyDecision(
        Request $request,
        int $offer,
        GuestTracking $tracking,
        EmailOtp $otp,
        OfferDecisions $decisions,
        DatabaseContext $context,
    ): RedirectResponse {
        [$quotation] = $this->trackedOffer($request, $tracking, $offer);
        $challenge = $request->session()->get(self::DECISION);
        $code = $request->input('verification_code');
        if (! is_array($challenge) || $challenge['offer'] !== $offer || $challenge['expires'] <= now()->timestamp
            || ! is_string($code) || preg_match('/\A[0-9]{6}\z/', $code) !== 1
            || ! $this->attempt($request, 'offer-decision-verify', 12, 900)) {
            return $this->invalidDecision();
        }

        try {
            $verified = $context->asSystem(fn () => DB::transaction(function () use ($request, $quotation, $offer, $tracking, $otp, $code, $challenge, $decisions): bool {
                Quotation::query()->lockForUpdate()->findOrFail($quotation->id);
                [$currentQuote, $currentOffer] = $this->trackedOffer($request, $tracking, $offer, lock: true);
                $customer = $currentQuote->customer;
                if ($customer === null || ! $this->canDecide($currentQuote, $currentOffer)
                    || $otp->verify($currentQuote->contact_email, OtpPurpose::OfferDecision, $code, $currentOffer, $request->ip()) !== OtpResult::Verified) {
                    return false;
                }

                $decisions->record($customer, $currentQuote, $currentOffer, QuotationStatus::from($challenge['action']), $challenge['key']);

                return true;
            }));
        } catch (ValidationException|ConflictHttpException) {
            return $this->invalidDecision();
        }

        if (! $verified) {
            return $this->invalidDecision();
        }

        $request->session()->forget(self::DECISION);

        return to_route('storefront.quote.track')->with('tracking_status', 'Your decision was recorded.');
    }

    private function trackedQuotation(Request $request, GuestTracking $tracking, bool $lock = false): ?Quotation
    {
        $grant = $request->session()->get(self::GRANT);

        return is_int($grant) ? $tracking->quotation($grant, $this->viewer($request), $lock) : null;
    }

    /** @return array{Quotation, QuotationOffer} */
    private function trackedOffer(Request $request, GuestTracking $tracking, int $offer, bool $lock = false): array
    {
        $quotation = $this->trackedQuotation($request, $tracking, $lock);
        $current = $quotation?->offers->first();
        abort_unless($quotation instanceof Quotation && $current instanceof QuotationOffer && $current->id === $offer, 404);

        return [$quotation, $current];
    }

    private function canDecide(Quotation $quotation, QuotationOffer $offer): bool
    {
        return $quotation->status === QuotationStatus::QuoteSent && $offer->status === OfferStatus::Sent
            && $offer->valid_until !== null && $offer->valid_until->gte(today());
    }

    private function invalidDecision(): RedirectResponse
    {
        return to_route('storefront.quote.track')->with('tracking_error', 'Your decision could not be verified. Check the current offer and request a new code if needed.');
    }

    private function invalidRenewal(): RedirectResponse
    {
        return to_route('storefront.quote.track')->with('tracking_error', 'The code could not be verified. Try again or request a new code.');
    }

    private function viewer(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
    }

    private function attempt(Request $request, string $action, int $limit, int $decay): bool
    {
        $key = 'tracking:'.$action.':'.hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));

        return RateLimiter::increment($key, $decay) <= $limit;
    }
}
