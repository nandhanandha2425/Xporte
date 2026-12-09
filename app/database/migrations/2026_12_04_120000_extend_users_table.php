<?php

use App\Support\Database\SchemaSql;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts (docs/plan.md §3, §4): one account type per user; guests are password-less customer accounts; vendor
 * accounts belong to a vendor (the foreign key is added with the vendors table); staff keep their two-factor secret
 * and recovery codes encrypted by the model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
            $table->string('phone', 20)->nullable();
            $table->string('account_type', 16)->default('customer');
            $table->string('status', 16)->default('active');
            $table->boolean('is_guest')->default(false);
            $table->unsignedBigInteger('vendor_id')->nullable()->index();
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason', 500)->nullable();
            $table->index(['account_type', 'status']);
        });

        SchemaSql::uniqueLowerIndex('users', 'users_email_lower_unique', 'email');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_account_type_check CHECK (account_type IN ('staff', 'vendor', 'customer'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active', 'suspended'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_vendor_link_check CHECK ((account_type = 'vendor') = (vendor_id IS NOT NULL))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_guest_check CHECK (NOT is_guest OR (account_type = 'customer' AND password IS NULL))");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['account_type', 'status']);
            $table->dropColumn([
                'phone', 'account_type', 'status', 'is_guest', 'vendor_id', 'app_authentication_secret',
                'app_authentication_recovery_codes', 'last_login_at', 'suspended_at', 'suspension_reason',
            ]);
        });
    }
};
