<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['is_featured', 'auto_follow', 'is_blocked'] as $flag) {
            if (!Schema::hasColumn('tags', $flag)) {
                Schema::table('tags', fn (Blueprint $t) => $t->boolean($flag)->default(false));
            }
        }

        if (!Schema::hasTable('tag_follows')) {
            Schema::create('tag_follows', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
                $t->boolean('notify')->default(true);
                $t->timestamp('created_at')->nullable();
                $t->unique(['user_id', 'tag_id']);
            });
        }

        if (!Schema::hasTable('tag_mutes')) {
            Schema::create('tag_mutes', function (Blueprint $t) {
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->foreignId('tag_id')->constrained()->cascadeOnDelete();
                $t->primary(['user_id', 'tag_id']);
            });
        }

        if (!Schema::hasTable('tag_digests')) {
            Schema::create('tag_digests', function (Blueprint $t) {
                $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
                $t->string('frequency', 10)->nullable(); // null = the site default
                $t->timestamp('last_sent_at')->nullable();
                $t->timestamp('welcomed_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_digests');
        Schema::dropIfExists('tag_mutes');
        Schema::dropIfExists('tag_follows');
    }
};
