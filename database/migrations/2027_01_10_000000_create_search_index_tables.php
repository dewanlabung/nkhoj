<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_index', function (Blueprint $table) {
            $table->id();
            $table->string('indexable_type', 30);
            $table->unsignedBigInteger('indexable_id');
            $table->string('title', 500);
            $table->longText('body')->nullable();
            $table->string('url', 500);
            $table->boolean('is_active')->default(true);
            $table->timestamp('indexed_at')->nullable();
            $table->timestamps();

            $table->unique(['indexable_type', 'indexable_id']);
            $table->index('is_active');
            $table->fullText(['title', 'body']);
        });

        Schema::create('search_index_builds', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('queued'); // queued|building|complete|failed
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('indexed')->default(0);
            $table->string('current_type', 30)->nullable();
            $table->unsignedBigInteger('current_after_id')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_index_builds');
        Schema::dropIfExists('search_index');
    }
};
