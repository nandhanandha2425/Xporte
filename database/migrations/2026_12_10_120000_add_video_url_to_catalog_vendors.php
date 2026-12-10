<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A supplier's approved showroom clip, published alongside the YouTube link.
 *
 * Vendors could already point at a YouTube video; `youtube_video_id` stays for that. This column holds a URL for a
 * file the supplier uploaded instead, and the cards prefer it when present. Nullable, because most suppliers use one
 * or the other and either may be absent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_vendors', function (Blueprint $table): void {
            $table->string('video_url', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalog_vendors', function (Blueprint $table): void {
            $table->dropColumn('video_url');
        });
    }
};
