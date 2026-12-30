<?php

namespace App\Domains\Visa\Models;

use Illuminate\Database\Eloquent\Model;

class VisaQuiz extends Model
{
    protected $fillable = ['slug', 'title', 'visa_code', 'intro', 'pass_score', 'questions', 'source_url', 'checked_on', 'is_active'];

    protected $casts = ['questions' => 'array', 'checked_on' => 'date', 'is_active' => 'boolean'];

    /**
     * The admin writes a test as plain text: a question line, then "- choice | points" lines,
     * and a blank line before the next question.
     *
     * @return array<int, array{text: string, options: array<int, array{label: string, points: int}>}>
     */
    public static function parse(string $text): array
    {
        $questions = [];
        foreach (preg_split('/\R\s*\R/u', trim($text)) as $block) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $block))));
            $options = [];
            foreach (array_slice($lines, 1) as $line) {
                if (preg_match('/^-\s*(.+?)\s*\|\s*(-?\d{1,4})$/u', $line, $m)) {
                    $options[] = ['label' => $m[1], 'points' => (int) $m[2]];
                } else {
                    return []; // one bad line rejects the whole text, so nothing is silently dropped
                }
            }
            if (count($options) < 2) {
                return [];
            }
            $questions[] = ['text' => $lines[0], 'options' => $options];
        }

        return $questions;
    }

    public function asText(): string
    {
        return collect($this->questions)->map(fn ($q) => $q['text'] . "\n" . collect($q['options'])->map(fn ($o) => "- {$o['label']} | {$o['points']}")->implode("\n"))->implode("\n\n");
    }
}
