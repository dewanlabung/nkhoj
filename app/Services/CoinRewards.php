<?php

namespace App\Services;

use App\Domains\Blog\Models\Comment;
use App\Domains\Blog\Models\Post;
use App\Domains\Blog\Models\Reaction;
use App\Models\UserEngagement\User;
use App\Models\UserEngagement\UserWallet;
use App\Services\Badges\BadgeService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Pays coins for activity on a member's posts, then awards any badge they now qualify for. */
class CoinRewards
{
    public function saved(Model $model): void
    {
        if ($model instanceof Post) {
            $goesLive = $model->wasRecentlyCreated || $model->wasChanged('status');
            if ($goesLive && $model->status === 'published') {
                $this->give($model->author_id, 'post', "post:{$model->id}");
            }
        } elseif ($model instanceof Comment) {
            $counts = $model->wasRecentlyCreated || $model->wasChanged('is_approved');
            // Guests and the author's own comments earn nothing.
            if ($counts && ($model->is_approved ?? true) && $model->user_id) {
                $this->fromReader($model->post_id, $model->user_id, 'comment');
            }
        } elseif ($model instanceof Reaction) {
            if ($model->wasRecentlyCreated && $model->user_id) {
                $this->fromReader($model->post_id, $model->user_id, 'reaction');
            }
        }
    }

    private function fromReader(int $postId, int $readerId, string $reason): void
    {
        $authorId = DB::table('posts')->where('id', $postId)->value('author_id');
        if ($authorId && (int) $authorId !== $readerId) {
            $this->give((int) $authorId, $reason, "{$reason}:{$postId}:{$readerId}");
        }
    }

    public function give(int $userId, string $reason, string $ref): bool
    {
        $rule = config("coins.{$reason}");

        $paid = DB::transaction(function () use ($userId, $reason, $ref, $rule) {
            $user = User::whereKey($userId)->lockForUpdate()->first(); // keeps the daily limit exact
            if (!$user || $user->is_banned) return false;
            if (DB::table('coin_awards')->where('ref', $ref)->exists()) return false;

            $today = DB::table('coin_awards')->where('user_id', $userId)->where('reason', $reason)
                ->where('created_at', '>=', now()->startOfDay())->count();
            if ($today >= $rule['daily']) return false;

            DB::table('coin_awards')->insert([
                'user_id' => $userId, 'reason' => $reason, 'ref' => $ref, 'coins' => $rule['coins'], 'created_at' => now(),
            ]);
            UserWallet::forUser($userId)->earn($rule['coins']);
            return true;
        });

        if ($user = User::find($userId)) {
            app(BadgeService::class)->evaluate($user);
        }

        return $paid;
    }
}
