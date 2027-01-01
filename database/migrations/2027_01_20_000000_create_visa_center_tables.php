<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('visa_types')) {
            Schema::create('visa_types', function (Blueprint $t) {
                $t->id();
                $t->string('code', 12)->unique();
                $t->string('name_ko', 60);
                $t->string('name_ne', 100);
                $t->string('group', 12)->default('other');
                $t->text('summary')->nullable();
                $t->text('requirements')->nullable(); // one per line
                $t->text('documents')->nullable();    // one per line
                $t->text('changes')->nullable();      // one per line
                $t->string('source_url', 500)->nullable();
                $t->date('checked_on')->nullable();
                $t->boolean('is_active')->default(true);
                $t->unsignedSmallInteger('sort')->default(0);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('visa_quizzes')) {
            Schema::create('visa_quizzes', function (Blueprint $t) {
                $t->id();
                $t->string('slug', 60)->unique();
                $t->string('title', 150);
                $t->string('visa_code', 12)->nullable();
                $t->text('intro')->nullable();
                $t->unsignedSmallInteger('pass_score')->default(0);
                $t->json('questions');
                $t->string('source_url', 500)->nullable();
                $t->date('checked_on')->nullable();
                $t->boolean('is_active')->default(false);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('visa_profiles')) {
            Schema::create('visa_profiles', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
                $t->string('visa_code', 12)->nullable();
                $t->date('visa_start')->nullable();
                $t->date('visa_end')->nullable();
                $t->date('contract_start')->nullable();
                $t->date('contract_end')->nullable();
                $t->text('details')->nullable(); // encrypted: journey, goal, income, levels, checklist
                $t->boolean('remind')->default(true);
                $t->json('reminded')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('visa_profiles');
        Schema::dropIfExists('visa_quizzes');
        Schema::dropIfExists('visa_types');
    }
};
