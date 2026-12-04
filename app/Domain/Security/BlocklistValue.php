<?php

namespace App\Domain\Security;

use App\Enums\BlocklistKind;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

final class BlocklistValue
{
    public function normalise(BlocklistKind $kind, #[SensitiveParameter] string $value): string
    {
        $value = Str::lower(trim($value));

        return match ($kind) {
            BlocklistKind::Email => filter_var($value, FILTER_VALIDATE_EMAIL) !== false
                ? $value : throw ValidationException::withMessages(['value' => 'Enter an email address.']),
            BlocklistKind::Domain => filter_var($value, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false && str_contains($value, '.')
                ? $value : throw ValidationException::withMessages(['value' => 'Enter a domain name.']),
            BlocklistKind::IpHash => $this->ipHash($value),
            BlocklistKind::PhoneHash => $this->phoneHash($value),
        };
    }

    private function ipHash(#[SensitiveParameter] string $ip): string
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            throw ValidationException::withMessages(['value' => 'Enter a valid IP address.']);
        }

        return hash_hmac('sha256', 'ip|'.$packed, (string) config('app.key'));
    }

    private function phoneHash(#[SensitiveParameter] string $phone): string
    {
        $phone = preg_replace('/[+\s().-]/', '', $phone) ?? '';
        if (preg_match('/^\d{10,15}$/D', $phone) !== 1) {
            throw ValidationException::withMessages(['value' => 'Enter a phone number with 10 to 15 digits.']);
        }
        if (strlen($phone) === 10) {
            $phone = '91'.$phone;
        }

        return hash_hmac('sha256', 'phone|'.$phone, (string) config('app.key'));
    }
}
