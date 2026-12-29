<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            // The social audience (public/friends/only_me) for this post. Named "audience",
            // not "visibility" — DashboardController::update() already validates and writes
            // an unrelated, never-wired "visibility" (public/members/private, a membership-
            // gating concept) that has no column of its own yet. Not touching that here.
            $table->string('audience', 20)->default('public')->after('status');
            $table->index('audience');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex(['audience']);
            $table->dropColumn('audience');
        });
    }
};
