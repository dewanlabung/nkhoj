<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The post edit page had its Delete form inside the edit form, so "Save Changes"
 * was sent as a DELETE and soft-deleted the post. This brings back the two Visa
 * Guide articles added in 2027_02_11_000000 if that happened to them. They were
 * soft-deleted, so their text, tags, FAQ, sources and polls are all still there.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('posts')
            ->whereIn('slug', ['seongsil-reentry-e9-one-month-return', 'f2r-regional-visa-topik-3-rule-2026'])
            ->whereNotNull('deleted_at')
            ->update(['deleted_at' => null, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Nothing to undo: these posts were never meant to be deleted.
    }
};
