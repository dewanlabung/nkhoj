<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('samaj_members', function (Blueprint $table) {
            $table->boolean('is_buddy')->default(false)->after('notification_level');
        });
    }

    public function down(): void
    {
        Schema::table('samaj_members', function (Blueprint $table) {
            $table->dropColumn('is_buddy');
        });
    }
};
