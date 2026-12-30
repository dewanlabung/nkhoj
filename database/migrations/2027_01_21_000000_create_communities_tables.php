<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('communities')) {
            Schema::create('communities', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('name', 120);
                $table->string('slug', 140)->unique();
                $table->text('description')->nullable();
                $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
                $table->foreignId('created_by_id')->constrained('users')->cascadeOnDelete();
                $table->enum('privacy', ['public', 'closed', 'secret'])->default('public');
                $table->boolean('require_post_approval')->default(false);
                $table->string('cover_url')->nullable();
                $table->string('icon_url')->nullable();
                $table->unsignedInteger('members_count')->default(0);
                $table->unsignedInteger('posts_count')->default(0);
                $table->unsignedBigInteger('view_count')->default(0);
                $table->boolean('is_featured')->default(false);
                $table->timestamps();
                $table->softDeletes();

                $table->index(['privacy', 'is_featured']);
                $table->index('category_id');
            });
        }

        if (!Schema::hasTable('community_admins')) {
            Schema::create('community_admins', function (Blueprint $table) {
                $table->id();
                $table->foreignId('community_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->enum('role', ['admin', 'moderator', 'editor'])->default('admin');
                $table->timestamps();

                $table->unique(['community_id', 'user_id']);
            });
        }

        if (!Schema::hasTable('community_members')) {
            Schema::create('community_members', function (Blueprint $table) {
                $table->id();
                $table->foreignId('community_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->enum('status', ['pending', 'approved', 'banned'])->default('approved');
                $table->timestamps();

                $table->unique(['community_id', 'user_id']);
                $table->index(['community_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('community_members');
        Schema::dropIfExists('community_admins');
        Schema::dropIfExists('communities');
    }
};
