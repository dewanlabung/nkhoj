<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('content_views', function (Blueprint $table) {
            $table->id();
            $table->string('viewable_type', 20); // 'post' | 'question', plain strings like spam_checks.content_type
            $table->unsignedBigInteger('viewable_id');
            $table->string('viewer_key', 80); // "user:{id}" or "guest:" + sha256(ip|user-agent)
            $table->timestamp('created_at')->useCurrent();

            $table->index(['viewable_type', 'viewable_id', 'viewer_key', 'created_at'], 'content_views_dedup_idx');
            $table->index(['viewable_type', 'viewable_id', 'created_at'], 'content_views_window_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_views');
    }
};
