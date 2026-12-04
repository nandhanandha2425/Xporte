<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a spam blocklist entry matches. */
enum BlocklistKind: string implements HasLabel
{
    case Email = 'email';
    case Domain = 'domain';
    case IpHash = 'ip_hash';
    case PhoneHash = 'phone_hash';

    public function getLabel(): string
    {
        return match ($this) {
            self::Email => 'Email',
            self::Domain => 'Email domain',
            self::IpHash => 'IP address (hashed)',
            self::PhoneHash => 'Phone (hashed)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
