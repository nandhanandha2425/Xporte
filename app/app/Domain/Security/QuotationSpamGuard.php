<?php

namespace App\Domain\Security;

use App\Settings\SecuritySettings;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final class QuotationSpamGuard
{
    private const string TEST_SITE_KEY = '1x00000000000000000000AA';

    private const string TEST_SECRET = '1x0000000000000000000000000000000AA';

    public function __construct(
        private readonly Blocklist $blocklist,
        private readonly SecuritySettings $settings,
    ) {}

    public function siteKey(): ?string
    {
        $key = config('marketplace.turnstile.site_key');

        return filled($key) ? (string) $key : (app()->environment('local', 'testing') ? self::TEST_SITE_KEY : null);
    }

    public function started(string $scope): string
    {
        return Crypt::encryptString(now()->timestamp.'|'.$scope);
    }

    public function admit(
        string $scope,
        #[SensitiveParameter] string $started,
        #[SensitiveParameter] string $challenge,
        #[SensitiveParameter] string $email,
        #[SensitiveParameter] ?string $phone,
        #[SensitiveParameter] ?string $ip,
        string $product,
        bool $guest,
        bool $honeypotFilled,
    ): void {
        if ($honeypotFilled || ! $this->validAge($started, $scope) || $this->blocklist->matches($email, $ip, $phone)) {
            throw ValidationException::withMessages(['quote' => 'We could not accept this request. Please try again later.']);
        }

        $limits = [
            ['ip', $ip, $this->settings->quote_ip_limit_per_hour],
            ['email', $email, $this->settings->quote_email_limit_per_hour],
            ['phone', $phone, $this->settings->quote_phone_limit_per_hour],
            ['product', $scope.'|'.$product, $this->settings->quote_product_limit_per_hour],
        ];
        foreach ($limits as [$kind, $value, $limit]) {
            if (! filled($value)) {
                continue;
            }
            $key = 'quote:'.$kind.':'.$this->hash($kind, $value);
            if (RateLimiter::increment($key, 3600) > $limit) {
                throw ValidationException::withMessages(['quote' => 'Too many requests. Please try again later.']);
            }
        }

        if ($guest && ! $this->verifyChallenge($challenge)) {
            throw ValidationException::withMessages(['challenge' => 'Complete the verification check and try again.']);
        }
    }

    public function hash(string $purpose, #[SensitiveParameter] string $value): string
    {
        return hash_hmac('sha256', 'quotation-'.$purpose.'|'.$value, (string) config('app.key'));
    }

    public function score(string $product, ?string $requirements): int
    {
        $text = $product."\n".$requirements;
        $links = preg_match_all('~https?://|\bwww\.~i', $text);
        $repeated = preg_match('/([^\s])\1{12,}/u', $text) === 1;

        return min(6, (int) $links) + ($repeated ? 3 : 0);
    }

    private function validAge(#[SensitiveParameter] string $payload, string $scope): bool
    {
        try {
            [$timestamp, $issuedScope] = explode('|', Crypt::decryptString($payload), 2) + [1 => ''];
        } catch (DecryptException) {
            return false;
        }

        $elapsed = now()->getTimestamp() - (int) $timestamp;

        return hash_equals($scope, $issuedScope) && $elapsed >= 2 && $elapsed <= 3600;
    }

    private function verifyChallenge(#[SensitiveParameter] string $token): bool
    {
        $secret = (string) config('marketplace.turnstile.secret');
        $development = app()->environment('local', 'testing');
        $secret = $secret === '' && $development ? self::TEST_SECRET : $secret;
        if ($token === '' || $secret === '' || (! $development && $secret === self::TEST_SECRET)) {
            return false;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(3)->timeout(5)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', ['secret' => $secret, 'response' => $token]);
        } catch (ConnectionException) {
            return false;
        }

        $hostname = (string) config('marketplace.turnstile.hostname');

        return $response->successful() && $response->json('success') === true
            && ($secret === self::TEST_SECRET || (
                $response->json('action') === 'quotation'
                && $hostname !== ''
                && hash_equals($hostname, (string) $response->json('hostname'))
            ));
    }
}
