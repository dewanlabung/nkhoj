<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fourteen "Life in Korea" topics for the practical, day-to-day questions
 * migrant workers actually have (from a 14-theme content plan), each with an
 * icon, same as the existing Life in Korea topics. Also files a handful of
 * word/hashtag rules per topic, so a post that mentions the theme gets filed
 * there automatically (Admin > Topics > Rules / Activity) instead of staying
 * topic-less.
 */
return new class extends Migration {
    public function up(): void
    {
        $nextSort = (int) (DB::table('categories')->max('sort_order') ?? 0) + 1;

        foreach ($this->topics() as $topic) {
            $existing = DB::table('categories')->where('slug', $topic['slug'])->first();

            $categoryId = $existing->id ?? null;
            if (!$categoryId) {
                $categoryId = DB::table('categories')->insertGetId([
                    'slug'       => $topic['slug'],
                    'name_en'    => $topic['name_en'],
                    'sort_order' => $nextSort++,
                    'is_active'  => true,
                    'color'      => $topic['color'],
                    'icon'       => $topic['icon'],
                    'description' => $topic['description'],
                    'who_can_post' => 'everyone',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($topic['words'] as $word) {
                $this->fileRule('word', $word, $categoryId);
            }
            foreach ($topic['hashtags'] as $hashtag) {
                $this->fileRule('hashtag', $hashtag, $categoryId);
            }
        }
    }

    public function down(): void
    {
        // Kept: the site owner may have edited these topics or their rules,
        // and posts may already be filed under them.
    }

    /** Only inserts the rule if that (type, value) pair isn't already claimed by some topic. */
    private function fileRule(string $type, string $value, int $categoryId): void
    {
        $value = mb_strtolower(trim($value));
        if ($value === '' || DB::table('topic_rules')->where('type', $type)->where('value', $value)->exists()) {
            return;
        }

        DB::table('topic_rules')->insert([
            'type' => $type, 'value' => $value, 'category_id' => $categoryId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function topics(): array
    {
        $rows = [
            ['Thrifty Living Tricks', '💰', '#10b981', 'Ways to stretch a paycheck further in Korea.',
                ['thrifty living', 'money saving tips', 'budget tips', 'frugal living'], ['thriftyliving', 'savemoney']],
            ['Grocery Shopping', '🛒', '#f97316', 'Where and how to shop for groceries for less.',
                ['grocery shopping', 'grocery store', 'cheap groceries'], ['groceryshopping']],
            ['Everyday Korean Phrases', '🗣️', '#8b5cf6', 'Korean phrases for daily life, work and errands.',
                ['korean phrase', 'learn korean', 'daily korean phrases'], ['learnkorean']],
            ['Buying a Car', '🚗', '#3b82f6', 'Buying, financing and registering a car in Korea.',
                ['buying a car', 'used car korea', 'car loan korea'], ['buyingacar']],
            ['Visa Upgrade Paths', '🛂', '#d946ef', 'Moving from E-9 to E-7, and the F-2 points system.',
                ['e-9 to e-7', 'visa upgrade', 'f-2 points', 'e-7 visa'], ['visaupgrade']],
            ['Gov24 & e-Government Services', '🖥️', '#06b6d4', 'Getting things done on gov24.go.kr and other government sites.',
                ['gov24', 'government24', 'gov24.go.kr'], ['gov24']],
            ['EPS Worker Rights', '👷', '#f59e0b', 'Know-your-rights basics under the Employment Permit System.',
                ['eps worker', 'employment permit system', 'eps rights'], ['epsworker']],
            ['Local Government Services', '🏢', '#14b8a6', 'What your si/gun/gu office and community center can help with.',
                ['local government office', 'community service center', 'jumin center'], ['localgovernment']],
            ['Housing: Jeonse & Wolse', '🏠', '#0ea5e9', 'Deposits, contracts and the jeonse/wolse systems.',
                ['jeonse', 'wolse', 'housing deposit korea'], ['jeonse', 'wolse']],
            ['Healthcare & NHIS', '🏥', '#ec4899', 'Using National Health Insurance and getting treated in Korea.',
                ['nhis', 'national health insurance', 'hospital bill korea'], ['nhis']],
            ['Banking & Remittances', '🏦', '#eab308', 'Opening accounts and sending money home.',
                ['send money home', 'remittance', 'bank account korea'], ['remittance']],
            ['Year-End Tax Settlement', '🧾', '#64748b', 'Yeonmal jeongsan: what it is and how to get your refund.',
                ['year-end tax settlement', 'yeonmal jeongsan', 'tax refund korea'], ['yearendtax']],
            ['Driving License Conversion', '🪪', '#6366f1', "Converting a foreign driving license to a Korean one.",
                ['driving license conversion', 'convert driving license', "korean driver's license"], ['drivinglicense']],
            ['Legal Aid', '⚖️', '#dc2626', 'Free and low-cost legal help for migrant workers.',
                ['legal aid', 'free legal help', 'legal consultation'], ['legalaid']],
        ];

        return array_map(fn ($r) => [
            'name_en' => $r[0], 'slug' => Str::slug($r[0]), 'icon' => $r[1], 'color' => $r[2],
            'description' => $r[3], 'words' => $r[4], 'hashtags' => $r[5],
        ], $rows);
    }
};
