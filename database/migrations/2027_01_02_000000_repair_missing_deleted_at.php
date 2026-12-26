<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Some installs lack these columns although the migration that adds them is past.
return new class extends Migration {
    public function up(): void
    {
        foreach (['posts', 'comments', 'questions'] as $name) {
            if (Schema::hasTable($name) && !Schema::hasColumn($name, 'deleted_at')) {
                Schema::table($name, fn (Blueprint $table) => $table->softDeletes());
            }
        }
    }

    public function down(): void
    {
        // The columns belong to the earlier soft-delete migration.
    }
};
