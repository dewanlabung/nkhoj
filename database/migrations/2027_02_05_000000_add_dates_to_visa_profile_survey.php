<?php

use App\Domains\Visa\Models\VisaQuiz;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The profile survey asks for the dates the countdown and journey charts need. An admin's own edits are kept. */
return new class extends Migration
{
    private const STEP = <<<'TXT'
    # मिति र अर्को कदम
    अहिलेको भिसा सुरु मिति {visa_start:date}

    भिसा सकिने मिति (체류기간 만료일) {visa_end:date}

    श्रम करार सुरु मिति {contract_start:date}

    श्रम करार सकिने मिति (근로계약 만료일) {contract_end:date}

    अर्को भिसा, सम्भावित (다음 체류자격) {next_code:visa}

    अर्को भिसा कहिले {next_date:date}

    लक्ष्य भिसा कहिले {goal_date:date}
    TXT;

    public function up(): void
    {
        $row = DB::table('visa_quizzes')->where('slug', 'profile')->first();
        if (!$row) {
            return;
        }
        $questions = json_decode($row->questions, true);
        $have = array_column($questions, 'key');
        $new = array_values(array_filter(VisaQuiz::parse(preg_replace('/^    /m', '', self::STEP)), fn ($q) => !in_array($q['key'], $have, true)));
        if (!$new) {
            return;
        }
        // After the first step.
        $first = $questions[0]['step'] ?? null;
        $at = 0;
        while ($at < count($questions) && ($questions[$at]['step'] ?? null) === $first) {
            $at++;
        }
        array_splice($questions, $at, 0, $new);
        DB::table('visa_quizzes')->where('slug', 'profile')->update(['questions' => json_encode($questions, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
    }

    public function down(): void {}
};
