<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Quotation lifecycle: the spec's ten statuses plus pending_verification and expired (§8.4). */
enum QuotationStatus: string implements HasLabel
{
    case PendingVerification = 'pending_verification';
    case New = 'new';
    case UnderReview = 'under_review';
    case AssignedToVendor = 'assigned_to_vendor';
    case VendorResponded = 'vendor_responded';
    case QuoteSent = 'quote_sent';
    case Negotiation = 'negotiation';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function getLabel(): string
    {
        return match ($this) {
            self::PendingVerification => 'Pending verification',
            self::New => 'New',
            self::UnderReview => 'Under review',
            self::AssignedToVendor => 'Assigned to vendor',
            self::VendorResponded => 'Vendor responded',
            self::QuoteSent => 'Quote sent',
            self::Negotiation => 'Negotiation',
            self::Accepted => 'Accepted',
            self::Rejected => 'Rejected',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::Expired => 'Expired',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
