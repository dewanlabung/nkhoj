<?php

namespace App\Domains\Visa\Models;

use Illuminate\Database\Eloquent\Model;

class VisaQuiz extends Model
{
    protected $fillable = ['slug', 'title', 'visa_code', 'intro', 'pass_score', 'questions', 'source_url', 'checked_on', 'is_active'];

    protected $casts = ['questions' => 'array', 'checked_on' => 'date', 'is_active' => 'boolean'];

    public const TYPES = ['choice', 'multi', 'number', 'text', 'date', 'visa'];

    /**
     * The admin writes a test as plain text, one blank line between questions:
     *
     *   # Step name                        (optional; applies until the next one)
     *   Question {key:type}                ({key} and :type are optional; type is choice unless given)
     *   - label = value | points           (= value is optional)
     *   - 18-24 | 5                        (number questions take ranges; "25-" and "-17" are open ended)
     *   - label | !                        (choosing this means not eligible, whatever the points)
     *   * min 50                           (fewer points than this on the question means not eligible)
     *   * cap 40                           (the whole step never counts for more than this)
     *
     * Text, date and visa questions need no choices. One bad line rejects the whole text.
     */
    public static function parse(string $text): array
    {
        $questions = [];
        $step = null;
        foreach (preg_split('/\R\s*\R/u', trim($text)) as $block) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $block)), fn ($l) => $l !== ''));
            while ($lines && str_starts_with($lines[0], '#')) {
                $step = trim(ltrim(array_shift($lines), '# ')) ?: null;
            }
            if (!$lines) {
                continue;
            }
            $q = ['text' => $lines[0]];
            $type = 'choice';
            if (preg_match('/^(.+?)\s*\{([a-z0-9_]{1,30})(?::([a-z]+))?\}$/u', $lines[0], $m)) {
                $q = ['text' => $m[1], 'key' => $m[2]];
                $type = $m[3] ?? 'choice';
            }
            if (!in_array($type, self::TYPES, true)) {
                return [];
            }
            $options = [];
            foreach (array_slice($lines, 1) as $line) {
                if (preg_match('/^\*\s*(min|cap)\s+(\d{1,4})$/u', $line, $m)) {
                    $q[$m[1]] = (int) $m[2];
                    continue;
                }
                if (!preg_match('/^-\s*(.+?)\s*\|\s*(-?\d{1,4}|!)$/u', $line, $m)) {
                    return [];
                }
                $option = ['label' => $m[1], 'points' => (int) $m[2]] + ($m[2] === '!' ? ['block' => true] : []);
                if ($type === 'number') {
                    if (!preg_match('/^(\d{0,7})\s*-\s*(\d{0,7})$/', $m[1], $r) || ($r[1] === '' && $r[2] === '')) {
                        return [];
                    }
                    $option += ['min' => $r[1] === '' ? null : (int) $r[1], 'max' => $r[2] === '' ? null : (int) $r[2]];
                } elseif (preg_match('/^(.+?)\s+=\s+([^=]{1,60})$/u', $m[1], $v)) {
                    $option = ['label' => $v[1], 'value' => trim($v[2])] + $option;
                }
                $options[] = $option;
            }
            $needed = ['choice' => 2, 'multi' => 1, 'number' => 1][$type] ?? 0;
            if (count($options) < $needed || (in_array($type, ['text', 'date'], true) && $options)) {
                return [];
            }
            $q['options'] = $options;
            if ($type !== 'choice') {
                $q['type'] = $type;
            }
            if ($step !== null) {
                $q['step'] = $step;
            }
            $questions[] = $q;
        }

        return $questions;
    }

    public function asText(): string
    {
        $step = null;

        return collect($this->questions)->map(function ($q) use (&$step) {
            $head = '';
            if (($q['step'] ?? null) !== $step) {
                $step = $q['step'] ?? null;
                $head = '# ' . $step . "\n";
            }
            $mark = isset($q['key']) ? ' {' . $q['key'] . (isset($q['type']) ? ':' . $q['type'] : '') . '}' : '';
            $options = (isset($q['min']) ? "\n* min {$q['min']}" : '') . (isset($q['cap']) ? "\n* cap {$q['cap']}" : '')
                . collect($q['options'] ?? [])->map(fn ($o) => "\n- {$o['label']}" . (isset($o['value']) ? " = {$o['value']}" : '') . ' | ' . (empty($o['block']) ? $o['points'] : '!'))->implode('');

            return $head . $q['text'] . $mark . $options;
        })->implode("\n\n");
    }
}
