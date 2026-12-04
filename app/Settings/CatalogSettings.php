<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/** Public catalog display options (v2.1 #1). Edited on the admin Settings page (Phase 2). */
class CatalogSettings extends Settings
{
    /** When off, the website shows "Price on request" instead of indicative customer prices. */
    public bool $show_indicative_prices_publicly;

    public static function group(): string
    {
        return 'catalog';
    }
}
