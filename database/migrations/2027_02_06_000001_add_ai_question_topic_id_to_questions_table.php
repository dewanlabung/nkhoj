<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tracks which AI topic generated a question, the same way ai_recipe_topic_id does for
 * recipes — lets the admin review query and the "AI-suggested" badge target only
 * AI-authored questions, not a human question an admin separately set to pending.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('ai_question_topic_id')->nullable()->after('category_id')
                ->constrained('ai_question_topics')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_question_topic_id');
        });
    }
};
