<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_result_clicks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('search_log_id')->nullable();
            $table->string('result_type', 20);
            $table->unsignedBigInteger('result_id');
            $table->unsignedSmallInteger('position');
            $table->timestamp('created_at')->nullable();

            $table->foreign('search_log_id')->references('id')->on('search_logs')->nullOnDelete();
            $table->index(['result_type', 'result_id']);
            $table->index('search_log_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_result_clicks');
    }
};
