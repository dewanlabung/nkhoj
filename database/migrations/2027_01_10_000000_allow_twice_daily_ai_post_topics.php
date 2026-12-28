<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lets an AI topic run twice a day (frequency "twice_daily") as well as daily, weekly or manual. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ai_post_topics')) {
            return;
        }

        Schema::table('ai_post_topics', function (Blueprint $table) {
            $table->string('frequency', 20)->default('daily')->change();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('ai_post_topics')) {
            return;
        }

        DB::table('ai_post_topics')->where('frequency', 'twice_daily')->update(['frequency' => 'daily']);

        Schema::table('ai_post_topics', function (Blueprint $table) {
            $table->enum('frequency', ['daily', 'weekly', 'manual'])->default('daily')->change();
        });
    }
};
