<?php

use App\Domains\Visa\Models\VisaQuiz;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Portfolio questions for the profile survey: certificates, recommendation, assets, investment, housing deposit. */
return new class extends Migration
{
    private const STEP = <<<'TXT'
    # सम्पत्ति, प्रमाण र सिफारिस
    राष्ट्रिय प्राविधिक प्रमाणपत्रको नाम (국가기술자격증) {cert_national:text}

    स्थानीय सरकारको सिफारिस (지방자치단체 추천) {recommend_local}
    - छैन = none | 0
    - प्रक्रियामा = applied | 0
    - पाएको छु = yes | 0

    कुल सम्पत्ति, 만원 मा (자산) {assets:number}
    - 0- | 0

    लगानी, 만원 मा (투자금) {investment:number}
    - 0- | 0

    घर धरौटी वा ग्यारेन्टी रकम, 만원 मा (주거 보증금) {home_deposit:number}
    - 0- | 0
    TXT;

    public function up(): void
    {
        $row = DB::table('visa_quizzes')->where('slug', 'profile')->first();
        if (!$row) {
            return;
        }
        $questions = json_decode($row->questions, true);
        $have = array_column($questions, 'key');
        $new = array_filter(VisaQuiz::parse(preg_replace('/^    /m', '', self::STEP)), fn ($q) => !in_array($q['key'], $have, true));
        if ($new) {
            DB::table('visa_quizzes')->where('slug', 'profile')->update(['questions' => json_encode(array_merge($questions, array_values($new)), JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        }
    }

    public function down(): void {}
};
