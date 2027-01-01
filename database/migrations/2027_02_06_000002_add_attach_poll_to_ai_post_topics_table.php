<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Per-topic opt-in: when true, ai:generate-posts also asks Gemini for a poll to attach to the draft. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_post_topics', function (Blueprint $table) {
            $table->boolean('attach_poll')->default(false)->after('frequency');
        });
    }

    public function down(): void
    {
        Schema::table('ai_post_topics', function (Blueprint $table) {
            $table->dropColumn('attach_poll');
        });
    }
};
