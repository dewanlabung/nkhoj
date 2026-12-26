<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bookmark_collections')) {
            Schema::create('bookmark_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug')->nullable();
            $table->timestamps();
        });
        }

        if (!Schema::hasColumn('bookmarks', 'collection_id')) {
            Schema::table('bookmarks', function (Blueprint $table) {
                $table->foreignId('collection_id')->nullable()->constrained('bookmark_collections')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('bookmarks', function (Blueprint $table) {
            $table->dropForeign(['collection_id']);
            $table->dropColumn('collection_id');
        });
        Schema::dropIfExists('bookmark_collections');
    }
};
