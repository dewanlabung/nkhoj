<?php

namespace App\Domains\SpamGuard\Models;

use App\Models\UserEngagement\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpamCheck extends Model
{
    public const CONTENT_TYPES = [
        'post'     => 'Post',
        'comment'  => 'Comment',
        'profile'  => 'Profile',
        'question' => 'Question',
        'answer'   => 'Answer',
    ];

    public const VERDICTS = [
        'clean'      => 'Clean',
        'suspicious' => 'Suspicious',
        'spam'       => 'Spam',
    ];

    protected $fillable = [
        'content_type', 'checkable_id', 'author_id', 'content_snippet', 'content_images',
        'verdict', 'confidence', 'reasoning', 'ai_provider', 'ai_model',
        'fingerprint', 'fingerprint_type', 'behaviour_score',
        'status', 'action_taken',
        'decision', 'decided_by', 'decided_at',
        'tokens_used', 'error', 'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'content_images' => 'array',
            'decided_at'     => 'datetime',
            'checked_at'     => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopeWaiting($query)
    {
        return $query->where('status', 'waiting');
    }

    public function scopeVerdict($query, string $verdict)
    {
        return $query->where('verdict', $verdict);
    }

    public function contentTypeLabel(): string
    {
        return self::CONTENT_TYPES[$this->content_type] ?? ucfirst($this->content_type);
    }

    public function verdictLabel(): string
    {
        return self::VERDICTS[$this->verdict] ?? '—';
    }

    public function isTrainingExample(): bool
    {
        return $this->decision !== null;
    }

    /** A link to view the original content, where one exists. */
    public function contentUrl(): ?string
    {
        if ($this->content_type === 'post' && $this->checkable_id) {
            $post = \App\Domains\Blog\Models\Post::find($this->checkable_id);
            return $post ? "/posts/{$post->slug}" : null;
        }

        if ($this->content_type === 'comment' && $this->checkable_id) {
            $comment = \App\Domains\Blog\Models\Comment::find($this->checkable_id);
            return $comment && $comment->post ? "/posts/{$comment->post->slug}#comments" : null;
        }

        if ($this->content_type === 'question' && $this->checkable_id) {
            $question = \App\Domains\QnA\Models\Question::find($this->checkable_id);
            return $question ? "/questions/{$question->slug}" : null;
        }

        if ($this->content_type === 'answer' && $this->checkable_id) {
            $answer = \App\Domains\QnA\Models\Answer::find($this->checkable_id);
            return $answer && $answer->question ? "/questions/{$answer->question->slug}#answer-{$answer->id}" : null;
        }

        return null;
    }
}
