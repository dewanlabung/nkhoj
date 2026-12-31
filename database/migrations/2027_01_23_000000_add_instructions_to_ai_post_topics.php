<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-topic writing instructions for the AI post maker (Admin → AI Content). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_post_topics') && !Schema::hasColumn('ai_post_topics', 'instructions')) {
            Schema::table('ai_post_topics', function (Blueprint $table) {
                $table->text('instructions')->nullable()->after('keyword');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ai_post_topics', 'instructions')) {
            Schema::table('ai_post_topics', function (Blueprint $table) {
                $table->dropColumn('instructions');
            });
        }
    }
};
