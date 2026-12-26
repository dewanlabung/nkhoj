<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'newsletter_enabled')) {
            Schema::table('users', fn (Blueprint $t) => $t->boolean('newsletter_enabled')->default(true));
        }

        Schema::table('email_campaigns', function (Blueprint $t) {
            $t->string('recipient_filter', 40)->default('newsletter')->change();
            if (!Schema::hasColumn('email_campaigns', 'audience_roles')) {
                $t->string('audience_roles', 100)->nullable();
            }
            if (!Schema::hasColumn('email_campaigns', 'failed_count')) {
                $t->integer('failed_count')->default(0);
            }
        });

        if (!Schema::hasTable('newsletter_deliveries')) {
            Schema::create('newsletter_deliveries', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('campaign_id');
                $t->string('email');
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('token', 64)->nullable();       // subscriber unsubscribe token
                $t->string('status', 10)->default('pending'); // pending, sending, sent, failed
                $t->string('error')->nullable();
                $t->timestamp('claimed_at')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->unique(['campaign_id', 'email']);
                $t->index(['status', 'campaign_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_deliveries');
    }
};
