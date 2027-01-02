<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The English text a post had before Admin → Nepali conversion rewrote it, so it can be put back. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('post_language_backups')) {
            return;
        }
        Schema::create('post_language_backups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('post_id')->index();
            $table->string('title', 300);
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->string('seo_title', 300)->nullable();
            $table->text('seo_desc')->nullable();
            $table->json('article_faq')->nullable();
            $table->string('thumbnail_url', 500)->nullable();
            $table->timestamp('restored_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_language_backups');
    }
};
