<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('information_sources', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name_ko');
            $table->string('name_en')->nullable();
            $table->string('category')->index();
            $table->text('source_url');
            $table->text('endpoint_url')->nullable();
            $table->string('adapter')->default('manual_monitor');
            $table->string('verification_status')->default('unverified');
            $table->boolean('enabled')->default(false)->index();
            $table->unsignedInteger('poll_minutes')->default(360);
            $table->unsignedTinyInteger('priority')->default(3)->index();
            $table->json('keywords')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('information_sources');
    }
};
