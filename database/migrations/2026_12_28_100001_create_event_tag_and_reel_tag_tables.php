<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Hashtags for Events and Reels, following the same pattern as the existing question_tag pivot. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('event_tag')) {
            Schema::create('event_tag', function (Blueprint $table) {
                $table->foreignId('event_id')->constrained()->cascadeOnDelete();
                $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
                $table->primary(['event_id', 'tag_id']);
            });
        }

        if (!Schema::hasTable('reel_tag')) {
            Schema::create('reel_tag', function (Blueprint $table) {
                $table->foreignId('reel_id')->constrained()->cascadeOnDelete();
                $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
                $table->primary(['reel_id', 'tag_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reel_tag');
        Schema::dropIfExists('event_tag');
    }
};
