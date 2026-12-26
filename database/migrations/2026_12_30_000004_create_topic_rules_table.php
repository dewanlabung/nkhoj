<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('topic_rules', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['word', 'hashtag']);
            $table->string('value', 100);
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['type', 'value']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_rules');
    }
};
