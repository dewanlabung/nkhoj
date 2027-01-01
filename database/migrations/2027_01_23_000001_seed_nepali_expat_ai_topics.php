<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ten AI post maker topics for Nepali workers and families living in Korea,
 * one per Life in Korea section, each written in Nepali twice a day as drafts
 * (an admin still publishes each one). A topic whose keyword already exists is
 * left as the owner set it.
 */
return new class extends Migration
{
    private const COMMON = 'Readers are Nepali workers and families living in South Korea, many on E-9 (EPS) visas. '
        . 'Write in simple, friendly Nepali. Keep Korean terms in Hangul with a Nepali explanation, for example 외국인등록증 (विदेशी दर्ता कार्ड). '
        . 'Make the SARAMSH a clear 2-3 sentence Nepali gist a reader can understand without opening the post. '
        . 'Give practical steps, and name the official place to check: HiKorea (hikorea.go.kr), Gov24 (gov24.go.kr), EPS (eps.go.kr), '
        . 'the Ministry of Employment and Labor, the 1345 immigration helpline or a local office. '
        . 'Write an evergreen guide, not breaking news, unless the context gives a news item with its date. '
        . 'Tags: 3-5 short tags, one of them नेपालीइनकोरिया.';

    public function up(): void
    {
        if (!Schema::hasTable('ai_post_topics') || !Schema::hasColumn('ai_post_topics', 'instructions')) {
            return;
        }

        foreach ($this->topics() as [$keyword, $categorySlug, $instructions]) {
            if (DB::table('ai_post_topics')->where('keyword', $keyword)->exists()) {
                continue;
            }

            DB::table('ai_post_topics')->insert([
                'keyword'      => $keyword,
                'instructions' => $instructions . "\n\n" . self::COMMON,
                'language'     => 'ne',
                'category_id'  => DB::table('categories')->where('slug', $categorySlug)->value('id'),
                'rss_source'   => null,
                'frequency'    => 'twice_daily',
                'is_active'    => true,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('ai_post_topics')->whereIn('keyword', array_column($this->topics(), 0))->delete();
    }

    private function topics(): array
    {
        return [
            ['EPS कामदारको अधिकार र रोजगारी नियम', 'eps-worker-rights',
                'Explain one rule of the Employment Permit System per post: contracts, wages and overtime, the minimum wage, '
                . 'changing workplaces, leave, severance pay, insurance, unpaid wages, or the departure guarantee insurance. '
                . 'Say what the worker can do and where to get free help (Ministry of Employment and Labor office, migrant worker support centres).'],
            ['भिसा अपग्रेड: E-9 बाट E-7-4, F-2 र F-5', 'visa-upgrade-paths',
                'Explain one part of moving to a better visa per post: who can apply for E-7-4, the points system, Korean language scores, '
                . 'income and length of stay, the documents, then F-2 and F-5. Remind readers that the rules change and to confirm on HiKorea or by calling 1345 before applying.'],
            ['Gov24 र सरकारी अनलाइन सेवा', 'gov24-e-government-services',
                'Show step by step how a foreign resident does one task online per post: certificates on Gov24, '
                . 'the certificate of domestic residence for foreigners, address change reports, the mobile residence card, '
                . 'HiKorea reservations and e-applications, or digital sign-in.'],
            ['स्थानीय सरकारी सेवा र सूचना', 'local-government-services',
                'Explain one service that si/gun/gu offices and community service centres (주민센터) give foreign residents per post: '
                . 'free Korean classes, multicultural family support centres, health centres (보건소), garbage and recycling rules, '
                . 'emergency alerts or local support programmes.'],
            ['विदेशीसम्बन्धी कानुन र कानुनी सहायता', 'legal-aid',
                'Explain one law or legal right that affects foreigners in Korea per post: registration and reporting duties, '
                . 'fines for overstaying, traffic law, housing deposits, workplace harassment, or how to get free legal help. '
                . 'Do not give legal advice for a specific case; point readers to free legal aid.'],
            ['मितव्ययी जीवन: कोरियामा पैसा बचाउने तरिका', 'thrifty-living-tricks',
                'Give one practical money-saving idea per post: transport refunds (K-Pass), cheap phone plans, utilities, '
                . 'second-hand markets (당근), shared housing, cooking at home, or sending money home at a lower fee. Give a simple sum to show the saving.'],
            ['किनमेल: सस्तो र भरपर्दो सामान कहाँ पाइन्छ', 'grocery-shopping',
                'Write one shopping guide per post: big marts (이마트, 홈플러스, 롯데마트), 다이소, traditional markets, '
                . 'online shopping (쿠팡 and others), Nepali and Asian food shops, discount days, and how returns work.'],
            ['कोरियामा गाडी किन्ने र चलाउने', 'buying-a-car',
                'Explain one step of owning a car in Korea per post: what a foreign resident needs to buy a new or used car, '
                . 'checking a used car, registration, insurance, taxes, converting a driving licence, or selling the car before going home.'],
            ['कोरियन भाषा: काम र दैनिक जीवनका वाक्य', 'everyday-korean-phrases',
                'Teach one situation per post (factory, hospital, bank, shop, landlord, phone call, EPS-TOPIK practice) with 8-10 Korean sentences. '
                . 'For each sentence give the Hangul, a Nepali pronunciation guide and the Nepali meaning.'],
            ['नेपाली खाना कोरियन मार्टको सामानबाट', 'grocery-shopping',
                'Write one Nepali recipe per post made with ingredients from a Korean mart, with the Korean names of the ingredients, '
                . 'an ingredient list with amounts, numbered steps, cooking time, and where to find hard-to-get spices in Korea.'],
        ];
    }
};
