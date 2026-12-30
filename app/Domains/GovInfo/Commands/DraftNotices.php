<?php

namespace App\Domains\GovInfo\Commands;

use App\Domains\GovInfo\Models\CollectedArticle;
use App\Domains\GovInfo\Services\FetchException;
use App\Domains\GovInfo\Services\NepaliDraftWriter;
use Illuminate\Console\Command;

/** Writes Nepali drafts for sources that ask for it. Drafts wait for a person to publish. */
class DraftNotices extends Command
{
    private const MAX_ATTEMPTS = 3;

    protected $signature = 'gov:draft {--limit=2 : Most drafts in one run}';

    protected $description = 'Write Nepali drafts from newly collected government notices';

    public function handle(NepaliDraftWriter $writer): int
    {
        $articles = CollectedArticle::with('source')->whereNull('post_id')->where('status', '!=', 'duplicate')
            ->where('draft_attempts', '<', self::MAX_ATTEMPTS)
            ->whereHas('source', fn ($q) => $q->where('auto_draft', true)->where('enabled', true)->whereNull('deleted_at'))
            ->orderByDesc('published_at')->orderByDesc('id')->limit((int) $this->option('limit'))->get();

        foreach ($articles as $article) {
            try {
                $post = $writer->write($article);
                $this->info("Draft {$post->id}: {$post->title}");
            } catch (FetchException $e) {
                if ($e->status === 429) {
                    break;
                }
                $article->forceFill(['draft_attempts' => $article->draft_attempts + 1, 'draft_error' => mb_substr($e->getMessage(), 0, 300)])->save();
                $this->warn($e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
