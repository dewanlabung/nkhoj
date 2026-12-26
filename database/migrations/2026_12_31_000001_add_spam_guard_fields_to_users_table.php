<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('spam_status', 20)->default('regular')->after('is_banned');
            $table->timestamp('spam_status_at')->nullable()->after('spam_status');
            $table->boolean('is_read_only')->default(false)->after('spam_status_at');
            $table->unsignedTinyInteger('behaviour_score')->nullable()->after('is_read_only');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['spam_status', 'spam_status_at', 'is_read_only', 'behaviour_score']);
        });
    }
};
