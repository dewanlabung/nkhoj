<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-Samaj daily post cap for ordinary members (admins/mods are always exempt —
 * enforced in SamajController::storePost(), not here). 0 means unlimited, set by
 * the Samaj's own admin in Settings; the site-wide default for new Samaj lives in
 * SiteSettingsService under the 'samaj' key (see SamajSettingsService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('samajs', function (Blueprint $table) {
            if (!Schema::hasColumn('samajs', 'member_post_limit_per_day')) {
                $table->unsignedSmallInteger('member_post_limit_per_day')->default(3)->after('require_post_approval');
            }
        });
    }

    public function down(): void
    {
        Schema::table('samajs', function (Blueprint $table) {
            if (Schema::hasColumn('samajs', 'member_post_limit_per_day')) {
                $table->dropColumn('member_post_limit_per_day');
            }
        });
    }
};
