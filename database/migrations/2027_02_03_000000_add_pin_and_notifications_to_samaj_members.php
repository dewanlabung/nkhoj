<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FB-Groups-style per-member state that doesn't belong on the membership status
 * machine itself: pinning the group to your own list, and how much the group
 * notifies you. Both live on samaj_members (one row per member already exists)
 * rather than a new table, same reasoning SamajMember's own docblock gives for
 * folding invites into membership status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('samaj_members', function (Blueprint $table) {
            if (!Schema::hasColumn('samaj_members', 'pinned_at')) {
                $table->timestamp('pinned_at')->nullable()->after('status');
            }
            if (!Schema::hasColumn('samaj_members', 'notification_level')) {
                $table->string('notification_level', 20)->default('all')->after('pinned_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('samaj_members', function (Blueprint $table) {
            if (Schema::hasColumn('samaj_members', 'notification_level')) {
                $table->dropColumn('notification_level');
            }
            if (Schema::hasColumn('samaj_members', 'pinned_at')) {
                $table->dropColumn('pinned_at');
            }
        });
    }
};
