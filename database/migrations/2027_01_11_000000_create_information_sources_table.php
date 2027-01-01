<?php

use App\Domains\GovInfo\Services\SourceImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('information_sources')) {
            Schema::create('information_sources', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->string('name_ko', 200);
                $table->string('name_en', 200)->nullable();
                $table->string('category', 40)->index();
                $table->foreignId('category_id')->nullable()->constrained('categories')->nullOnDelete();
                $table->string('source_url', 500);
                $table->string('endpoint_url', 500)->nullable();
                $table->string('adapter', 20)->default('manual');
                $table->string('publishing_mode', 20)->default('manual');
                $table->string('verification_status', 40)->default('unverified');
                $table->boolean('enabled')->default(false)->index();
                $table->unsignedInteger('poll_minutes')->default(360);
                $table->unsignedTinyInteger('priority')->default(3)->index();
                $table->json('keywords')->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('last_checked_at')->nullable();
                $table->timestamp('last_success_at')->nullable();
                $table->text('last_error')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('gov_activity_logs')) {
            Schema::create('gov_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->string('action', 30);
                $table->unsignedBigInteger('source_id')->nullable()->index();
                $table->string('source_name', 200);
                $table->json('changes')->nullable();
                $table->timestamp('created_at')->nullable()->index();
            });
        }

        app(SourceImporter::class)->importMissing();
    }

    public function down(): void
    {
        Schema::dropIfExists('gov_activity_logs');
        Schema::dropIfExists('information_sources');
    }
};
