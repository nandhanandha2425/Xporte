<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Moderation result for a piece of content (§6). */
enum ModerationStatus: string implements HasLabel
{
    case Pending = 'pending';
    case Clean = 'clean';
    case Flagged = 'flagged';
    case Cleared = 'cleared';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for scan',
            self::Clean => 'Clean',
            self::Flagged => 'Flagged',
            self::Cleared => 'Cleared by admin',
            self::Rejected => 'Rejected',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
