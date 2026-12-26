<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('social_accounts')) {
            Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);           // google, facebook, github
            $table->string('provider_id');             // provider's user ID
            $table->string('provider_email')->nullable();
            $table->string('provider_avatar')->nullable();
            $table->string('provider_name')->nullable();
            $table->text('access_token')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_id']);
            $table->index('user_id');
        });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
