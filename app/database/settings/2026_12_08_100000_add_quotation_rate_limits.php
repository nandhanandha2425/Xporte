<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('security.quote_phone_limit_per_hour', 8);
        $this->migrator->add('security.quote_product_limit_per_hour', 8);
    }

    public function down(): void
    {
        $this->migrator->delete('security.quote_phone_limit_per_hour');
        $this->migrator->delete('security.quote_product_limit_per_hour');
    }
};
