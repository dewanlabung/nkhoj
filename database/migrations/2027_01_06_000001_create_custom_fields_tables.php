<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Admin-defined extra fields attached to a user, a page or an event
     * (`field_for`), with their saved values kept in a separate, polymorphic
     * table so adding a field never touches the users/social_pages/events
     * schema.
     */
    public function up(): void
    {
        if (!Schema::hasTable('custom_fields')) {
            Schema::create('custom_fields', function (Blueprint $table) {
                $table->id();
                $table->string('field_for', 20)->default('user'); // user | page | event
                $table->string('label', 100);
                $table->string('description', 255)->nullable();
                $table->string('type', 20)->default('text'); // text | textarea | select | multiselect | checkbox | date | url
                $table->text('select_options')->nullable(); // one option per line, for select/multiselect
                $table->string('place', 40)->default('basic'); // free-grouping label for the settings page
                $table->unsignedSmallInteger('length')->default(191);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_mandatory')->default(false);
                $table->boolean('show_in_registration')->default(false);
                $table->boolean('show_in_profile')->default(true);
                $table->boolean('show_in_search')->default(false);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['field_for', 'is_active', 'sort_order']);
            });
        }

        if (!Schema::hasTable('custom_field_values')) {
            Schema::create('custom_field_values', function (Blueprint $table) {
                $table->id();
                $table->foreignId('custom_field_id')->constrained('custom_fields')->cascadeOnDelete();
                $table->string('valuable_type');
                $table->unsignedBigInteger('valuable_id');
                $table->text('value')->nullable();
                $table->timestamps();

                $table->unique(['custom_field_id', 'valuable_type', 'valuable_id'], 'custom_field_values_unique');
                $table->index(['valuable_type', 'valuable_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('custom_fields');
    }
};
