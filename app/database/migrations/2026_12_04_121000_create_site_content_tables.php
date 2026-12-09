<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Website content managed by admins, and the contact form inbox (docs/plan.md §4 "Site and system", §9.1). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->string('subtitle', 300)->nullable();
            $table->string('image_path');
            $table->string('mobile_image_path')->nullable();
            $table->string('link_url', 500)->nullable();
            $table->string('cta_label', 60)->nullable();
            $table->string('placement', 32)->default('home_hero');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
            $table->index(['placement', 'is_active', 'sort_order']);
        });

        Schema::create('cms_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 140)->unique();
            $table->string('title', 200);
            $table->text('body');
            $table->string('seo_title', 160)->nullable();
            $table->string('seo_description', 320)->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->string('question', 300);
            $table->text('answer');
            $table->string('topic', 32)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();
            $table->index(['topic', 'is_published', 'sort_order']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('body')->nullable();
            $table->string('audience', 16)->default('storefront');
            $table->string('level', 16)->default('info');
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE announcements ADD CONSTRAINT announcements_values_check CHECK (audience IN ('storefront', 'vendors', 'all') AND level IN ('info', 'success', 'warning'))");

        Schema::create('contact_enquiries', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email');
            $table->string('phone', 20)->nullable();
            $table->string('company', 160)->nullable();
            $table->string('subject', 200);
            $table->text('message');
            $table->char('ip_hash', 64)->nullable();
            $table->string('status', 16)->default('new');
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
        DB::statement("ALTER TABLE contact_enquiries ADD CONSTRAINT contact_enquiries_status_check CHECK (status IN ('new', 'in_progress', 'resolved', 'spam'))");
    }

    public function down(): void
    {
        foreach (['contact_enquiries', 'announcements', 'faqs', 'cms_pages', 'banners'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
