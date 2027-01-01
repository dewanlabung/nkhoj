<?php

namespace App\Domains\Recipes\Commands;

use App\Domains\Blog\Commands\GenerateAiPost;
use App\Domains\Blog\Concerns\SyncsTags;
use App\Domains\Recipes\Models\AiRecipeTopic;
use App\Domains\Recipes\Models\Recipe;
use App\Models\UserEngagement\User;
use App\Services\AiRecipeParser;
use App\Services\GeminiClient;
use App\Services\SiteSettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Generates draft recipes from configured topics using Gemini, the same way
 * ai:generate-posts does for Posts — same settings (Gemini key/model), same
 * per-topic cadence, same "draft for admin review" landing spot.
 */
class GenerateAiRecipe extends Command
{
    use SyncsTags;

    protected $signature = 'ai:generate-recipes {--topic=} {--force}';
    protected $description = 'Generate AI draft recipes from configured topics using Gemini API';

    public function __construct(private GeminiClient $gemini)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $settings = app(SiteSettingsService::class)->get();
        $geminiKey   = $settings['gemini_api_key'] ?? env('GEMINI_API_KEY', '');
        $geminiModel = GenerateAiPost::resolveModel($settings['gemini_model'] ?? null);

        if (empty($settings['ai_recipe_enabled'])) {
            $this->info('AI recipe generation is off. Turn it on in Admin → AI Content → Recipes.');
            return 0;
        }
        if (empty($geminiKey)) {
            $this->error('No Gemini API key configured. Set it in Admin → AI Content → Settings.');
            return 1;
        }

        $dailyLimit = max(0, (int) ($settings['ai_recipe_daily_limit'] ?? 5));
        $counter = 'ai-recipes:' . now()->toDateString();
        Cache::add($counter, 0, now()->addDays(2));

        $query = AiRecipeTopic::where('is_active', true);
        if ($this->option('topic')) {
            $query->where('id', $this->option('topic'));
        }
        $topics = $query->get();

        if ($topics->isEmpty()) {
            $this->info('No active recipe topics found.');
            return 0;
        }

        $systemUser = User::where('role', 'admin')->first();
        if (!$systemUser) {
            $this->error('No admin user found to assign recipes to.');
            return 1;
        }

        foreach ($topics as $topic) {
            if (!$this->option('force') && !$topic->isDueToday()) {
                $this->line("Skipping [{$topic->keyword}] — not due yet.");
                continue;
            }

            if (Cache::get($counter, 0) >= $dailyLimit) {
                $this->warn("Today's limit of {$dailyLimit} AI recipes is used up; stopping.");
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
                $this->generateRecipe($topic, $lang, $systemUser->id, $geminiKey, $geminiModel);
            }

            $topic->update(['last_run_at' => now()]);
        }

