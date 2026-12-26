<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $t) {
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

        Schema::create('announcement_dismissals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['announcement_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_dismissals');
        Schema::dropIfExists('announcements');
    }
};
