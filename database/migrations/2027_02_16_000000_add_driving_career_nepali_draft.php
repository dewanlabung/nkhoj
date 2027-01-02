<?php

use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\Hashtags;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Adds the Nepali article on changing careers to bus or truck driving in Korea
 * (eligibility by visa and the driver qualifications) as a DRAFT in the Visa Guide
 * topic, written in the site's article style (docs/AI_ARTICLE_STYLE.md). The owner
 * adds a thumbnail and publishes it from the edit page. Skipped if the slug exists.
 */
return new class extends Migration
{
    private const SLUG = 'korea-bus-truck-driver-career-visa-eligibility';

    public function up(): void
    {
        if (Post::withTrashed()->where('slug', self::SLUG)->exists()) {
            return;
        }
        $topicId = DB::table('categories')->where('slug', 'visa-guide')->value('id');
        $admin   = User::where('role', 'admin')->orderBy('id')->first();
        if (!$admin) {
            return;
        }

        $post = Post::create([
            'uuid'         => (string) Str::uuid(),
            'author_id'    => $admin->id,
            'category_id'  => $topicId,
            'slug'         => self::SLUG,
            'title'        => 'कोरियामा बस वा ट्रक चालक बन्ने: कुन भिसामा मिल्छ, के के चाहिन्छ?',
            'excerpt'      => 'कोरियामा बस वा मालवाहक ट्रक चलाउने काम गर्न दुईवटा कुरा चाहिन्छ: त्यस्तो काम गर्न दिने भिसा, र कोरियाली ठूलो सवारी लाइसेन्ससहित चालक योग्यता। F-5, F-6 र धेरैजसो F-2 भिसामा कामको सीमा छैन। E-9 भिसामा बस चालकको काम खुला छैन; सरकारले २०२४ मा यसको माग अस्वीकार गरेको थियो।',
            'body'         => $this->body(),
            'status'       => 'draft',
            'post_format'  => 'article',
            'seo_title'    => 'कोरियामा बस र ट्रक चालक बन्ने योग्यता: भिसा र आवश्यक कागजात (२०२७)',
            'seo_desc'     => 'F-2, F-2-R, F-5, F-6 र E-9 भिसामा चालकको काम गर्न मिल्छ कि मिल्दैन, र बस तथा ट्रक चालक योग्यताका सर्तहरू। | Korea bus and truck driver jobs for foreigners: visa eligibility and license requirements.',
            'sources'      => [
                ['label' => 'Korea JoongAng Daily, 2024-12-01, Labor Ministry rejects Seoul city\'s visa request for foreign bus drivers', 'url' => 'https://www.koreajoongangdaily.com/korea/labor-ministry-rejects-seoul-citys-visa-request-for-foreign-bus-drivers/11961137'],
                ['label' => 'Lacha, work permission by visa status (updated 2026-12-31)', 'url' => 'https://lacha.co.kr/korea-guide/en/korea-work-permission-by-visa-status/'],
                ['label' => 'Seoul Start, F-2-R regional visa guide (updated 2026-12)', 'url' => 'https://seoulstart.com/guides/f-2-r-regional-visa-guide'],
                ['label' => 'Seoul Metropolitan Government media hub, bus driver requirements (updated 2020-12-28, may be dated)', 'url' => 'https://mediahub.seoul.go.kr/archives/1162380'],
                ['label' => 'Easy Law (찾기쉬운 생활법령정보), transport business driver qualification', 'url' => 'https://www.easylaw.go.kr/CSA/template/hwp/csm/1151/2-1-1-17/parsed/content.view.html'],
                ['label' => 'Nepal News, 2026-07-04, E-7 visas via manpower agencies', 'url' => 'https://english.nepalnews.com/s/nation/ministry-clears-way-for-nepali-workers-to-pursue-south-korea-e-7-visas-via-manpower-agencies/'],
                ['label' => 'Embassy of Nepal, Seoul (notice list)', 'url' => 'https://kr.nepalembassy.gov.np/content/27/notice-regarding-current-situation-of-nepal/'],
            ],
            'article_faq'  => [
                ['q' => 'E-9 भिसामा बस चलाउन पाइन्छ?', 'a' => 'पाइँदैन। सियोलले माग गरेको थियो, तर श्रम मन्त्रालयले २०२४ डिसेम्बरमा अस्वीकार गर्‍यो।'],
                ['q' => 'F-2-R भिसामा चालकको काम गर्न मिल्छ?', 'a' => 'F-2-R मा प्रतिबन्धित काम बाहेक जुनसुकै क्षेत्रमा काम मिल्छ, तर सिफारिस गर्ने प्रदेशको क्षेत्रमै बस्नुपर्छ। चालकको कामबारे प्रदेश वा इमिग्रेसनमा पक्का गर्नुहोस्।'],
                ['q' => 'बस चालक योग्यता परीक्षा दिन कति वर्षको लाइसेन्स चाहिन्छ?', 'a' => 'पहिलो वर्ग साधारण वा माथिको लाइसेन्स एक वर्षभन्दा बढी भएको र उमेर २० वर्ष वा माथि।'],
                ['q' => 'ट्रक चलाउन कति अनुभव चाहिन्छ?', 'a' => '२ वर्षको ड्राइभिङ अनुभव, वा यात्री/मालवाहक सवारी चलाएको १ वर्षको अनुभव।'],
            ],
            'published_at' => null,
        ]);

        $ids = [];
        foreach (['चालक', 'बसचालक', 'ट्रकचालक', 'भिसा', 'नेपालीइनकोरिया'] as $name) {
            if ($tag = Hashtags::findOrCreate($name)) {
                $ids[] = $tag->id;
            }
        }
        $post->tags()->syncWithoutDetaching(array_unique($ids));
    }

    public function down(): void
    {
        // Kept: the owner may have edited or published it by the time this is rolled back.
    }

    private function body(): array
    {
        return [
            ['type' => 'paragraph', 'content' => '२०२७ अपडेट: कोरियामा चालकको काम कसले पाउँछ, र E-9 बाट त्यहाँसम्म कसरी पुग्ने?'],
            ['type' => 'paragraph', 'content' => 'कारखानाको काम छोडेर राम्रो तलबको चालक बन्ने चाहना धेरै नेपालीको छ। तर कोरियामा चालकको काम तपाईंको भिसाले अनुमति दिन्छ कि दिँदैन, त्यो पहिलो प्रश्न हो। यो लेखमा भिसाअनुसार योग्यता, र बस तथा ट्रक चालक बन्न चाहिने सर्तहरू छन्।'],
            ['type' => 'heading', 'content' => 'खण्ड १: कुन भिसामा चालकको काम गर्न सकिन्छ?'],
            ['type' => 'paragraph', 'content' => 'F-5 (स्थायी बसोबास): बसाइ र कामको दायरामा सीमा छैन।'],
            ['type' => 'paragraph', 'content' => 'F-6 (विवाह आप्रवासी): भिसाअनुसार रोजगारीको सीमा छैन।'],
            ['type' => 'paragraph', 'content' => 'F-2 (बसोबास): तपाईंको कार्डमा लेखिएको उप-प्रकारमा भर पर्छ। धेरै उप-प्रकारमा कामको सीमा छैन, तर केहीमा पहिलेकै क्षेत्रको काम मात्र मिल्छ।'],
            ['type' => 'paragraph', 'content' => 'F-2-R (क्षेत्रीय विशेष): जुवा, मनोरञ्जन बार जस्ता प्रतिबन्धित काम बाहेक जुनसुकै क्षेत्रमा काम गर्न मिल्छ। तर सिफारिस गर्ने प्रदेशको जनसंख्या घटेको क्षेत्रमा बस्नुपर्छ। पहिलो वर्ष कम्पनी बदल्न मिल्दैन, र कम्पनी बदल्दा नयाँ सिफारिस पत्र चाहिन्छ।'],
            ['type' => 'paragraph', 'content' => 'F-4 (प्रवासी कोरियाली): ३७ वटा प्रतिबन्धित पेसा बाहेक काम गर्न मिल्छ।'],
            ['type' => 'paragraph', 'content' => 'E-9 (EPS): तोकिएको कार्यस्थलको काम मात्र गर्न पाइन्छ। सियोलले मार्ग बस (마을버스) चालकका लागि E-9 माग गरेको थियो, तर श्रम मन्त्रालयले २०२४ डिसेम्बरमा अस्वीकार गर्‍यो। कारण: ठूलो सवारी लाइसेन्सपछि करिब एक वर्षको अभ्यास चाहिने, र विदेशी लाइसेन्स र भाषाको समस्या।'],
            ['type' => 'heading', 'content' => 'खण्ड २: E-9 बाट चालकको करियरसम्म पुग्ने बाटो'],
            ['type' => 'paragraph', 'content' => '१. E-9 मा काम गर्दै कोरियन भाषा (TOPIK) र आम्दानी बढाउनुहोस्।'],
            ['type' => 'paragraph', 'content' => '२. E-7-4 (दक्ष कामदार) वा क्षेत्रीय E-7-4R मा भिसा परिवर्तन गर्नुहोस्। E-9 र E-10 भिसावालाले F-2-R मा सिधै जान मिल्दैन; क्षेत्रीय E-7-4R मात्र उनीहरूको बाटो हो।'],
            ['type' => 'paragraph', 'content' => '३. त्यसपछि F-2 वा F-5 मा पुगेपछि चालकको काम रोज्न सकिन्छ।'],
            ['type' => 'paragraph', 'content' => 'यो लामो बाटो हो। हरेक चरणमा HiKorea वा 1345 मा नियम पक्का गर्नुहोस्।'],
            ['type' => 'heading', 'content' => 'खण्ड ३: बस चालक बन्न के चाहिन्छ?'],
            ['type' => 'paragraph', 'content' => 'लाइसेन्स: १종 대형 (पहिलो वर्ग ठूलो सवारी लाइसेन्स)।'],
            ['type' => 'paragraph', 'content' => 'योग्यता परीक्षाका सर्त: उमेर २० वर्ष वा माथि, र पहिलो वर्ग साधारण (1종 보통) वा माथिको लाइसेन्स एक वर्षभन्दा बढी समयदेखि भएको।'],
            ['type' => 'paragraph', 'content' => '운전적성정밀검사 (ड्राइभिङ योग्यता जाँच): 한국교통안전공단 (Korea Transportation Safety Authority) ले लिन्छ। यो पास गरेपछि मात्र योग्यता परीक्षा दिन पाइन्छ।'],
            ['type' => 'paragraph', 'content' => '버스운전자격시험 (बस चालक योग्यता परीक्षा): ४ विषय, ८० प्रश्न, ८० मिनेट। पास हुन ६०% (४८ सही) चाहिन्छ। प्रश्न ट्राफिक कानुन, सवारी हेरचाह, सुरक्षित चलाइ र यात्री सेवाबाट आउँछन्।'],
            ['type' => 'heading', 'content' => 'खण्ड ४: मालवाहक ट्रक चालक बन्न के चाहिन्छ?'],
            ['type' => 'paragraph', 'content' => 'मालवाहक सवारी चलाउन मिल्ने लाइसेन्स र उमेर १८ वर्ष वा माथि।'],
            ['type' => 'paragraph', 'content' => 'कम्तीमा २ वर्षको ड्राइभिङ अनुभव, वा यात्री/मालवाहक सवारी चलाएको १ वर्षको अनुभव।'],
            ['type' => 'paragraph', 'content' => 'ड्राइभिङ योग्यता जाँच पास।'],
            ['type' => 'paragraph', 'content' => '화물운송종사자격 परीक्षा पास र तालिम, वा तोकिएको संस्थामा सैद्धान्तिक र व्यावहारिक पाठ्यक्रम।'],
            ['type' => 'paragraph', 'content' => 'योग्यता बिना मालवाहक ढुवानी गरे ५० लाख वनसम्म जरिवाना हुन सक्छ।'],
            ['type' => 'heading', 'content' => 'खण्ड ५: नेपाली कामदारका लागि विशेष कुरा'],
            ['type' => 'paragraph', 'content' => 'कोरियामा धेरैजसो नेपाली E-9 (EPS) भिसामा छन्, त्यसैले चालकको काम सिधै रोज्न मिल्दैन। पहिलो लक्ष्य E-7-4 वा E-7-4R हो, र त्यसका लागि कोरियन भाषाको अंक सबैभन्दा ठूलो बाधा मानिन्छ।'],
            ['type' => 'paragraph', 'content' => 'नेपाल सरकारले २०२६ जुन २९ मा दक्ष नेपाली कामदारलाई निजी म्यानपावर एजेन्सीमार्फत E-7 भिसामा कोरिया पठाउने प्रक्रिया सहज बनाउने निर्णय गर्‍यो। यसमा सियोलस्थित नेपाली दूतावासले माग पत्र (demand letter) प्रमाणित गर्नुपर्छ। कुन पेसा समेटिन्छन् भन्ने खुलेको छैन; चालकको पेसा यसमा पर्छ भन्ने कुनै आधिकारिक सूचना भेटिएन।'],
            ['type' => 'paragraph', 'content' => 'ठगीबाट बच्नुहोस्: "बस चालकको भिसा मिलाइदिन्छु" भन्दै पैसा माग्नेको कुरा नपत्याउनुहोस्। E-9 मा बस चालकको काम खुला छैन। गुनासो ujuri.dofe.gov.np मा दर्ता गर्न सकिन्छ।'],
            ['type' => 'heading', 'content' => 'खण्ड ६: नेपाली लाइसेन्सको कुरा'],
            ['type' => 'paragraph', 'content' => 'यी सबै काममा कोरियाली लाइसेन्स चाहिन्छ। नेपाली लाइसेन्स कोरियामा बदल्न पहिले नेपाली दूतावासबाट लाइसेन्स प्रमाणीकरण गर्नुपर्ने हुन सक्छ; दूतावासको वेबसाइटमा "नेपाली ड्राइभिङ लाइसेन्स प्रमाणीकरण" सूचना छ। बदल्न मिल्छ कि नयाँ परीक्षा दिनुपर्छ, नजिकको 운전면허시험장 (ड्राइभिङ लाइसेन्स परीक्षा केन्द्र) मा सोध्नुहोस्।'],
            ['type' => 'heading', 'content' => 'निष्कर्ष'],
            ['type' => 'paragraph', 'content' => 'F-5, F-6 र कामको सीमा नभएको F-2 भिसा भएकाले बस वा ट्रक चालकको योग्यता लिएर करियर बदल्न सक्छन्। E-9 मा हुनुहुन्छ भने अहिले चालकको काम खुला छैन; पहिले E-7-4 र F-2 तर्फको बाटो तयार गर्नुहोस्।'],
            ['type' => 'heading', 'content' => 'थप जानकारी'],
            ['type' => 'paragraph', 'content' => 'HiKorea: https://www.hikorea.go.kr'],
            ['type' => 'paragraph', 'content' => '1345 (विदेशी सहायता केन्द्र)'],
            ['type' => 'paragraph', 'content' => '한국교통안전공단 (TS): ड्राइभिङ योग्यता जाँच र चालक योग्यता परीक्षा'],
            ['type' => 'paragraph', 'content' => 'नेपाली दूतावास, सियोल: https://kr.nepalembassy.gov.np'],
        ];
    }
};
