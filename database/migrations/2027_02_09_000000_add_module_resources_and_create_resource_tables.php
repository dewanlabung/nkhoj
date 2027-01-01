<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('samajs', function (Blueprint $table) {
            $table->boolean('module_resources')->default(false)->after('module_aid');
        });

        Schema::create('samaj_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('samaj_id')->constrained('samajs')->cascadeOnDelete();
            $table->foreignId('submitted_by_id')->constrained('users')->cascadeOnDelete();
            $table->string('category', 30); // doctor, lawyer, mechanic, restaurant, grocery, other
            $table->string('name', 160);
            $table->string('phone', 40)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('languages', 160)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['samaj_id', 'status']);
        });

        Schema::create('samaj_resource_vouches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('resource_id')->constrained('samaj_resources')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['resource_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('samaj_resource_vouches');
        Schema::dropIfExists('samaj_resources');
        Schema::table('samajs', function (Blueprint $table) {
            $table->dropColumn('module_resources');
        });
    }
};
