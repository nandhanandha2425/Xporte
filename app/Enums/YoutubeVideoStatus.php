<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Review status of a YouTube video (v2.1 #9). */
enum YoutubeVideoStatus: string implements HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case ChangedAfterApproval = 'changed';
    case Hidden = 'hidden';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pending review',
            self::Approved => 'Approved',
            self::ChangedAfterApproval => 'Changed after approval',
            self::Hidden => 'Hidden',
            self::Rejected => 'Rejected',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
