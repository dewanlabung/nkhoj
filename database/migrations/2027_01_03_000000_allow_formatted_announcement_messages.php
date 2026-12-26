<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('site_announcements')) {
            Schema::table('site_announcements', fn (Blueprint $t) => $t->text('message')->change());
        }
    }

    public function down(): void
    {
        // Left as text: shortening it could cut saved messages.
    }
};
