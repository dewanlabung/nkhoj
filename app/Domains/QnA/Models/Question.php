<?php

namespace App\Domains\QnA\Models;

use App\Models\Blog\Category;
use App\Models\Blog\Tag;
use App\Models\UserEngagement\User;
use App\Traits\GetsAutoThumbnail;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Question extends Model
{
    use SoftDeletes, GetsAutoThumbnail;

    public function autoThumbnailField(): string { return 'featured_image'; }
    public function autoThumbnailTopicName(): ?string { return $this->category?->name_en; }
    public function autoThumbnailAccentColor(): ?string { return $this->category?->color; }
    protected $fillable = [
        'user_id', 'samaj_id', 'title', 'slug', 'content', 'category_id', 'ai_question_topic_id', 'featured_image',
        'is_poll', 'is_anonymous', 'is_private', 'notify_email',
        'status', 'closed_reason', 'duplicate_of', 'views_count', 'answers_count',
        'best_answer_id', 'votes', 'edited_at',
    ];

    protected $casts = [
        'is_poll'      => 'boolean',
        'is_anonymous' => 'boolean',
        'is_private'   => 'boolean',
        'notify_email' => 'boolean',
    ];

    public function user()       { return $this->belongsTo(User::class); }
    public function category()   { return $this->belongsTo(Category::class); }
    /** Null unless this question was asked inside a Samaj (group), scoped by samaj_id. */
    public function samaj()      { return $this->belongsTo(\App\Domains\Samaj\Models\Samaj::class); }
    public function aiQuestionTopic() { return $this->belongsTo(AiQuestionTopic::class); }

    /**
     * A site-wide question (samaj_id null) is visible to everyone; one asked inside a Samaj
     * is only as visible as its parent Samaj — same rule and same bug class as Event::isVisibleTo,
     * and Post::isVisibleTo before it: a closed/secret Samaj's question must not leak through
     * the public /questions routes, search, or the sitemap.
     *
     * Independently, is_private hides a question from everyone except its own asker and
     * admins/editors (moderation) — same exception QuestionController already grants them for
     * editing/closing a question, so a private question isn't also invisible to the person who
     * asked it or to staff who need to review it.
     */
    public function isVisibleTo(?User $viewer): bool
    {
        if ($this->samaj_id !== null && !($this->samaj && $this->samaj->isVisibleTo($viewer))) {
            return false;
        }

        return !$this->is_private || $this->canSeePrivate($viewer);
    }

    public function scopeVisibleTo($query, ?User $viewer)
    {
        $query->where(function ($q) use ($viewer) {
            $q->whereNull('samaj_id')->orWhereHas('samaj', fn ($s) => $s->visibleTo($viewer));
        });

        if ($viewer && in_array($viewer->role, ['admin', 'editor'], true)) {
            return $query;
        }

        return $query->where(function ($q) use ($viewer) {
            $q->where('is_private', false);
            if ($viewer) {
                $q->orWhere('user_id', $viewer->id);
            }
        });
    }

    private function canSeePrivate(?User $viewer): bool
    {
        return $viewer && ($viewer->id === $this->user_id || in_array($viewer->role, ['admin', 'editor'], true));
    }
    /** Accepted answer first, then highest-voted, then newest — not just reverse-chronological. */
    public function answers()    { return $this->hasMany(\App\Models\QnA\Answer::class)->orderByDesc('is_best')->orderByDesc('votes')->latest(); }
    public function bestAnswer() { return $this->belongsTo(\App\Models\QnA\Answer::class, 'best_answer_id'); }
    public function tags()       { return $this->belongsToMany(Tag::class, 'question_tag'); }
    public function follows()    { return $this->hasMany(\App\Models\QnA\QuestionFollow::class); }
    public function flags()      { return $this->hasMany(\App\Models\QnA\QuestionFlag::class); }
    public function revisions()  { return $this->hasMany(\App\Models\QnA\QuestionRevision::class)->latest(); }
    public function bookmarks()  { return $this->morphMany(\App\Models\Blog\Bookmark::class, 'bookmarkable'); }

    public function customFieldValues()
    {
        return $this->morphMany(\App\Domains\Admin\Models\CustomFieldValue::class, 'valuable');
    }

    /** This question's saved custom field values, keyed by custom_field_id. */
    public function customFieldValueMap(): array
    {
        return $this->customFieldValues()->pluck('value', 'custom_field_id')->all();
    }

    /**
     * Some controllers still type-hint the deprecated App\Models\QnA\Question proxy.
     * Without this, a value saved through a proxy-typed instance and one read through this
     * class would get different morph type strings and never find each other.
     */
    public function getMorphClass(): string
    {
        return self::class;
    }
}
