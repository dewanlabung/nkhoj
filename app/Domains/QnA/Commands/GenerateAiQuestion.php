<?php

namespace App\Domains\QnA\Commands;

use App\Domains\Blog\Commands\GenerateAiPost;
use App\Domains\Blog\Concerns\SyncsTags;
use App\Domains\QnA\Models\AiQuestionTopic;
use App\Domains\QnA\Models\Question;
use App\Models\UserEngagement\User;
use App\Services\AiQuestionParser;
use App\Services\GeminiClient;
use App\Services\SiteSettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Generates draft questions from configured topics using Gemini, the same way
 * ai:generate-recipes does for Recipes — same settings shape, same per-topic cadence.
 * Lands as status=pending (already excluded from every public Question query) rather than
 * a separate is_published flag, reusing the module's own existing "not visible yet" state.
 * Published questions are clearly marked AI-suggested in the UI — unlike a Post or Recipe,
 * a Question on a community board implies a real person has that problem.
 */
class GenerateAiQuestion extends Command
{
    use SyncsTags;

    protected $signature = 'ai:generate-questions {--topic=} {--force}';
    protected $description = 'Generate AI draft questions from configured topics using Gemini API';

    public function __construct(private GeminiClient $gemini)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $settings = app(SiteSettingsService::class)->get();
        $geminiKey   = $settings['gemini_api_key'] ?? env('GEMINI_API_KEY', '');
        $geminiModel = GenerateAiPost::resolveModel($settings['gemini_model'] ?? null);

        if (empty($settings['ai_question_enabled'])) {
            $this->info('AI question generation is off. Turn it on in Admin → AI Content → Settings.');
            return 0;
        }
        if (empty($geminiKey)) {
            $this->error('No Gemini API key configured. Set it in Admin → AI Content → Settings.');
            return 1;
        }

        $dailyLimit = max(0, (int) ($settings['ai_question_daily_limit'] ?? 5));
        $counter = 'ai-questions:' . now()->toDateString();
        Cache::add($counter, 0, now()->addDays(2));

        $query = AiQuestionTopic::where('is_active', true);
        if ($this->option('topic')) {
            $query->where('id', $this->option('topic'));
        }
        $topics = $query->get();

        if ($topics->isEmpty()) {
            $this->info('No active question topics found.');
            return 0;
        }

        $systemUser = User::where('role', 'admin')->first();
        if (!$systemUser) {
            $this->error('No admin user found to assign questions to.');
            return 1;
        }

        foreach ($topics as $topic) {
            if (!$this->option('force') && !$topic->isDueToday()) {
                $this->line("Skipping [{$topic->keyword}] — not due yet.");
                continue;
            }

            if (Cache::get($counter, 0) >= $dailyLimit) {
                $this->warn("Today's limit of {$dailyLimit} AI questions is used up; stopping.");
                break;
            }

            $languages = match ($topic->language) {
                'en'    => ['en'],
                'ne'    => ['ne'],
                default => ['en', 'ne'],
            };

            foreach ($languages as $lang) {
                if (Cache::get($counter, 0) >= $dailyLimit) {
                    break;
                }
                Cache::increment($counter);
                $this->generateQuestion($topic, $lang, $systemUser->id, $geminiKey, $geminiModel);
            }

            $topic->update(['last_run_at' => now()]);
        }

        $this->info('Done.');
        return 0;
    }

    /**
     * A drafted question reads like a real person's problem, so the rules focus on keeping
     * it a plausible, specific scenario rather than generic trivia, and on never stating a
     * visa rule, amount or date as fact — that's exactly the kind of claim that can mislead
     * a reader who trusts it's a real case.
     */
    private function writerRules(bool $isNepali): string
    {
        return $isNepali
            ? 'यो एउटा काल्पनिक तर यथार्थपरक प्रश्न हो, कुनै विशेष व्यक्तिको वास्तविक घटना होइन। कुनै भिसा नियम, रकम, म्याद वा मिति तथ्यको रूपमा नलेख्नुहोस् — आधिकारिक स्रोतबाट पुष्टि नभएसम्म। सामान्य, विशिष्ट परिस्थिति सुझाउनुहोस्, ठूलो दाबी वा कानुनी सल्लाह नदिनुहोस्। कच्चा HTML ट्याग वा Markdown चिन्ह कहिल्यै नलेख्नुहोस्।'
            : 'This is a plausible, specific scenario, not a real person\'s actual situation. Never state a visa rule, fee, deadline or date as fact unless it is common knowledge — this is a suggested discussion topic, not legal advice. Keep it a concrete, realistic situation, not generic trivia. Never write raw HTML tags or Markdown symbols.';
    }

    private function generateQuestion(AiQuestionTopic $topic, string $lang, int $authorId, string $geminiKey, string $geminiModel): void
    {
        $isNepali = $lang === 'ne';
        $langLabel = $isNepali ? 'Nepali (Devanagari script)' : 'English';
        $rules = $this->writerRules($isNepali);
        if (filled($topic->instructions)) {
            $rules = "Instructions for this topic:\n" . trim($topic->instructions) . "\n\n" . $rules;
        }

        $prompt = $isNepali
            ? "तपाईं नेपाली कोरियामा बस्ने आप्रवासी कामदारहरूको लागि एउटा समुदाय प्रश्नोत्तर मञ्चको लागि एउटा यथार्थपरक प्रश्न लेख्दै हुनुहुन्छ। निम्न विषयमा नेपाली भाषामा (देवनागरी लिपिमा) एउटा प्रश्न लेख्नुहोस्:\n\nविषय: {$topic->keyword}\n\nकृपया यो ढाँचामा जवाफ दिनुहोस्:\nSHIRSHAK: [प्रश्नको शीर्षक, एक वाक्य]\nBIBARAN: [प्रश्नको विस्तृत विवरण, २-४ अनुच्छेद, एक विशिष्ट परिस्थिति वर्णन गर्दै]\nTAGS: [3-5 ट्याग, अल्पविरामले छुट्याइएका]\n\n{$rules}"
            : "You are writing a realistic question for a community Q&A forum for Nepali migrant workers living in Korea. Write a question on the following topic in English:\n\nTopic: {$topic->keyword}\n\nRespond in this exact format:\nTITLE: [the question title, one sentence]\nCONTENT: [a detailed description of the question, 2-4 paragraphs, describing one specific situation]\nTAGS: [3-5 tags, comma separated]\n\n{$rules}";

        $generated = $this->gemini->generateText($prompt, $geminiKey, $geminiModel);
        if (!$generated) {
            $this->warn("  Failed to generate {$langLabel} question for [{$topic->keyword}]");
            return;
        }

        $parsed = AiQuestionParser::parse($generated, $isNepali);
        if (!$parsed['title'] || !$parsed['content']) {
            $this->warn("  Could not parse response for [{$topic->keyword}] ({$langLabel})");
            return;
        }

        $slug = Str::slug($parsed['title']) ?: 'ai-question';
        $base = $slug; $i = 1;
        while (Question::where('slug', $slug)->exists()) { $slug = "{$base}-{$i}"; $i++; }

        $question = Question::create([
            'user_id'              => $authorId,
            'title'                => $parsed['title'],
            'slug'                 => $slug,
            'content'              => $parsed['content'],
            'category_id'          => $topic->category_id,
            'ai_question_topic_id' => $topic->id,
            'status'               => 'pending',
        ]);

        $this->syncTagsOnto($question, implode(',', $parsed['tags']));

        $this->info("  Created {$langLabel} draft question: {$parsed['title']}");
    }
}
