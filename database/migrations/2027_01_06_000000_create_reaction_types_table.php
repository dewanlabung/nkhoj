<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The admin-manageable set of reactions people can leave on a post or a
     * comment. `key` is the stable string stored in reactions.emoji /
     * comment_reactions.emoji (chosen before this table existed, kept as-is
     * so no existing reaction rows need to change).
     */
    public function up(): void
    {
        if (!Schema::hasTable('reaction_types')) {
            Schema::create('reaction_types', function (Blueprint $table) {
                $table->id();
                $table->string('key', 40)->unique();
                $table->string('label_en', 60);
                $table->string('label_ne', 60)->nullable();
                $table->string('emoji', 10);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // Seed with the reactions already hardcoded in the post/comment views,
        // so existing reaction rows keep matching a type after this migration.
        $defaults = [
            ['key' => 'heart',   'label_en' => 'Love',    'label_ne' => 'मन पर्यो', 'emoji' => '❤️'],
            ['key' => 'laugh',   'label_en' => 'Haha',    'label_ne' => 'हाँसो',    'emoji' => '😄'],
            ['key' => 'wow',     'label_en' => 'Wow',     'label_ne' => 'अचम्म',    'emoji' => '😮'],
            ['key' => 'sad',     'label_en' => 'Sad',     'label_ne' => 'दुःख',     'emoji' => '😢'],
            ['key' => 'angry',   'label_en' => 'Angry',   'label_ne' => 'रिस',      'emoji' => '😡'],
            ['key' => 'amazing', 'label_en' => 'Amazing', 'label_ne' => 'उत्कृष्ट', 'emoji' => '🤩'],
        ];

        foreach ($defaults as $i => $row) {
            if (DB::table('reaction_types')->where('key', $row['key'])->exists()) {
                continue;
            }
            DB::table('reaction_types')->insert($row + [
                'sort_order' => $i,
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reaction_types');
    }
};
