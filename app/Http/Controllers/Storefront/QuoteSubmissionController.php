<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Quotations\SubmissionService;
use App\Domain\Security\EmailOtp;
use App\Domain\Security\OtpResult;
use App\Domain\Security\QuotationSpamGuard;
use App\Enums\OfferingType;
use App\Enums\OtpPurpose;
use App\Models\Quotation;
use App\Models\User;
use App\Support\Tax\IndianStates;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class QuoteSubmissionController
{
    public function store(Request $request, SubmissionService $submissions, QuotationSpamGuard $spam): JsonResponse|RedirectResponse
    {
        $buyer = self::buyer($request);
        $input = $request->validate([
            'key' => ['required', 'uuid'],
            'started' => ['required', 'string', 'max:2048'],
            'challenge' => ['nullable', 'string', 'max:2048'],
            'website' => ['nullable', 'string', 'max:255'],
            'product' => ['nullable', 'string', 'max:200'],
            'product_name' => ['required_without:product', 'nullable', 'string', 'max:200'],
            'offering' => ['nullable', Rule::enum(OfferingType::class)],
            'quantity' => ['required', 'integer', 'min:1', 'max:2000000000'],
            'variants' => ['nullable', 'array', 'max:12'],
            'variants.*' => ['nullable', 'string', 'max:100'],
            'destination' => ['required', Rule::in([...IndianStates::codes(), 'international'])],
            'country' => ['required_if:destination,international', 'nullable', 'string', 'regex:/^[A-Za-z]{2}$/', 'not_in:IN,in'],
            'city' => ['nullable', 'string', 'max:80'],
            'pincode' => ['nullable', 'string', 'max:10'],
            'expected_by' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'requirements' => ['nullable', 'string', 'max:4000'],
            'budget' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:160'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^(?:\\+91[ ]*)?[6-9](?:[ ]*[0-9]){9}$/', 'max:25'],
            'gstin' => ['nullable', 'string', 'max:15', 'regex:/^[0-9]{2}[A-Za-z0-9]{13}$/'],
            'attachment' => ['nullable', 'file', 'max:10240'],
        ]);
        unset($input['attachment']);
        $file = $request->file('attachment');
        if ($file instanceof UploadedFile && $file->getClientOriginalName() === '' && $file->getSize() === 0) {
            $file = null;
        }
        $result = $submissions->submit($buyer, self::scope($request, $spam), $input, $request->ip(), $file instanceof UploadedFile ? $file : null);

        if ($result['pending']) {
            $request->session()->put('quotation.pending', $result['id']);

            return $this->respond($request, 'storefront.quote.verify');
        }

        $request->session()->flash('quotation.receipt', ['code' => $result['code'], 'warning' => $result['warning']]);

        return $this->respond($request, 'storefront.quote.received');
    }

    public function verification(Request $request, SubmissionService $submissions): View
    {
        $quote = $this->pending($request, $submissions);

        return $this->pageOrFragment($request, 'verify', [
            'email' => $quote->contact_email,
            'key' => (string) Str::uuid(),
            'resendIn' => app(EmailOtp::class)->secondsUntilResend($quote->contact_email, OtpPurpose::QuotationVerification),
        ]);
    }

    public function verify(Request $request, SubmissionService $submissions, QuotationSpamGuard $spam): JsonResponse|RedirectResponse
    {
        $buyer = self::buyer($request);
        $id = $request->session()->get('quotation.pending');
        abort_unless(is_int($id), 404);
        $request->validate(['key' => ['required', 'uuid'], 'code' => ['required', 'digits:6']]);
        $result = $submissions->verify($buyer, self::scope($request, $spam), $id, (string) $request->input('key'), (string) $request->input('code'), $request->ip());
        $outcome = OtpResult::from($result['result']);
        if ($outcome !== OtpResult::Verified) {
            $errors = ['code' => [$outcome->message()]];

            return $request->expectsJson()
                ? response()->json(['errors' => $errors], 422)
                : redirect()->route('storefront.quote.verify')->withErrors($errors);
        }

        $request->session()->flash('quotation.receipt', ['code' => $result['code'], 'warning' => null]);

        return $this->respond($request, 'storefront.quote.received');
    }

    public function resend(Request $request, SubmissionService $submissions): JsonResponse|RedirectResponse
    {
        $outcome = $submissions->sendCode($this->pending($request, $submissions), $request->ip());

        return $request->expectsJson()
            ? response()->json(['message' => $outcome->message()], $outcome === OtpResult::Sent ? 200 : 429)
            : redirect()->route('storefront.quote.verify')->with('status', $outcome->message());
    }

    public function received(Request $request): View
    {
        $receipt = $request->session()->get('quotation.receipt');
        abort_unless(is_array($receipt) && is_string($receipt['code'] ?? null), 404);

        return $this->pageOrFragment($request, 'received', ['receipt' => $receipt]);
    }

    /** Returns the eligible signed-in buyer, or null for an anonymous session. */
    public static function buyer(Request $request): ?User
    {
        $buyer = $request->user();
        abort_if($buyer instanceof User && (! $buyer->isActive() || ! $buyer->isCustomer()), 403);

        return $buyer instanceof User ? $buyer : null;
    }

    public static function scope(Request $request, QuotationSpamGuard $spam): string
    {
        $buyer = self::buyer($request);

        return $buyer ? 'user:'.$buyer->id : 'guest:'.$spam->hash('session', $request->session()->getId());
    }

    private function pending(Request $request, SubmissionService $submissions): Quotation
    {
        $buyer = self::buyer($request);
        $id = $request->session()->get('quotation.pending');
        $quote = is_int($id) ? $submissions->getPending($id, $buyer) : null;
        abort_unless($quote instanceof Quotation, 404);

        return $quote;
    }

    private function respond(Request $request, string $route): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['next' => route($route, ['dialog' => 1], absolute: false)])
            : redirect()->route($route);
    }

    /**
     * @param  'verify'|'received'  $step
     * @param  array<string, mixed>  $data
     */
    private function pageOrFragment(Request $request, string $step, array $data): View
    {
        $data['inDialog'] = $request->query('dialog') === '1';

        $template = $data['inDialog'] ? match ($step) {
            'verify' => 'storefront.quote.verify',
            'received' => 'storefront.quote.received',
        } : 'storefront.quote.step';

        return view($template, ['step' => $step, ...$data]);
    }
}
