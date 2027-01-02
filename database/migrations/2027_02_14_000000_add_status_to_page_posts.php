<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lets a page post wait for an admin when Admin > Settings asks for post approval. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('page_posts', 'status')) {
            Schema::table('page_posts', function (Blueprint $table) {
                $table->string('status', 20)->default('published')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('page_posts', 'status')) {
            Schema::table('page_posts', function (Blueprint $table) {
                $table->dropIndex(['status']);
                $table->dropColumn('status');
            });
        }
    }
};
