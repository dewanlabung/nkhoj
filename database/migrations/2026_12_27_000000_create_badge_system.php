<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $columns = [
            'description'     => fn (Blueprint $t) => $t->text('description')->nullable(),
            'how_to_get'      => fn (Blueprint $t) => $t->text('how_to_get')->nullable(),
            'category'        => fn (Blueprint $t) => $t->string('category', 60)->nullable(),
            'shape'           => fn (Blueprint $t) => $t->string('shape', 20)->default('circle'),
            'finish'          => fn (Blueprint $t) => $t->string('finish', 20)->default('solid'),
            'color2'          => fn (Blueprint $t) => $t->string('color2', 20)->nullable(),
            'image_path'      => fn (Blueprint $t) => $t->string('image_path')->nullable(),
            'rules'           => fn (Blueprint $t) => $t->json('rules')->nullable(),
            'rule_match'      => fn (Blueprint $t) => $t->string('rule_match', 3)->default('all'),
            'keep_earned'     => fn (Blueprint $t) => $t->boolean('keep_earned')->default(true),
            'levels'          => fn (Blueprint $t) => $t->json('levels')->nullable(),
            'requestable'     => fn (Blueprint $t) => $t->boolean('requestable')->default(false),
            'request_hint'    => fn (Blueprint $t) => $t->string('request_hint', 300)->nullable(),
            'price_coins'     => fn (Blueprint $t) => $t->unsignedInteger('price_coins')->default(0),
            'duration_days'   => fn (Blueprint $t) => $t->unsignedInteger('duration_days')->default(0),
            'notify_award'    => fn (Blueprint $t) => $t->boolean('notify_award')->default(true),
            'notify_removal'  => fn (Blueprint $t) => $t->boolean('notify_removal')->default(false),
            'award_message'   => fn (Blueprint $t) => $t->string('award_message', 300)->nullable(),
            'removal_message' => fn (Blueprint $t) => $t->string('removal_message', 300)->nullable(),
            'always_show'     => fn (Blueprint $t) => $t->boolean('always_show')->default(false),
            'is_surprise'     => fn (Blueprint $t) => $t->boolean('is_surprise')->default(false),
        ];
        foreach ($columns as $name => $add) {
            if (!Schema::hasColumn('badges', $name)) {
                Schema::table('badges', fn (Blueprint $t) => $add($t));
            }
        }

        if (!Schema::hasTable('user_badges')) {
            Schema::create('user_badges', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->foreignId('badge_id')->constrained()->cascadeOnDelete();
                $t->unsignedTinyInteger('level')->default(0);
                $t->string('source', 20)->default('manual');
                $t->boolean('is_hidden')->default(false);
                $t->unsignedInteger('position')->nullable();
                $t->timestamp('expires_at')->nullable()->index();
                $t->timestamp('reminded_at')->nullable();
                $t->timestamps();
                $t->unique(['user_id', 'badge_id']);
            });
        }

        if (!Schema::hasTable('badge_requests')) {
            Schema::create('badge_requests', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->foreignId('badge_id')->constrained()->cascadeOnDelete();
                $t->text('note');
                $t->json('files')->nullable();
                $t->string('status', 10)->default('pending')->index();
                $t->string('reason', 300)->nullable();
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('badge_logs')) {
            Schema::create('badge_logs', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->foreignId('badge_id')->constrained()->cascadeOnDelete();
                $t->string('action', 20);
                $t->string('source', 20);
                $t->unsignedBigInteger('actor_id')->nullable();
                $t->unsignedInteger('coins')->default(0);
                $t->string('note', 300)->nullable();
                $t->timestamp('created_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('badge_logs');
        Schema::dropIfExists('badge_requests');
        Schema::dropIfExists('user_badges');
    }
};
