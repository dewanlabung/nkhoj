<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Defaults to only_me: today every profile shows the email to any visitor,
            // which is the behavior being fixed here. Existing users get the private
            // default going forward; nothing here changes a column that already existed.
            $table->string('email_visibility', 20)->default('only_me')->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('email_visibility');
        });
    }
};
