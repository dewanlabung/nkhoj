<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('samajs', function (Blueprint $table) {
            $table->boolean('module_aid')->default(false)->after('module_events');
        });

        Schema::create('samaj_aid_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('samaj_id')->constrained('samajs')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 10); // offer, need
            $table->string('title', 160);
            $table->text('body')->nullable();
            $table->string('status', 20)->default('open'); // open, resolved
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['samaj_id', 'status']);
        });

        Schema::create('samaj_aid_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('aid_post_id')->constrained('samaj_aid_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('message', 300)->nullable();
            $table->timestamps();
            $table->unique(['aid_post_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('samaj_aid_responses');
        Schema::dropIfExists('samaj_aid_posts');
        Schema::table('samajs', function (Blueprint $table) {
            $table->dropColumn('module_aid');
        });
    }
};
