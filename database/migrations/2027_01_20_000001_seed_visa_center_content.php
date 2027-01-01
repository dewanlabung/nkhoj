<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $types = [
        ['E-9', '비전문취업', 'गैर-व्यावसायिक रोजगार (EPS)', 'work', 'EPS प्रणालीमार्फत उत्पादन, निर्माण, कृषि आदिमा काम गर्ने भिसा।'],
        ['E-7-4', '숙련기능인력', 'दक्ष कामदार', 'work', 'केही वर्ष काम गरेका कामदारका लागि अंक प्रणालीमा आधारित दक्ष कामदार भिसा।'],
        ['E-7', '특정활동', 'विशेष पेसागत काम', 'work', 'तोकिएका पेसामा दक्ष वा व्यावसायिक काम गर्ने भिसा।'],
        ['D-2', '유학', 'विश्वविद्यालय अध्ययन', 'study', 'कोरियाका कलेज वा विश्वविद्यालयमा डिग्री अध्ययन।'],
        ['D-4', '일반연수', 'भाषा तथा सामान्य तालिम', 'study', 'कोरियन भाषा कोर्स वा सामान्य तालिम।'],
        ['D-10', '구직', 'रोजगार खोज्ने', 'study', 'अध्ययन वा योग्यता पछि काम खोज्ने अवधिको भिसा।'],
        ['D-8', '기업투자', 'लगानी भिसा', 'invest', 'कोरियामा लगानी गरी व्यवसाय चलाउने भिसा।'],
        ['F-2', '거주', 'दीर्घकालीन बसोबास', 'residence', 'लामो समय बस्ने अनुमति, यसका धेरै उपप्रकार छन्।'],
        ['F-2-R', '지역특화 거주', 'क्षेत्रीय बसोबास', 'residence', 'तोकिएका क्षेत्रमा बस्ने र काम गर्नेका लागि।'],
        ['F-5', '영주', 'स्थायी बसोबास', 'residence', 'कोरियामा स्थायी रूपमा बस्ने अनुमति।'],
        ['F-6', '결혼이민', 'विवाह आप्रवासी', 'residence', 'कोरियन नागरिकका जीवनसाथीका लागि।'],
        ['G-1', '기타', 'अन्य (शरणार्थी आवेदक आदि)', 'refugee', 'अन्य भिसामा नपर्ने विशेष अवस्था। शरणार्थी स्थिति सुरक्षा चाहिने व्यक्तिका लागि हो, बस्ने म्याद बढाउने उपाय होइन।'],
        ];
        foreach ($types as $sort => [$code, $ko, $ne, $group, $summary]) {
            DB::table('visa_types')->insertOrIgnore([
                'code' => $code, 'name_ko' => $ko, 'name_ne' => $ne, 'group' => $group, 'summary' => $summary,
                'sort' => ($sort + 1) * 10, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // A worked example of a test, hidden from members until an admin enters the official table.
        DB::table('visa_quizzes')->insertOrIgnore([
            'slug' => 'e74-sample', 'title' => 'E-7-4 अंक परीक्षण (नमुना)', 'visa_code' => 'E-7-4', 'pass_score' => 200,
            'intro' => 'यो नमुना हो। आधिकारिक अंक तालिका राखेर मात्र सदस्यलाई देखाउनुहोस्।', 'is_active' => false,
            'questions' => json_encode([
                ['text' => 'वार्षिक आम्दानी', 'options' => [['label' => 'कम', 'points' => 50], ['label' => 'मध्यम', 'points' => 80], ['label' => 'उच्च', 'points' => 120]]],
                ['text' => 'कोरियन भाषा', 'options' => [['label' => 'तह २', 'points' => 50], ['label' => 'तह ३', 'points' => 80], ['label' => 'तह ४ वा माथि', 'points' => 120]]],
                ['text' => 'उमेर', 'options' => [['label' => '१९–२६', 'points' => 30], ['label' => '२७–३३', 'points' => 60], ['label' => '३४–४०', 'points' => 30]]],
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
    }
};
