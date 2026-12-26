<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spam_checks', function (Blueprint $table) {
            $table->id();
            $table->string('content_type', 20);
            $table->unsignedBigInteger('checkable_id')->nullable();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->text('content_snippet')->nullable();
            $table->json('content_images')->nullable();

            $table->string('verdict', 20)->nullable();
            $table->unsignedTinyInteger('confidence')->nullable();
            $table->text('reasoning')->nullable();
            $table->string('ai_provider', 20)->nullable();
            $table->string('ai_model', 60)->nullable();

            $table->string('fingerprint', 100)->nullable();
            $table->string('fingerprint_type', 10)->nullable();
            $table->unsignedTinyInteger('behaviour_score')->nullable();

            $table->string('status', 20)->default('waiting');
            $table->string('action_taken', 20)->nullable();

            $table->string('decision', 20)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();

            $table->unsignedInteger('tokens_used')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->index(['content_type', 'checkable_id']);
            $table->index(['status']);
            $table->index(['fingerprint']);
            $table->index(['decision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spam_checks');
    }
};
