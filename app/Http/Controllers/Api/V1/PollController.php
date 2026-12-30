<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Blog\Models\Poll;

/** Public polls with their counts, for the apps. */
class PollController extends ContentController
{
    public function index()
    {
        return $this->one(Poll::with('options')->where('audience', 'public')->latest()->limit(30)->get()
            ->map(fn (Poll $p) => [
                'id' => $p->id, 'question' => $p->question, 'closed' => $p->isExpired(),
                'options' => $p->options->map(fn ($o) => ['id' => $o->id, 'text' => $o->text, 'votes' => $o->votes_count])->all(),
            ])->all());
    }
}
