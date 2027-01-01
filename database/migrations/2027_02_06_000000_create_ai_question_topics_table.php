<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Same shape as ai_recipe_topics — its own table per this project's convention of not
 * sharing one config table across modules with a "module" column. Free keyword, no
 * rss_source: an AI-drafted question is a suggested topic, not a factual claim to check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_question_topics', function (Blueprint $table) {
            $table->id();
            $table->string('keyword');
            $table->text('instructions')->nullable();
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
        Schema::dropIfExists('ai_question_topics');
    }
};
