<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('search_logs', function (Blueprint $table) {
            $table->char('country', 2)->nullable()->after('ip');
            $table->string('device_type', 10)->nullable()->after('country'); // desktop|mobile|tablet
            $table->string('search_type', 20)->nullable()->after('device_type'); // all|posts|questions|...
            $table->index('country');
            $table->index('search_type');
        });
    }

    public function down(): void
    {
        Schema::table('search_logs', function (Blueprint $table) {
            $table->dropColumn(['country', 'device_type', 'search_type']);
        });
    }
};
