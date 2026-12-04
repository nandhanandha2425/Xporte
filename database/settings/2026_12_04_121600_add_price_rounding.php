<?php

use App\Support\Database\DatabaseContext;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        app(DatabaseContext::class)->asSystem(fn () => $this->migrator->add('catalog.price_rounding_increment', '1.00'));
    }

    public function down(): void
    {
        app(DatabaseContext::class)->asSystem(fn () => $this->migrator->delete('catalog.price_rounding_increment'));
    }
};
