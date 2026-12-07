<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Security\Blocklist;
use App\Domain\Security\BlocklistValue;
use App\Enums\BlocklistKind;
use App\Models\ContactEnquiry;
use App\Settings\GeneralSettings;
use App\Support\Database\DatabaseContext;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Contact Us (/contact). Messages go to the admin contact inbox. Spam controls (docs/plan.md §8.3): a hidden field
 * people never fill in, a minimum time to complete the form, limits per IP address and per email, and the blocklist.
 * Messages caught by the hidden field, the timer or the blocklist get the normal thank-you response, so automated
 * senders learn nothing, but are not stored.
 */
final class ContactController
{
    /** The hidden field. Its name is one automated form fillers like to complete. */
    public const string TRAP_FIELD = 'website';

    private const int MIN_SECONDS = 3;

    private const int MAX_AGE_SECONDS = 2 * 60 * 60;

    private const string THANKS = 'Thank you. Your message has been sent, and our team will reply by email.';

    public function show(GeneralSettings $general): View
    {
        $address = array_filter([
            $general->address_line1,
            $general->address_line2,
            trim(implode(' ', array_filter([$general->city, $general->pincode]))),
        ], fn (?string $line): bool => $line !== null && trim($line) !== '');

        return view('storefront.contact', [
            'supportEmail' => $general->support_email,
            'supportPhone' => $general->support_phone,
            'address' => array_values($address),
            'startedAt' => Crypt::encryptString((string) now()->getTimestamp()),
        ]);
    }

    public function store(Request $request, Blocklist $blocklist, BlocklistValue $values, DatabaseContext $context): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9\s().-]{7,20}$/'],
            'company' => ['nullable', 'string', 'max:160'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ], [
            'phone.regex' => 'Enter a phone number using digits, spaces and + ( ) - only.',
        ]);

        $thanks = redirect()->route('storefront.contact')->with('status', self::THANKS);
        $age = $this->secondsSinceStart($request->input('started_at'));
        if (filled($request->input(self::TRAP_FIELD)) || $age === null || $age < self::MIN_SECONDS) {
            return $thanks;
        }
        if ($age > self::MAX_AGE_SECONDS) {
            throw ValidationException::withMessages(['message' => 'This form was open for a long time. Please send your message again.']);
        }

        $ip = (string) $request->ip();
        $ipHash = $values->normalise(BlocklistKind::IpHash, $ip);
        $email = Str::lower(trim($data['email']));
        foreach (['contact:ip:'.$ipHash => 5, 'contact:email:'.hash('sha256', $email) => 3] as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                throw ValidationException::withMessages([
                    'message' => 'You have sent several messages recently. Please try again in '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' minutes.',
                ]);
            }
        }
        foreach (['contact:ip:'.$ipHash, 'contact:email:'.hash('sha256', $email)] as $key) {
            RateLimiter::hit($key, 3600);
        }

        if ($blocklist->matches($email, $ip, $data['phone'] ?? null)) {
            return $thanks;
        }

        $context->asSystem(fn () => ContactEnquiry::query()->create([
            'name' => trim($data['name']),
            'email' => $email,
            'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
            'company' => filled($data['company'] ?? null) ? trim($data['company']) : null,
            'subject' => trim($data['subject']),
            'message' => trim($data['message']),
            'ip_hash' => $ipHash,
        ]));

        return $thanks;
    }

    /** How long ago the form was opened, from its encrypted timestamp, or null when the value is missing or forged. */
    private function secondsSinceStart(mixed $token): ?int
    {
        if (! is_string($token) || $token === '') {
            return null;
        }

        try {
            $started = Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }

        return ctype_digit($started) ? now()->getTimestamp() - (int) $started : null;
    }
}
