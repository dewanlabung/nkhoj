<?php

namespace App\Console\Commands;

use App\Models\Core\Badge;
use App\Models\Core\BadgeRequest;
use App\Models\UserEngagement\User;
use App\Services\Badges\BadgeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CheckBadges extends Command
{
    protected $signature = 'badges:check';
    protected $description = 'Award automatic badges, end expired ones and delete old proof files';

    public function handle(BadgeService $service): int
    {
        $service->expire();

        $badges = Badge::where('is_active', true)->whereNotNull('rules')->get();
        if ($badges->isNotEmpty()) {
            User::where('is_banned', false)->chunkById(200, function ($users) use ($service, $badges) {
                foreach ($users as $user) $service->evaluate($user, $badges);
            });
        }

        // Proof files are kept for 30 days after a decision.
        BadgeRequest::whereNotNull('files')->where('decided_at', '<', now()->subDays(30))->get()
            ->each(function ($request) {
                Storage::disk('local')->delete(array_column($request->files, 'path'));
                $request->update(['files' => null]);
            });

        return self::SUCCESS;
    }
}
