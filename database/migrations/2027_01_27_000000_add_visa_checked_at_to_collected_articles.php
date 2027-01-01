<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('collected_articles', 'visa_checked_at')) {
            Schema::table('collected_articles', fn (Blueprint $table) => $table->timestamp('visa_checked_at')->nullable()->index());
        }
    }

    public function down(): void
    {
        Schema::table('collected_articles', fn (Blueprint $table) => $table->dropColumn('visa_checked_at'));
    }
};
