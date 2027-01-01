<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Communities → Samaj rename. Renames the tables in place (same rows, same ids — no data
 * migration needed) and adds the columns the fuller Samaj feature set needs: per-Samaj module
 * toggles, admin-set Rules/Mission/Goals text, and a richer membership status enum that folds
 * "invited" into samaj_members instead of a separate invites table (one table, one state machine,
 * matching this project's own convention of a dedicated table per module rather than a generic
 * polymorphic one — see .claude/skills/social-graph's Laravel-equivalent recommendation).
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('communities') && !Schema::hasTable('samajs')) {
            Schema::rename('communities', 'samajs');
        }
        if (Schema::hasTable('community_admins') && !Schema::hasTable('samaj_admins')) {
            Schema::rename('community_admins', 'samaj_admins');
        }
        if (Schema::hasTable('community_members') && !Schema::hasTable('samaj_members')) {
            Schema::rename('community_members', 'samaj_members');
        }
        if (Schema::hasTable('community_posts') && !Schema::hasTable('samaj_posts')) {
            Schema::rename('community_posts', 'samaj_posts');
        }
        if (Schema::hasTable('community_post_comments') && !Schema::hasTable('samaj_post_comments')) {
            Schema::rename('community_post_comments', 'samaj_post_comments');
        }
        if (Schema::hasTable('community_post_likes') && !Schema::hasTable('samaj_post_likes')) {
            Schema::rename('community_post_likes', 'samaj_post_likes');
        }

        // The table renames above don't touch column names — rename the leftover
        // `community_id` foreign keys too, so the schema reads consistently end to end.
        foreach (['samaj_admins', 'samaj_members', 'samaj_posts'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'community_id') && !Schema::hasColumn($table, 'samaj_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->renameColumn('community_id', 'samaj_id'));
            }
        }
        if (Schema::hasTable('samaj_post_comments') && Schema::hasColumn('samaj_post_comments', 'community_post_id') && !Schema::hasColumn('samaj_post_comments', 'samaj_post_id')) {
            Schema::table('samaj_post_comments', fn (Blueprint $t) => $t->renameColumn('community_post_id', 'samaj_post_id'));
        }
        if (Schema::hasTable('samaj_post_likes') && Schema::hasColumn('samaj_post_likes', 'community_post_id') && !Schema::hasColumn('samaj_post_likes', 'samaj_post_id')) {
            Schema::table('samaj_post_likes', fn (Blueprint $t) => $t->renameColumn('community_post_id', 'samaj_post_id'));
        }

        if (Schema::hasTable('samajs') && !Schema::hasColumn('samajs', 'rules')) {
            Schema::table('samajs', function (Blueprint $table) {
                $table->text('rules')->nullable()->after('description');
                $table->text('mission')->nullable()->after('rules');
                $table->text('goals')->nullable()->after('mission');
                $table->boolean('module_qna')->default(true)->after('require_post_approval');
                $table->boolean('module_articles')->default(true)->after('module_qna');
                $table->boolean('module_timeline')->default(true)->after('module_articles');
                $table->boolean('module_proposals')->default(true)->after('module_timeline');
                $table->boolean('module_events')->default(false)->after('module_proposals');
            });
        }

        if (Schema::hasTable('samaj_members') && !Schema::hasColumn('samaj_members', 'invited_by_id')) {
            Schema::table('samaj_members', function (Blueprint $table) {
                $table->foreignId('invited_by_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            });

            // MySQL can't add an enum value in place without redefining the column; this
            // project's convention elsewhere (see add_qna_columns) is a plain DB::statement.
            DB::statement("ALTER TABLE samaj_members MODIFY COLUMN status ENUM('invited','pending','approved','declined','banned') DEFAULT 'approved'");
        }

        if (Schema::hasTable('questions') && !Schema::hasColumn('questions', 'samaj_id')) {
            Schema::table('questions', function (Blueprint $table) {
                $table->foreignId('samaj_id')->nullable()->after('user_id')->constrained('samajs')->nullOnDelete();
            });
        }

        if (Schema::hasTable('posts') && !Schema::hasColumn('posts', 'samaj_id')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->foreignId('samaj_id')->nullable()->after('author_id')->constrained('samajs')->nullOnDelete();
            });
        }

        if (!Schema::hasTable('samaj_timeline_entries')) {
            Schema::create('samaj_timeline_entries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('samaj_id')->constrained()->cascadeOnDelete();
                $table->foreignId('created_by_id')->constrained('users')->cascadeOnDelete();
                $table->enum('type', ['milestone', 'meeting', 'event', 'announcement'])->default('milestone');
                $table->string('title', 160);
                $table->text('body')->nullable();
                $table->date('occurred_on');
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();

                $table->index(['samaj_id', 'status', 'occurred_on']);
            });
        }

        if (!Schema::hasTable('samaj_proposals')) {
            Schema::create('samaj_proposals', function (Blueprint $table) {
                $table->id();
                $table->foreignId('samaj_id')->constrained()->cascadeOnDelete();
                $table->foreignId('created_by_id')->constrained('users')->cascadeOnDelete();
                $table->string('title', 160);
                $table->text('body');
                $table->timestamp('voting_deadline');
                $table->enum('status', ['open', 'passed', 'failed', 'withdrawn'])->default('open');
                $table->unsignedInteger('yes_count')->default(0);
                $table->unsignedInteger('no_count')->default(0);
                $table->unsignedInteger('abstain_count')->default(0);
                $table->timestamp('decided_at')->nullable();
                $table->timestamps();

                $table->index(['samaj_id', 'status']);
            });
        }

        if (!Schema::hasTable('samaj_votes')) {
            Schema::create('samaj_votes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('samaj_proposal_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->enum('choice', ['yes', 'no', 'abstain']);
                $table->timestamps();

                $table->unique(['samaj_proposal_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('samaj_votes');
        Schema::dropIfExists('samaj_proposals');
        Schema::dropIfExists('samaj_timeline_entries');

        if (Schema::hasColumn('posts', 'samaj_id')) {
            Schema::table('posts', fn (Blueprint $table) => $table->dropConstrainedForeignId('samaj_id'));
        }
        if (Schema::hasColumn('questions', 'samaj_id')) {
            Schema::table('questions', fn (Blueprint $table) => $table->dropConstrainedForeignId('samaj_id'));
        }

        if (Schema::hasTable('samaj_members')) {
            DB::statement("ALTER TABLE samaj_members MODIFY COLUMN status ENUM('pending','approved','banned') DEFAULT 'approved'");
            if (Schema::hasColumn('samaj_members', 'invited_by_id')) {
                Schema::table('samaj_members', fn (Blueprint $table) => $table->dropConstrainedForeignId('invited_by_id'));
            }
        }

        if (Schema::hasTable('samajs')) {
            Schema::table('samajs', function (Blueprint $table) {
                $table->dropColumn(['rules', 'mission', 'goals', 'module_qna', 'module_articles', 'module_timeline', 'module_proposals', 'module_events']);
            });
        }

        if (Schema::hasTable('samaj_post_likes')) {
            if (Schema::hasColumn('samaj_post_likes', 'samaj_post_id')) {
                Schema::table('samaj_post_likes', fn (Blueprint $t) => $t->renameColumn('samaj_post_id', 'community_post_id'));
            }
            Schema::rename('samaj_post_likes', 'community_post_likes');
        }
        if (Schema::hasTable('samaj_post_comments')) {
            if (Schema::hasColumn('samaj_post_comments', 'samaj_post_id')) {
                Schema::table('samaj_post_comments', fn (Blueprint $t) => $t->renameColumn('samaj_post_id', 'community_post_id'));
            }
            Schema::rename('samaj_post_comments', 'community_post_comments');
        }
        foreach (['samaj_posts' => 'community_posts', 'samaj_members' => 'community_members', 'samaj_admins' => 'community_admins'] as $samajTable => $communityTable) {
            if (Schema::hasTable($samajTable)) {
                if (Schema::hasColumn($samajTable, 'samaj_id')) {
                    Schema::table($samajTable, fn (Blueprint $t) => $t->renameColumn('samaj_id', 'community_id'));
                }
                Schema::rename($samajTable, $communityTable);
            }
        }
        if (Schema::hasTable('samajs')) {
            Schema::rename('samajs', 'communities');
        }
    }
};
