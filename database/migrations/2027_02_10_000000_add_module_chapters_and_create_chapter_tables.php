<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('samajs', function (Blueprint $table) {
            $table->boolean('module_chapters')->default(false)->after('module_resources');
        });

        Schema::create('samaj_chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('samaj_id')->constrained('samajs')->cascadeOnDelete();
            $table->foreignId('created_by_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 80);
            $table->integer('members_count')->default(0);
            $table->timestamps();
            $table->unique(['samaj_id', 'name']);
        });

        Schema::create('samaj_chapter_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chapter_id')->constrained('samaj_chapters')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['chapter_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('samaj_chapter_members');
        Schema::dropIfExists('samaj_chapters');
        Schema::table('samajs', function (Blueprint $table) {
            $table->dropColumn('module_chapters');
        });
    }
};
