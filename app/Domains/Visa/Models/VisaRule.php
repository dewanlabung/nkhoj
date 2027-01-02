<?php

namespace App\Domains\Visa\Models;

use Illuminate\Database\Eloquent\Model;

/** One possible change from a visa to another, and what it needs. */
class VisaRule extends Model
{
    public const STATUSES = ['open' => 'Open', 'conditional' => 'Conditional', 'forbidden' => 'Forbidden'];

    /** What a condition line can test, as "fact >= number | words shown to the member". */
    public const FACTS = ['years_korea', 'months_on_visa', 'age', 'kiip', 'topik', 'income', 'degree', 'married'];

    protected $fillable = ['from_code', 'to_code', 'status', 'min_months', 'conditions', 'source_url', 'checked_on', 'is_active'];

    protected $casts = ['checked_on' => 'date', 'is_active' => 'boolean', 'min_months' => 'integer'];

    /**
     * What members may be shown: every rule that is switched on. A rule with no checked date is shown too,
     * marked as not yet compared with an official source. To hide a rule, switch it off.
     */
    public function scopeVisible($query)
    {
        return $query->where('is_active', true);
    }

    /** @return array<int, array{fact: ?string, op: ?string, value: ?int, label: string}> */
    public function conditionList(): array
    {
        $list = [];
        foreach (preg_split('/\R/u', (string) $this->conditions) as $line) {
            if (($line = trim($line)) === '') {
                continue;
            }
            if (preg_match('/^(' . implode('|', self::FACTS) . ')\s*(>=|<=)\s*(\d{1,7})\s*\|\s*(.+)$/u', $line, $m)) {
                $list[] = ['fact' => $m[1], 'op' => $m[2], 'value' => (int) $m[3], 'label' => trim($m[4])];
            } else {
                $list[] = ['fact' => null, 'op' => null, 'value' => null, 'label' => $line]; // for a person to judge
            }
        }

        return $list;
    }

    public function needsMarriage(): bool
    {
        return $this->to_code === 'F-6' || collect($this->conditionList())->contains('fact', 'married');
    }
}
