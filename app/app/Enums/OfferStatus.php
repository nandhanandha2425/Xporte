<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Status of one offer revision (R1, R2, ...). */
enum OfferStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Superseded = 'superseded';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Sent => 'Sent',
            self::Superseded => 'Superseded',
            self::Accepted => 'Accepted',
            self::Rejected => 'Rejected',
            self::Expired => 'Expired',
            self::Withdrawn => 'Withdrawn',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
