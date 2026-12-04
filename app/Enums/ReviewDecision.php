<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** An admin's moderation decision. */
enum ReviewDecision: string implements HasLabel
{
    case Cleared = 'cleared';
    case Rejected = 'rejected';
    case Redacted = 'redacted';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cleared => 'Cleared',
            self::Rejected => 'Rejected',
            self::Redacted => 'Redacted',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
