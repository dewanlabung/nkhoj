<?php

use App\Domains\Visa\Models\VisaQuiz;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The profile survey, with every point at zero until the admin sets them, and the Visa Guide topic. */
return new class extends Migration
{
    private const SURVEY = <<<'TXT'
    # कोरिया र भिसा
    कोरिया प्रवेश मिति (입국일) {entry_date:date}

    अहिलेको भिसा (체류자격) {visa_code:visa}

    लक्ष्य भिसा (목표 체류자격) {goal_code:visa}

    उमेर {age:number}
    - 15- | 0

    # भाषा र शिक्षा
    KIIP तह (사회통합프로그램) {kiip}
    - छैन = 0 | 0
    - तह १ = 1 | 0
    - तह २ = 2 | 0
    - तह ३ = 3 | 0
    - तह ४ = 4 | 0
    - तह ५ = 5 | 0

    TOPIK तह (한국어능력시험) {topik}
    - छैन = 0 | 0
    - तह १–२ = 2 | 0
    - तह ३–४ = 4 | 0
    - तह ५–६ = 6 | 0

    सबैभन्दा माथिल्लो शिक्षा (학력) {degree}
    - डिग्री छैन = 0 | 0
    - डिप्लोमा (전문학사) = 1 | 0
    - स्नातक (학사) = 2 | 0
    - स्नातकोत्तर (석사) = 3 | 0
    - विद्यावारिधि (박사) = 4 | 0

    पढाइ कहाँ गर्नुभयो? {study_country}
    - नेपाल = nepal | 0
    - कोरिया = korea | 0
    - दुवै = both | 0

    संकाय वा विभाग (전공) {faculty:text}

    # काम, सीप र सेवा
    वार्षिक आम्दानी, 만원 मा {income:number}
    - 0- | 0

    प्रमाणपत्र र सीप {certs:multi}
    - फोर्कलिफ्ट (지게차운전기능사) = forklift | 0
    - सवारी चालक अनुमतिपत्र (운전면허) = drive | 0
    - अन्य प्राविधिक प्रमाणपत्र (자격증) = technical | 0

    स्वयंसेवा घण्टा (자원봉사) {volunteer:number}
    - 0- | 0
    TXT;

    public function up(): void
    {
        $questions = VisaQuiz::parse(preg_replace('/^    /m', '', self::SURVEY));
        if ($questions && !DB::table('visa_quizzes')->where('slug', 'profile')->exists()) {
            DB::table('visa_quizzes')->insert([
                'slug' => 'profile', 'title' => 'मेरो प्रोफाइल सर्वे', 'intro' => 'आफ्नो विवरण भर्नुहोस्, अनि आफ्नो तयारी र लक्ष्य एकै ठाउँमा हेर्नुहोस्।',
                'pass_score' => 0, 'questions' => json_encode($questions, JSON_UNESCAPED_UNICODE), 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        if (!DB::table('categories')->where('slug', 'visa-guide')->exists()) {
            DB::table('categories')->insert([
                'slug' => 'visa-guide', 'name_en' => 'Visa Guide', 'name_ne' => 'भिसा गाइड', 'description' => 'कोरियाको भिसा (비자) बारे लेख, प्रश्न, पोल र अपडेट।',
                'sort_order' => 50, 'is_active' => true, 'icon' => '🛂', 'color' => '#4f46e5', 'created_at' => now(), 'updated_at' => now(),
            ]);
            Cache::forget('menu_categories');
        }
    }

    public function down(): void
    {
        DB::table('visa_quizzes')->where('slug', 'profile')->delete();
    }
};
