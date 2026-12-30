<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Defaults to public: today every profile shows last-seen/online status to
            // any visitor, so this preserves that behavior until a user opts to restrict it.
            $table->string('last_seen_visibility', 20)->default('public')->after('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('last_seen_visibility');
        });
    }
};
