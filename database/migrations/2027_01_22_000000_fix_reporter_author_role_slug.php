<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * users.role has always been the DB enum reader/author/editor/admin, and every real
 * user is created with role=author (RegistrationService, SocialAuthService). But the
 * admin UI's seedDefaultRoles() seeded a "Reporter" role with slug=reporter instead of
 * author, so on any site where it already ran, that roles row's slug never matches a
 * real user (Role::users() counts User::where('role', 'reporter'), which is always 0),
 * and the role dropdowns' validator accepted 'reporter' even though the users table
 * can't store it. Application code is fixed in the same change; this corrects the one
 * row seedDefaultRoles() may have already written.
 */
return new class extends Migration {
    public function up(): void
    {
        DB::table('roles')
            ->where('slug', 'reporter')
            ->where('is_system', true)
            ->update(['slug' => 'author', 'name' => 'Author']);
    }

    public function down(): void
    {
        DB::table('roles')
            ->where('slug', 'author')
            ->where('is_system', true)
            ->where('sort_order', 2)
            ->update(['slug' => 'reporter', 'name' => 'Reporter']);
    }
};
