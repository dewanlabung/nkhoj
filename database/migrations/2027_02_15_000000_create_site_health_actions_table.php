<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_health_actions', function (Blueprint $table) {
            $table->id();
            $table->string('action', 64);           // security_headers | clear_caches | optimize_tables | upgrade | auto_patch | deploy
            $table->string('tier', 10);             // safe | review | manual
            $table->string('target')->nullable();   // package list, table list, ...
            $table->string('status', 20);           // succeeded | failed | rolled_back | dispatched
            $table->json('detail')->nullable();     // checks run, output, links
            $table->string('snapshot')->nullable(); // storage/app/site-health/snapshots/<name>
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_health_actions');
    }
};
