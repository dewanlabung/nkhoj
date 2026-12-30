<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('relationship_status', 30)->nullable()->after('bio');
            $table->string('work_info', 150)->nullable()->after('relationship_status');
            $table->string('education_info', 150)->nullable()->after('work_info');
            $table->boolean('is_private')->default(false)->after('education_info');
        });

        Schema::table('followers', function (Blueprint $table) {
            // Existing rows are already-established one-way follows under the old
            // instant-accept model, so they default to 'accepted' and keep counting
            // as real followers. Only a new follow against a profile locked after
            // this migration ever lands as 'pending'.
            $table->enum('status', ['accepted', 'pending'])->default('accepted')->after('following_id');
        });
    }

    public function down(): void
    {
        Schema::table('followers', function (Blueprint $table) {
            $table->dropColumn('status');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['relationship_status', 'work_info', 'education_info', 'is_private']);
        });
    }
};
