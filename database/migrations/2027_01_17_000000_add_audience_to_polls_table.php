<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('polls', 'audience')) {
            Schema::table('polls', fn (Blueprint $t) => $t->string('audience', 20)->default('public')->index());
        }
    }

    public function down(): void
    {
        Schema::table('polls', fn (Blueprint $t) => $t->dropColumn('audience'));
    }
};
