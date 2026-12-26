<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name_ne');
            $table->string('cover_image')->nullable()->after('icon');
            $table->boolean('is_featured')->default(false)->after('is_exclusive');
            $table->string('who_can_post', 20)->default('everyone')->after('is_featured');
            $table->json('allowed_post_types')->nullable()->after('who_can_post');
            $table->boolean('posts_need_approval')->default(false)->after('allowed_post_types');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn([
                'description', 'cover_image', 'is_featured',
                'who_can_post', 'allowed_post_types', 'posts_need_approval',
            ]);
        });
    }
};
