<?php

use App\Domains\Visa\Models\VisaQuiz;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The "K-point E74" score table (점수표, 붙임1) as printed in the Ministry of Justice attachment the owner
 * supplied, made in November 2023. It says itself that items and points may change, so it is left unchecked
 * until an admin compares it with the current notice.
 */
return new class extends Migration
{
    private const TEST = <<<'TXT'
    # आवेदन दिन चाहिने शर्त (대상자 요건)
    पछिल्लो १० वर्षमा E-9, E-10 वा H-2 मा ४ वर्ष वा बढी बस्नुभएको र अहिलेको कार्यस्थलमा काम गर्दै हुनुहुन्छ? {e74_stay}
    - हो = yes | 0
    - होइन = no | !

    अहिलेको कार्यस्थलमा वार्षिक २,६०० 만원 वा बढी (कृषि, पशुपालन, माछापालन: २,५००) को २ वर्षभन्दा लामो रोजगार करार (근로계약) गर्न सकिन्छ? {e74_contract}
    - हो = yes | 0
    - होइन = no | !

    १ वर्षभन्दा बढी काम गरेको कम्पनीको सिफारिस (고용추천) पाउनुभएको छ? {e74_company}
    - हो = yes | 0
    - होइन = no | !

    यी मध्ये कुनै लागू हुन्छ? १० लाख वन वा बढी जरिवाना (벌금), कर बक्यौता (체납), अध्यागमन कानुन ४ पटक वा बढी उल्लंघन, अवैध बसाइ (불법체류) {e74_excluded}
    - कुनै पनि होइन = no | 0
    - हो = yes | !

    # आधारभूत अंक (기본항목)
    पछिल्लो २ वर्षको औसत वार्षिक आम्दानी (평균소득), 만원 मा। कृषि, पशुपालन, माछापालनमा २,४०० देखि गनिन्छ। {income_avg:number}
    * min 50
    - 2500-3499 | 50
    - 3500-4999 | 80
    - 5000- | 120

    कोरियन भाषा (한국어능력): TOPIK, सामाजिक एकीकरण कार्यक्रम (사회통합프로그램) वा पूर्व-परीक्षा {korean_level}
    * min 50
    - यीभन्दा कम = 0 | 0
    - २급 / २단계 / ४१–६० अंक = 2 | 50
    - ३급 / ३단계 / ६१–८० अंक = 3 | 80
    - ४급 / ४단계 / ८१ अंक वा बढी = 4 | 120

    उमेर (나이) {age:number}
    - 19-26 | 40
    - 27-33 | 60
    - 34-40 | 30
    - 41- | 10

    # थप अंक (가점)
    केन्द्रीय मन्त्रालय (중앙부처) वा प्रान्त/महानगर (광역지자체) को सिफारिस छ? {e74_public}
    - छैन = no | 0
    - छ = yes | 30

    रोजगारदाता कम्पनी (고용기업체) को सिफारिस छ? {e74_employer}
    - छैन = no | 0
    - छ = yes | 50

    अहिलेको कार्यस्थलमा ३ वर्ष वा बढी लगातार काम (근속) {e74_tenure}
    - छैन = no | 0
    - छ = yes | 20

    जनसंख्या घट्दो क्षेत्र (인구감소지역) वा 읍·면 क्षेत्रमा ३ वर्ष वा बढी काम {e74_region}
    - छैन = no | 0
    - छ = yes | 20

    प्राविधिक प्रमाणपत्र (자격증) वा कोरियन डिग्री (국내 학위) {e74_cert}
    - छैन = no | 0
    - छ = yes | 20

    कोरियाको सवारी चालक अनुमतिपत्र (국내 운전면허증) {e74_license}
    - छैन = no | 0
    - छ = yes | 10

    # घट्ने अंक (감점)
    १० लाख वनभन्दा कम जरिवाना (벌금) कति पटक? {e74_fine}
    - कहिल्यै होइन = 0 | 0
    - १ पटक = 1 | -5
    - २ पटक = 2 | -10
    - ३ पटक वा बढी = 3 | -20

    कर बक्यौताका कारण भिसा अनुमतिमा रोक (체납) कति पटक? {e74_arrears}
    - कहिल्यै होइन = 0 | 0
    - १ पटक = 1 | -5
    - २ पटक = 2 | -10
    - ३ पटक वा बढी = 3 | -15

    अध्यागमन कानुन (출입국관리법) उल्लंघन (३ पटकसम्म) कति पटक? {e74_violation}
    - कहिल्यै होइन = 0 | 0
    - १ पटक = 1 | -5
    - २ पटक = 2 | -10
    - ३ पटक = 3 | -15
    TXT;

    public function up(): void
    {
        $questions = VisaQuiz::parse(preg_replace('/^    /m', '', self::TEST));
        if ($questions && !DB::table('visa_quizzes')->where('slug', 'k-point-e74')->exists()) {
            DB::table('visa_quizzes')->insert([
                'slug' => 'k-point-e74', 'title' => 'K-point E74 अंक परीक्षण (숙련기능인력 점수제)', 'visa_code' => 'E-7-4', 'pass_score' => 200,
                'intro' => 'न्याय मन्त्रालय (법무부) को「K-point E74」점수표 (२०२३ नोभेम्बरको कागजात) अनुसार। अंक र शर्त पछि बदलिन सक्छन्; आवेदन अघि HiKorea को पछिल्लो सूचना हेर्नुहोस्।',
                'questions' => json_encode($questions, JSON_UNESCAPED_UNICODE), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // The same conditions drive the next-visa bars. Only a rule nobody has checked yet is rewritten.
        DB::table('visa_rules')->where('from_code', 'E-9')->where('to_code', 'E-7-4')->whereNull('checked_on')->update([
            'status' => 'conditional', 'min_months' => 48, 'updated_at' => now(),
            'conditions' => implode("\n", [
                'years_korea >= 4 | E-9, E-10 वा H-2 मा ४ वर्ष (पछिल्लो १० वर्षभित्र)',
                'income >= 2600 | वार्षिक २,६०० 만원 वा बढीको २ वर्षे रोजगार करार (कृषि/माछापालन २,५००)',
                'K-point E74 मा ३०० मध्ये २०० अंक; आम्दानी र कोरियन भाषामा कम्तीमा ५०–५० अंक',
                'भाषा: TOPIK २, KIIP तह २ वा पूर्व-परीक्षा ४१ अंक',
                '१ वर्षभन्दा बढी काम गरेको रोजगारदाताको सिफारिस (고용추천)',
            ]),
        ]);
    }

    public function down(): void
    {
        DB::table('visa_quizzes')->where('slug', 'k-point-e74')->delete();
    }
};
