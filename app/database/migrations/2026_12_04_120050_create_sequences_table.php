<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MySQL replacement for PostgreSQL sequences (Hostinger shared hosting has no PostgreSQL).
 *
 * `quotation_code_seq` allocates the human-readable QT- numbers. PostgreSQL owns it as a real sequence with
 * `OWNED BY quotations.code`; MySQL has nothing equivalent, so App\Support\Database\SequenceGenerator keeps the
 * counter in this table and locks the row for the duration of the caller's transaction.
 *
 * The table is created on PostgreSQL too so the schema is identical on both drivers and a data export can move
 * between them; it simply goes unused there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sequences', function (Blueprint $table): void {
            $table->string('name', 64)->primary();
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sequences');
    }
};
