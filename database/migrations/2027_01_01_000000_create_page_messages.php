<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('social_pages', 'messages_enabled')) {
            Schema::table('social_pages', fn (Blueprint $table) => $table->boolean('messages_enabled')->default(true));
        }

        if (!Schema::hasTable('page_conversations')) {
            Schema::create('page_conversations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('social_page_id');
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedInteger('visitor_unread')->default(0);
                $table->unsignedInteger('page_unread')->default(0);
                $table->timestamp('last_message_at')->nullable();
                $table->timestamps();
                $table->unique(['social_page_id', 'user_id']);
            });
        }

        if (!Schema::hasTable('page_messages')) {
            Schema::create('page_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('page_conversation_id')->index();
                $table->unsignedBigInteger('sender_id');
                $table->boolean('from_page')->default(false);
                $table->text('body');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('page_messages');
        Schema::dropIfExists('page_conversations');
        Schema::table('social_pages', fn (Blueprint $table) => $table->dropColumn('messages_enabled'));
    }
};
