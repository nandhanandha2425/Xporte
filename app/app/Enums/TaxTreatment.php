<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** GST treatment of an offer. Suggested by PlaceOfSupplyResolver, confirmed by an admin (v2.1 #3). */
enum TaxTreatment: string implements HasLabel
{
    case IntraState = 'intra_state';
    case IntraStateUnionTerritory = 'intra_state_ut';
    case InterState = 'inter_state';
    case ExportWithIgst = 'export_with_igst';
    case ExportUnderLut = 'export_lut';
    case SezWithIgst = 'sez_with_igst';
    case SezUnderLut = 'sez_lut';
    case Exempt = 'exempt';

    public function getLabel(): string
    {
        return match ($this) {
            self::IntraState => 'Intra-state (CGST + SGST)',
            self::IntraStateUnionTerritory => 'Intra-state (CGST + UTGST)',
            self::InterState => 'Inter-state (IGST)',
            self::ExportWithIgst => 'Export with IGST',
            self::ExportUnderLut => 'Export under LUT (zero-rated)',
            self::SezWithIgst => 'SEZ supply with IGST',
            self::SezUnderLut => 'SEZ supply under LUT (zero-rated)',
            self::Exempt => 'Exempt / nil-rated',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
