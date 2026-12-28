<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('story_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('story_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->char('session_key', 64)->nullable();
            $table->string('emoji', 20)->default('heart');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['story_id', 'user_id']);
            $table->index(['story_id', 'emoji']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('story_reactions');
    }
};
