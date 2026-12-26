<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('social_pages', 'country_code')) {
            Schema::table('social_pages', fn (Blueprint $table) => $table->string('country_code', 2)->nullable()->index());
        }
    }

    public function down(): void
    {
        Schema::table('social_pages', fn (Blueprint $table) => $table->dropColumn('country_code'));
    }
};
