<?php

namespace App\Domains\Blog\Models;

use Illuminate\Database\Eloquent\Model;

class TopicRule extends Model
{
    protected $fillable = ['type', 'value', 'category_id'];

    public function topic()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /**
     * Find the first rule matching the given hashtags and free text, hashtags
     * checked first, then word rules in the order they were added.
     */
    public static function matchFor(array $hashtags, string $text): ?self
    {
        if ($hashtags) {
            $hashtags = array_map(fn ($h) => ltrim(mb_strtolower($h), '#'), $hashtags);
            $rule = static::where('type', 'hashtag')->whereIn('value', $hashtags)->oldest('id')->first();
            if ($rule) return $rule;
        }

        $text = mb_strtolower($text);
        foreach (static::where('type', 'word')->oldest('id')->get() as $rule) {
            if (str_contains($text, mb_strtolower($rule->value))) {
                return $rule;
            }
        }

        return null;
    }
}
