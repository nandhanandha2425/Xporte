<?php

use App\Support\Database\DatabaseContext;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Empty until an admin sets rates: the website then shows rupees only and hides the currency menu.
        app(DatabaseContext::class)->asSystem(fn () => $this->migrator->add('catalog.display_rates', []));
    }

    public function down(): void
    {
        app(DatabaseContext::class)->asSystem(fn () => $this->migrator->delete('catalog.display_rates'));
    }
};
