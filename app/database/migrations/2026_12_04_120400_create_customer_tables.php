<?php

use App\Support\Database\SchemaSql;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Customer company details and one-time email codes (docs/plan.md §4, §8.3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('company_name', 160)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city', 80)->nullable();
            $table->string('state_code', 2)->nullable();
            $table->string('pincode', 10)->nullable();
            $table->char('country_code', 2)->default('IN');
            $table->timestamps();
        });

        $gstin = SchemaSql::regexPredicate('gstin', '^[0-9]{2}[A-Z0-9]{13}$');
        DB::statement("ALTER TABLE customer_profiles ADD CONSTRAINT customer_profiles_gstin_check CHECK (gstin IS NULL OR $gstin)");

        // Codes are stored only as a keyed hash. Limits (10 minutes, 5 attempts, resend after 60 seconds, 3 sends per
        // 15 minutes) are enforced by App\Domain\Security\EmailOtp.
        Schema::create('email_otps', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('purpose', 32);
            $table->nullableMorphs('subject');
            $table->char('code_hash', 64);
            $table->timestamp('expires_at');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('sends')->default(1);
            $table->timestamp('last_sent_at');
            $table->char('ip_hash', 64)->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $table->index(['email', 'purpose', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_otps');
        Schema::dropIfExists('customer_profiles');
    }
};
