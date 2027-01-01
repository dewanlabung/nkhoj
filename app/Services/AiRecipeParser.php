<?php

namespace App\Services;

/**
 * Parses the raw text Gemini returns for an AI-generated recipe idea into the same field
 * shape the human recipe composer saves (RecipeController::store). Pure, no I/O, so it can
 * be unit tested directly — same role AiArticleParser plays for posts.
 */
class AiRecipeParser
{
    public static function parse(string $text, bool $isNepali): array
    {
        $titleKey       = $isNepali ? 'SHIRSHAK' : 'TITLE';
        $descriptionKey = $isNepali ? 'BIBARAN' : 'DESCRIPTION';
        $cuisineKey     = $isNepali ? 'KHANA_PRAKAR' : 'CUISINE';
        $mealKey        = $isNepali ? 'KHANE_BELA' : 'MEAL';
        $difficultyKey  = $isNepali ? 'KATHINAI' : 'DIFFICULTY';
        $prepKey        = $isNepali ? 'TAYARI_SAMAY' : 'PREP_TIME';
        $cookKey        = $isNepali ? 'PAKAUNE_SAMAY' : 'COOK_TIME';
        $servingsKey    = $isNepali ? 'MATRA' : 'SERVINGS';
        $ingredientsKey = $isNepali ? 'SAMAGRI' : 'INGREDIENTS';
        $bodyKey        = $isNepali ? 'BIDHI' : 'BODY';
        $notesKey       = $isNepali ? 'TIPPANI' : 'NOTES';

        preg_match("/{$titleKey}:\s*(.+)/u", $text, $titleMatch);
        preg_match("/{$descriptionKey}:\s*(.+?)\s*(?:{$cuisineKey}:|$)/su", $text, $descMatch);
        preg_match("/{$cuisineKey}:\s*(.+)/u", $text, $cuisineMatch);
        preg_match("/{$mealKey}:\s*(.+)/u", $text, $mealMatch);
        preg_match("/{$difficultyKey}:\s*(.+)/u", $text, $difficultyMatch);
        preg_match("/{$prepKey}:\s*(.+)/u", $text, $prepMatch);
        preg_match("/{$cookKey}:\s*(.+)/u", $text, $cookMatch);
        preg_match("/{$servingsKey}:\s*(.+)/u", $text, $servingsMatch);
        preg_match("/{$ingredientsKey}:\s*(.+?)(?:{$bodyKey}:|$)/su", $text, $ingredientsMatch);
        preg_match("/{$bodyKey}:\s*(.+?)(?:{$notesKey}:|TAGS:|$)/su", $text, $bodyMatch);
        preg_match("/{$notesKey}:\s*(.+?)(?:TAGS:|$)/su", $text, $notesMatch);
        preg_match('/TAGS:\s*(.+)/u', $text, $tagsMatch);

        return [
            'title'       => AiArticleParser::clean($titleMatch[1] ?? ''),
            'description' => AiArticleParser::clean($descMatch[1] ?? ''),
            'cuisine_type'=> AiArticleParser::clean($cuisineMatch[1] ?? ''),
            'meal_type'   => self::normalizeMeal($mealMatch[1] ?? ''),
            'difficulty'  => self::normalizeDifficulty($difficultyMatch[1] ?? ''),
            'prep_time'   => AiArticleParser::clean($prepMatch[1] ?? ''),
            'cook_time'   => AiArticleParser::clean($cookMatch[1] ?? ''),
            'servings'    => AiArticleParser::clean($servingsMatch[1] ?? ''),
            'ingredients' => self::parseIngredients($ingredientsMatch[1] ?? ''),
            'body'        => AiArticleParser::cleanBody($bodyMatch[1] ?? ''),
            'notes'       => AiArticleParser::clean($notesMatch[1] ?? ''),
            'tags'        => array_values(array_filter(array_map(fn ($t) => trim($t, " \t#[]"), explode(',', $tagsMatch[1] ?? '')))),
        ];
    }

    /** Each line "- amount | item" (or just "- item" with no amount). */
    private static function parseIngredients(string $block): array
    {
        $ingredients = [];
        foreach (preg_split('/\r?\n/', trim($block)) as $line) {
            $line = trim($line, " \t-•");
            if ($line === '') continue;
            [$amount, $item] = array_pad(explode('|', $line, 2), 2, null);
            if ($item === null) {
                // No "|" separator: the whole line is the item, no amount given.
                $item = $amount;
                $amount = '';
            }
            $item = AiArticleParser::clean((string) $item);
            if ($item === '') continue;
            $ingredients[] = ['amount' => AiArticleParser::clean((string) $amount), 'item' => $item];
        }
        return $ingredients;
    }

    private static function normalizeMeal(string $raw): ?string
    {
        $raw = strtolower(trim(AiArticleParser::clean($raw)));
        foreach (['breakfast', 'lunch', 'dinner', 'snack', 'dessert'] as $valid) {
            if (str_contains($raw, $valid)) return $valid;
        }
        return null;
    }

    private static function normalizeDifficulty(string $raw): string
    {
        $raw = strtolower(trim(AiArticleParser::clean($raw)));
        foreach (['easy', 'medium', 'hard'] as $valid) {
            if (str_contains($raw, $valid)) return $valid;
        }
        return 'easy';
    }

}
