<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets Events and Reels be filed into a site-wide Topic, the same way Posts and Questions
 * already are (via category_id) — so following a Topic surfaces Events/Reels in it too.
 *
 * Named category_id for Reels to match the existing Post/Question convention. Events already
 * have their own free-text "category" column (the Event Categories feature, a per-module
 * taxonomy of event kinds like Music/Sports) — adding a *relation* called category() on Event
 * would be masked by that existing string column, so Event's new column is named category_id
 * but reached through a topic() relation, not category(), to keep the two concepts distinct.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('category')->constrained('categories')->nullOnDelete();
        });

        Schema::table('reels', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->after('description')->constrained('categories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });

        Schema::table('reels', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
        });
    }
};
