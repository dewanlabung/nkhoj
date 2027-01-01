<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Same shape as ai_post_topics (Admin -> AI Content), its own table per this project's
 * convention of not sharing one config table across modules with a "module" column.
 * No rss_source: a recipe idea is seeded on a free keyword, not a factual source, unlike
 * a news topic or (if built later) an event, which would need one to avoid inventing dates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_recipe_topics', function (Blueprint $table) {
            $table->id();
            $table->string('keyword');
            $table->text('instructions')->nullable();
            $table->string('cuisine_type')->nullable();
            $table->string('language')->default('ne'); // 'en', 'ne', 'both' — Nepali by default
            $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->enum('frequency', ['daily', 'weekly', 'manual'])->default('weekly');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_recipe_topics');
    }
};
