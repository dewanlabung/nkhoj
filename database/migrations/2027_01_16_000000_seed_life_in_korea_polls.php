<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Starter polls for the Life in Korea topics. They begin with no votes and can be
 * closed or deleted in Admin → Polls.
 */
return new class extends Migration
{
    private const POLLS = [
        'visa-upgrade-paths' => ['तपाईं कुन भिसामा जाने तयारी गर्दै हुनुहुन्छ?', ['E-7-4 (दक्ष कामदार)', 'F-2 (बसोबास)', 'F-5 (स्थायी बसोबास)', 'अहिले कुनै योजना छैन']],
        'everyday-korean-phrases' => ['कोरियन भाषा सिक्न तपाईंलाई सबैभन्दा गाह्रो के लाग्छ?', ['बोल्न', 'सुनेर बुझ्न', 'व्याकरण', 'पढ्न र लेख्न']],
        'banking-remittances' => ['नेपालमा पैसा पठाउन तपाईं के प्रयोग गर्नुहुन्छ?', ['रेमिट्यान्स एप', 'बैंक', 'रेमिट काउन्टर', 'अन्य']],
        'housing-jeonse-wolse' => ['कोरियामा तपाईं कहाँ बस्नुहुन्छ?', ['कम्पनीको आवास', 'वल्से (मासिक भाडा)', 'जन्से (धरौटी)', 'साथीसँग साझा कोठा']],
        'eps-worker-rights' => ['कार्यस्थलमा तपाईंको मुख्य समस्या के हो?', ['ओभरटाइम र तलब', 'भाषा', 'सुरक्षा', 'खासै समस्या छैन']],
        'healthcare-nhis' => ['बिरामी पर्दा तपाईं पहिले के गर्नुहुन्छ?', ['नजिकको क्लिनिक जान्छु', 'फार्मेसीबाट औषधि लिन्छु', 'साथीलाई सोध्छु', 'त्यत्तिकै पर्खन्छु']],
        'thrifty-living-tricks' => ['महिनामा सबैभन्दा बढी खर्च के मा हुन्छ?', ['खाना', 'कोठा भाडा', 'फोन र यातायात', 'घरमा पठाउने पैसा']],
        'driving-license-conversion' => ['के तपाईंसँग कोरियाको ड्राइभिङ लाइसेन्स छ?', ['छ', 'बनाउँदै छु', 'छैन, तर बनाउन चाहन्छु', 'आवश्यक छैन']],
    ];

    public function up(): void
    {
        $author = DB::table('users')->where('role', 'admin')->orderBy('id')->value('id');
        if (!$author) {
            return;
        }

        foreach (self::POLLS as $slug => [$question, $options]) {
            if (DB::table('polls')->where('question', $question)->exists()) {
                continue;
            }
            $poll = DB::table('polls')->insertGetId([
                'author_id' => $author, 'category_id' => DB::table('categories')->where('slug', $slug)->value('id'),
                'question' => $question, 'allow_multiple' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($options as $text) {
                DB::table('poll_options')->insert(['poll_id' => $poll, 'text' => $text, 'votes_count' => 0, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // The homepage keeps the latest poll cached.
        Cache::forget('widget_voting_poll');
    }

    public function down(): void
    {
        DB::table('polls')->whereIn('question', array_column(self::POLLS, 0))->delete();
    }
};
