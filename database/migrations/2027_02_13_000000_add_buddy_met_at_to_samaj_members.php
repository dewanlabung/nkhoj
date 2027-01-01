<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('samaj_members', function (Blueprint $table) {
            $table->timestamp('buddy_met_at')->nullable()->after('last_buddy_assigned_at');
        });
    }

    public function down(): void
    {
        Schema::table('samaj_members', function (Blueprint $table) {
            $table->dropColumn('buddy_met_at');
        });
    }
};
