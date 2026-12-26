<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('recipe_categories')) {
            Schema::create('recipe_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->string('slug', 100)->unique();
                $table->string('icon', 10)->nullable();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $categories = [
            'Nepali' => '🇳🇵', 'Indian' => '🍛', 'Chinese' => '🥡', 'Italian' => '🍝',
            'Continental' => '🍽️', 'Thai' => '🌶️', 'Desserts' => '🍰', 'Vegan' => '🥦',
            'Beverages' => '🥤', 'Street Food' => '🌭',
        ];

        foreach (array_keys($categories) as $i => $name) {
            DB::table('recipe_categories')->insert([
                'name'       => $name,
                'slug'       => Str::slug($name),
                'icon'       => $categories[$name],
                'sort_order' => $i,
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_categories');
    }
};
