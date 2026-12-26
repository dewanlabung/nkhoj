<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('topic_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('previous_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->foreignId('new_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('source', 20)->default('manual'); // manual | bulk_move | rule | composer
            $table->foreignId('causer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['new_category_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_activity_logs');
    }
};
