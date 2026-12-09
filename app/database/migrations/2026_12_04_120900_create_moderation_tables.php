<?php

use App\Support\Database\SchemaJson;
use App\Support\Database\SchemaSql;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Moderation, spam and internal notes (docs/plan.md §4 "Moderation and security", §6). All staff-only. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_scans', function (Blueprint $table) {
            $table->id();
            $table->morphs('scannable');
            $table->string('field', 64)->nullable();
            $table->string('scanner', 32);
            $table->string('status', 16)->default('queued');
            $table->string('outcome', 16)->nullable();
            SchemaJson::column($table, 'findings', '[]');
            SchemaJson::column($table, 'tool_versions', null);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'outcome']);
        });
        DB::statement("ALTER TABLE moderation_scans ADD CONSTRAINT moderation_scans_values_check CHECK (status IN ('queued', 'running', 'completed', 'failed') AND (outcome IS NULL OR outcome IN ('clean', 'flagged', 'rejected')))");

        Schema::create('moderation_reviews', function (Blueprint $table) {
            $table->id();
            $table->morphs('reviewable');
            $table->foreignId('scan_id')->nullable()->constrained('moderation_scans')->nullOnDelete();
            $table->string('decision', 16);
            $table->text('reason')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
        DB::statement("ALTER TABLE moderation_reviews ADD CONSTRAINT moderation_reviews_decision_check CHECK (decision IN ('cleared', 'rejected', 'redacted'))");

        Schema::create('youtube_videos', function (Blueprint $table) {
            $table->id();
            $table->string('video_id', 11)->unique();
            $table->string('title', 300)->nullable();
            $table->string('channel_title', 200)->nullable();
            $table->string('channel_id', 64)->nullable();
            $table->char('description_hash', 64)->nullable();
            $table->string('status', 16)->default('pending');
            $table->boolean('is_public')->nullable();
            $table->boolean('is_embeddable')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('changed_at')->nullable();
            $table->timestamps();
        });
        $youtubeId = SchemaSql::regexPredicate('video_id', '^[A-Za-z0-9_-]{11}$');
        DB::statement("ALTER TABLE youtube_videos ADD CONSTRAINT youtube_videos_values_check CHECK ($youtubeId AND status IN ('pending', 'approved', 'changed', 'hidden', 'rejected'))");

        Schema::create('spam_blocklist', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            $table->string('value');
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'value']);
        });
        DB::statement("ALTER TABLE spam_blocklist ADD CONSTRAINT spam_blocklist_kind_check CHECK (kind IN ('email', 'domain', 'ip_hash', 'phone_hash'))");

        Schema::create('internal_notes', function (Blueprint $table) {
            $table->id();
            $table->morphs('notable');
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();
        });
        // MySQL needs the JSON default as an expression, applied after the table exists.
        SchemaJson::applyMysqlDefaults('moderation_scans', 'findings', '[]');

    }

    public function down(): void
    {
        foreach (['internal_notes', 'spam_blocklist', 'youtube_videos', 'moderation_reviews', 'moderation_scans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
