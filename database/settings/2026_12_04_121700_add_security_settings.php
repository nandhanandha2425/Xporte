<?php

use App\Support\Database\DatabaseContext;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        app(DatabaseContext::class)->asSystem(function (): void {
            $this->migrator->add('security.otp_ttl_minutes', 10);
            $this->migrator->add('security.otp_attempts', 5);
            $this->migrator->add('security.otp_resend_seconds', 60);
            $this->migrator->add('security.otp_sends', 3);
            $this->migrator->add('security.otp_send_window_seconds', 900);
            $this->migrator->add('security.quote_ip_limit_per_hour', 20);
            $this->migrator->add('security.quote_email_limit_per_hour', 8);
        });
    }
};
