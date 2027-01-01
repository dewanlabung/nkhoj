<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('referrals')) {
            Schema::create('referrals', function (Blueprint $t) {
                $t->id();
                $t->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
                $t->foreignId('referred_id')->unique()->constrained('users')->cascadeOnDelete(); // invited once only
                $t->string('status', 10)->default('pending')->index(); // pending, rewarded, review, rejected, revoked
                $t->char('ip_hash', 64)->nullable()->index();
                $t->string('note', 150)->nullable();
                $t->unsignedInteger('coins_paid')->default(0);
                $t->unsignedInteger('welcome_paid')->default(0);
                $t->timestamp('rewarded_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
    }
};
