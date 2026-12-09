<?php

use App\Support\Database\SchemaJson;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotency keys (docs/plan.md v2.1 #8): a repeated submission with the same key for the same actor and action has
 * no further effect. `scope` identifies the actor ("user:42", or a hashed guest session).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 80);
            $table->string('action', 64);
            $table->string('key', 100);
            $table->char('request_hash', 64);
            $table->string('status', 16)->default('processing');
            SchemaJson::column($table, 'result', null);
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['scope', 'action', 'key']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
