<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_health_reports', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 10); // online | offline
            $table->string('source', 10)->default('manual'); // manual | cron | chat
            $table->unsignedTinyInteger('critical_count')->default(0);
            $table->unsignedTinyInteger('high_count')->default(0);
            $table->unsignedTinyInteger('medium_count')->default(0);
            $table->unsignedTinyInteger('low_count')->default(0);
            $table->unsignedSmallInteger('outdated_count')->default(0);
            $table->json('findings'); // the full structured report: dependencies, defensive, malware, database
            $table->text('ai_summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_health_reports');
    }
};
