<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('samaj_proposals', function (Blueprint $table) {
            $table->string('recurs')->nullable()->after('status');
            $table->timestamp('recurrence_reminded_at')->nullable()->after('recurs');
        });
    }

    public function down(): void
    {
        Schema::table('samaj_proposals', function (Blueprint $table) {
            $table->dropColumn(['recurs', 'recurrence_reminded_at']);
        });
    }
};
