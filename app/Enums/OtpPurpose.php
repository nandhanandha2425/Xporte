<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** What a one-time email code confirms. */
enum OtpPurpose: string implements HasLabel
{
    case EmailVerification = 'email_verification';
    case QuotationVerification = 'quotation_verification';
    case TrackingRenewal = 'tracking_renewal';
    case OfferDecision = 'offer_decision';

    public function getLabel(): string
    {
        return match ($this) {
            self::EmailVerification => 'Email verification',
            self::QuotationVerification => 'Quotation verification',
            self::TrackingRenewal => 'Tracking link renewal',
            self::OfferDecision => 'Offer decision',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
