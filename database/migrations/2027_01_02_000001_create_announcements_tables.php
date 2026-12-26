<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The older Communications module already has an `announcements` table.
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('site_announcements')) Schema::create('site_announcements', function (Blueprint $t) {
            $t->id();
            $t->string('name');                       // admin-only label
            $t->string('title', 150)->nullable();     // shown above the message
            $t->string('message', 500);               // plain text, escaped on output
            $t->string('link_url', 500)->nullable();
            $t->enum('type', ['info', 'success', 'warning', 'danger'])->default('info');
            $t->enum('audience', ['everyone', 'visitors', 'members', 'admins'])->default('everyone');
            $t->boolean('closable')->default(true);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->boolean('send_notification')->default(false);
            $t->string('notification_message', 255)->nullable();
            $t->dateTime('notified_at')->nullable();  // lock so mass notification sends once
            $t->timestamps();
            $t->index(['starts_at', 'ends_at']);
        });

        if (!Schema::hasTable('site_announcement_dismissals')) Schema::create('site_announcement_dismissals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('announcement_id')->constrained('site_announcements')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['announcement_id', 'user_id'], 'site_ann_dismissal_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_announcement_dismissals');
        Schema::dropIfExists('site_announcements');
    }
};
