<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('information_sources', 'auto_draft')) {
            Schema::table('information_sources', fn (Blueprint $t) => $t->boolean('auto_draft')->default(false));
        }
        if (!Schema::hasColumn('collected_articles', 'draft_attempts')) {
            Schema::table('collected_articles', function (Blueprint $t) {
                $t->unsignedTinyInteger('draft_attempts')->default(0);
                $t->string('draft_error', 300)->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('information_sources', fn (Blueprint $t) => $t->dropColumn('auto_draft'));
        Schema::table('collected_articles', fn (Blueprint $t) => $t->dropColumn(['draft_attempts', 'draft_error']));
    }
};
