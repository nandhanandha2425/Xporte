<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Lifecycle of a product's identity (the live content is versioned separately). */
enum ProductStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Published = 'published';
    case Inactive = 'inactive';
    case Archived = 'archived';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Published => 'Published',
            self::Inactive => 'Inactive',
            self::Archived => 'Archived',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
