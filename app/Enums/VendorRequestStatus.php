<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Status of one vendor's request within a quotation (v2.1 #6). */
enum VendorRequestStatus: string implements HasLabel
{
    case Pending = 'pending';
    case Responded = 'responded';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
    case Overdue = 'overdue';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Responded => 'Responded',
            self::Declined => 'Declined',
            self::Withdrawn => 'Withdrawn',
            self::Overdue => 'Overdue',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
