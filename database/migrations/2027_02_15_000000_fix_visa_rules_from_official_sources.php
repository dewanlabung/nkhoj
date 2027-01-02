<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three path rules and the E-7-4 income bands, corrected after a check against official sources on 2 Jan 2027.
 * A row is changed only while it still holds the seeded values and nobody has checked it, so an admin's own
 * edits stay. No checked date is set: a person still compares each rule with its source in Admin → Visa → Rules.
 */
return new class extends Migration
{
    /** Ministry of Justice "Visa Navigator" (Dec 2022): F-2-7 on p. 34 and 53, long-term F-2 on p. 24 and 35. */
    private const NAVIGATOR = 'https://www.immigration.go.kr/bbs/immigration_eng/230/454086/download.do';

    /** Ministry of Justice press release, 20 Feb 2025: regional visas E-7-4R and F-2-R. */
    private const REGIONAL = 'https://www.immigration.go.kr/bbs/moj/182/477721/download.do';

    /** Ministry of Justice press release, 1 Jun 2026, attachment 3: the current E-7-4 point table. */
    private const E74_TABLE = 'https://www.immigration.go.kr/bbs/immigration/214/495389/download.do';

    private const REGION = "स्थानीय सरकारको सिफारिस\nजनसंख्या घट्दो क्षेत्रमा बसोबास र रोजगार";

    public function up(): void
    {
        $rules = [
            // from, to, seeded months, seeded conditions, new months, new conditions, source
            ['E-7', 'F-2', 12, 'अंक प्रणालीमा आवश्यक अंक', 36, implode("\n", [
                'अंक प्रणाली (점수제 우수인재, F-2-7) मा आवश्यक अंक',
                'D-5 देखि E-7-1 सम्मको भिसामा लगातार ३ वर्ष (D-2 र D-10 को समय गनिँदैन)',
                'वार्षिक आम्दानी (소득금액증명) ४,००० 만원 वा बढी भए ३ वर्षको शर्त लाग्दैन',
            ]), self::NAVIGATOR],
            ['E-7-4', 'F-2', 36, 'बसाइ अवधि र आम्दानीको शर्त', 60, implode("\n", [
                'E-1 देखि E-7 सम्मको भिसामा ५ वर्ष वा बढी (장기체류자, F-2-99; E-9 को समय गनिँदैन)',
                'kiip >= 4 | सामाजिक एकीकरण कार्यक्रम (사회통합프로그램) तह ४ वा पूर्व-परीक्षा (사전평가) ८१ अंक',
                'चाल-चलन र जीविका चलाउने क्षमताको शर्त',
            ]), self::NAVIGATOR],
            ['E-7-4R', 'F-2-R', 24, self::REGION, 36, self::REGION . "\n"
                . 'जनसंख्या घट्दो क्षेत्र (인구감소지역·인구감소관심지역) मा ३ वर्ष वा बढी बसेको', self::REGIONAL],
        ];
        foreach ($rules as [$from, $to, $oldMonths, $oldConditions, $months, $conditions, $source]) {
            DB::table('visa_rules')->where('from_code', $from)->where('to_code', $to)->whereNull('checked_on')
                ->where('min_months', $oldMonths)->where('conditions', $oldConditions)
                ->update(['min_months' => $months, 'conditions' => $conditions, 'source_url' => $source, 'updated_at' => now()]);
        }

        $this->updateIncomeBands();
    }

    /** The 2026 table has six income bands where the 2023 paper had three. Other questions are left as they are. */
    private function updateIncomeBands(): void
    {
        $quiz = DB::table('visa_quizzes')->where('slug', 'k-point-e74')->whereNull('checked_on')->first();
        if (!$quiz) {
            return;
        }
        $questions = json_decode($quiz->questions, true) ?: [];
        $seeded = [[2500, 3499, 50], [3500, 4999, 80], [5000, null, 120]];
        $bands = [[2500, 2999, 50], [3000, 3499, 65], [3500, 3999, 80], [4000, 4499, 95], [4500, 4999, 110], [5000, null, 120]];
        $changed = false;
        foreach ($questions as $i => $q) {
            if (($q['key'] ?? null) !== 'income_avg') {
                continue;
            }
            $now = array_map(fn ($o) => [$o['min'] ?? null, $o['max'] ?? null, $o['points'] ?? null], $q['options'] ?? []);
            if ($now !== $seeded) {
                return; // an admin has changed it
            }
            $questions[$i]['options'] = array_map(fn ($b) => [
                'label' => $b[0] . '-' . ($b[1] ?? ''), 'points' => $b[2], 'min' => $b[0], 'max' => $b[1],
            ], $bands);
            $changed = true;
        }
        if (!$changed) {
            return;
        }
        $values = ['questions' => json_encode($questions, JSON_UNESCAPED_UNICODE), 'updated_at' => now()];
        $oldIntro = 'न्याय मन्त्रालय (법무부) को「K-point E74」점수표 (२०२३ नोभेम्बरको कागजात) अनुसार। अंक र शर्त पछि बदलिन सक्छन्; आवेदन अघि HiKorea को पछिल्लो सूचना हेर्नुहोस्।';
        if ($quiz->intro === $oldIntro) {
            $values['intro'] = 'न्याय मन्त्रालय (법무부) को「K-point E74」점수표 अनुसार: आम्दानीका अंक २०२६ जुन १ को सूचनाबाट, बाँकी २०२३ नोभेम्बरको कागजातबाट। अंक र शर्त पछि बदलिन सक्छन्; आवेदन अघि HiKorea को पछिल्लो सूचना हेर्नुहोस्।';
            $values['source_url'] = self::E74_TABLE;
        }
        DB::table('visa_quizzes')->where('id', $quiz->id)->update($values);
    }

    public function down(): void
    {
    }
};
