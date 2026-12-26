<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('coin_awards')) {
            Schema::create('coin_awards', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->string('reason', 20);
                $t->string('ref', 80)->unique(); // one payment per post, commenter or reader
                $t->unsignedInteger('coins');
                $t->timestamp('created_at')->nullable();
                $t->index(['user_id', 'reason', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coin_awards');
    }
};
