<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('push_subscriptions')) {
            Schema::create('push_subscriptions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->char('endpoint_hash', 64)->unique(); // one row per browser
                $t->text('endpoint');
                $t->string('p256dh', 100);
                $t->string('auth', 40);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('push_messages')) {
            Schema::create('push_messages', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->foreignId('subscription_id')->nullable()->constrained('push_subscriptions')->nullOnDelete();
                $t->string('kind', 20);
                $t->string('ref', 60)->nullable()->index();
                $t->text('payload');
                $t->string('status', 10)->default('queued'); // queued, sending, sent, failed, expired
                $t->unsignedTinyInteger('attempts')->default(0);
                $t->timestamp('available_at')->nullable();
                $t->timestamps();
                $t->index(['status', 'available_at']);
                $t->index(['user_id', 'kind', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('push_messages');
        Schema::dropIfExists('push_subscriptions');
    }
};