        $this->info('Done.');
        return 0;
    }

    /**
     * Writer rules every AI-generated recipe must follow. A recipe idea has no external
     * fact to check against (unlike a news topic), but amounts/times/safety claims are
     * still real claims a reader will act on in their own kitchen.
     */
    private function writerRules(bool $isNepali): string
    {
        return $isNepali
            ? 'हरेक सामग्रीको मात्रा यथार्थपरक राख्नुहोस्। तयारी र पकाउने समयलाई अनुमानित भन्नुहोस्, ठ्याक्कै होइन। '
                . 'कुनै खास आन्तरिक तापक्रम वा खाद्य सुरक्षा दाबी तथ्यको रूपमा नलेख्नुहोस् — साधारण सुरक्षित अभ्यास मात्र सुझाउनुहोस्। '
                . 'कुनै परिकारलाई विशेष क्षेत्रको "प्रामाणिक" भनेर दाबी नगर्नुहोस्। कच्चा HTML ट्याग वा Markdown चिन्ह कहिल्यै नलेख्नुहोस्।'
            : 'Keep every ingredient amount realistic for the servings given. State prep/cook times as approximate, not exact. '
                . 'Never state a specific internal temperature or food-safety claim as fact — suggest only ordinary safe practice. '
                . 'Never claim a dish is "authentic" to a specific region. Never write raw HTML tags or Markdown symbols.';
    }

    private function generateRecipe(AiRecipeTopic $topic, string $lang, int $authorId, string $geminiKey, string $geminiModel): void
    {
        $isNepali = $lang === 'ne';
        $langLabel = $isNepali ? 'Nepali (Devanagari script)' : 'English';
        $rules = $this->writerRules($isNepali);
        if (filled($topic->instructions)) {
            $rules = "Instructions for this topic:\n" . trim($topic->instructions) . "\n\n" . $rules;
        }
        $cuisineHint = $topic->cuisine_type ? " (cuisine: {$topic->cuisine_type})" : '';

        $prompt = $isNepali
            ? "तपाईं एक रसोई लेखक हुनुहुन्छ। निम्न विषयमा नेपाली भाषामा (देवनागरी लिपिमा) एउटा परिकारको रेसिपी लेख्नुहोस्:\n\nविषय: {$topic->keyword}{$cuisineHint}\n\nकृपया यो ढाँचामा जवाफ दिनुहोस्:\nSHIRSHAK: [परिकारको नाम]\nBIBARAN: [१-२ वाक्यको विवरण]\nKHANA_PRAKAR: [खाना प्रकार, जस्तै नेपाली, कोरियाली]\nKHANE_BELA: [breakfast/lunch/dinner/snack/dessert मध्ये एक]\nKATHINAI: [easy/medium/hard मध्ये एक]\nTAYARI_SAMAY: [जस्तै \"15 मिनेट\"]\nPAKAUNE_SAMAY: [जस्तै \"30 मिनेट\"]\nMATRA: [जस्तै \"4 जनाको लागि\"]\nSAMAGRI:\n- [मात्रा] | [सामग्री]\n- [मात्रा] | [सामग्री]\nBIDHI:\n[पूरा पकाउने विधि, चरणबद्ध अनुच्छेदमा]\nTIPPANI: [वैकल्पिक टिप्पणी]\nTAGS: [3-5 ट्याग, अल्पविरामले छुट्याइएका]\n\n{$rules}"
            : "You are a recipe writer. Write a recipe in English for the following dish idea:\n\nTopic: {$topic->keyword}{$cuisineHint}\n\nRespond in this exact format:\nTITLE: [dish name]\nDESCRIPTION: [1-2 sentence description]\nCUISINE: [cuisine type, e.g. Nepali, Korean]\nMEAL: [one of breakfast/lunch/dinner/snack/dessert]\nDIFFICULTY: [one of easy/medium/hard]\nPREP_TIME: [e.g. \"15 mins\"]\nCOOK_TIME: [e.g. \"30 mins\"]\nSERVINGS: [e.g. \"4\"]\nINGREDIENTS:\n- [amount] | [ingredient]\n- [amount] | [ingredient]\nBODY:\n[full cooking method, step by step paragraphs]\nNOTES: [optional note]\nTAGS: [3-5 tags, comma separated]\n\n{$rules}";

        $generated = $this->gemini->generateText($prompt, $geminiKey, $geminiModel);
        if (!$generated) {
            $this->warn("  Failed to generate {$langLabel} recipe for [{$topic->keyword}]");
            return;
        }

        $parsed = AiRecipeParser::parse($generated, $isNepali);
        if (!$parsed['title'] || empty($parsed['ingredients'])) {
            $this->warn("  Could not parse response for [{$topic->keyword}] ({$langLabel})");
            return;
        }

        $slug = Str::slug($parsed['title']) ?: 'ai-recipe';
        $base = $slug; $i = 1;
        while (Recipe::where('slug', $slug)->exists()) { $slug = "{$base}-{$i}"; $i++; }

        $recipe = Recipe::create([
            'uuid'          => (string) Str::uuid(),
            'user_id'       => $authorId,
            'title'         => $parsed['title'],
            'slug'          => $slug,
            'description'   => $parsed['description'],
            'body'          => $parsed['body'],
            'notes'         => $parsed['notes'] ?: null,
            'category_id'   => $topic->category_id,
            'ai_recipe_topic_id' => $topic->id,
            'cuisine_type'  => $parsed['cuisine_type'] ?: $topic->cuisine_type,
            'meal_type'     => $parsed['meal_type'],
            'difficulty'    => $parsed['difficulty'],
            'prep_time'     => $parsed['prep_time'] ?: null,
            'cook_time'     => $parsed['cook_time'] ?: null,
            'servings'      => $parsed['servings'] ?: null,
            'ingredients'   => $parsed['ingredients'],
            'is_published'  => false,
        ]);

        $this->syncTagsOnto($recipe, implode(',', $parsed['tags']));

        $this->info("  Created {$langLabel} draft recipe: {$parsed['title']}");
    }
}
