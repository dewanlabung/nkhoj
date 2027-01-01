<?php

namespace Tests\Unit\Services;

use App\Services\AiRecipeParser;
use Tests\TestCase;

class AiRecipeParserTest extends TestCase
{
    public function test_parses_an_english_recipe_response(): void
    {
        $text = <<<'TEXT'
        TITLE: Quick Nepali Aloo Tama
        DESCRIPTION: A tangy bamboo shoot and potato curry.
        CUISINE: Nepali
        MEAL: lunch
        DIFFICULTY: medium
        PREP_TIME: 15 mins
        COOK_TIME: 30 mins
        SERVINGS: 4
        INGREDIENTS:
        - 2 cups | bamboo shoots
        - 3 | potatoes, cubed
        - 1 cup | black-eyed beans
        BODY:
        Soak the bamboo shoots and beans.
        Simmer everything together until the potatoes are soft.
        NOTES: Best served with rice.
        TAGS: nepali, curry, bamboo
        TEXT;

        $parsed = AiRecipeParser::parse($text, false);

        $this->assertSame('Quick Nepali Aloo Tama', $parsed['title']);
        $this->assertSame('A tangy bamboo shoot and potato curry.', $parsed['description']);
        $this->assertSame('Nepali', $parsed['cuisine_type']);
        $this->assertSame('lunch', $parsed['meal_type']);
        $this->assertSame('medium', $parsed['difficulty']);
        $this->assertSame('15 mins', $parsed['prep_time']);
        $this->assertSame('30 mins', $parsed['cook_time']);
        $this->assertSame('4', $parsed['servings']);
        $this->assertCount(3, $parsed['ingredients']);
        $this->assertSame(['amount' => '2 cups', 'item' => 'bamboo shoots'], $parsed['ingredients'][0]);
        $this->assertSame(['amount' => '3', 'item' => 'potatoes, cubed'], $parsed['ingredients'][1]);
        $this->assertStringContainsString('Soak the bamboo shoots', $parsed['body']);
        $this->assertStringContainsString('Simmer everything', $parsed['body']);
        $this->assertSame('Best served with rice.', $parsed['notes']);
        $this->assertSame(['nepali', 'curry', 'bamboo'], $parsed['tags']);
    }

    public function test_parses_a_nepali_recipe_response(): void
    {
        $text = <<<'TEXT'
        SHIRSHAK: चिकन मोमो
        BIBARAN: बाफमा पकाइएको नेपाली परिकार।
        KHANA_PRAKAR: नेपाली
        KHANE_BELA: dinner
        KATHINAI: hard
        TAYARI_SAMAY: 30 मिनेट
        PAKAUNE_SAMAY: 20 मिनेट
        MATRA: 4 जनाको लागि
        SAMAGRI:
        - 500 ग्राम | किमा चिकन
        - 2 कप | मैदा
        BIDHI:
        मैदा मुछेर पिठो तयार गर्नुहोस्।
        मोमो बनाएर बाफमा पकाउनुहोस्।
        TIPPANI: अचारसँग खानुहोस्।
        TAGS: मोमो, नेपाली
        TEXT;

        $parsed = AiRecipeParser::parse($text, true);

        $this->assertSame('चिकन मोमो', $parsed['title']);
        $this->assertStringContainsString('बाफमा पकाइएको', $parsed['description']);
        $this->assertSame('dinner', $parsed['meal_type']);
        $this->assertSame('hard', $parsed['difficulty']);
        $this->assertCount(2, $parsed['ingredients']);
        $this->assertSame(['amount' => '500 ग्राम', 'item' => 'किमा चिकन'], $parsed['ingredients'][0]);
        $this->assertStringContainsString('मैदा मुछेर', $parsed['body']);
        $this->assertSame(['मोमो', 'नेपाली'], $parsed['tags']);
    }

    public function test_ingredient_line_with_no_separator_is_kept_as_item_with_no_amount(): void
    {
        $text = "TITLE: T\nDESCRIPTION: D\nCUISINE: C\nMEAL: snack\nDIFFICULTY: easy\nPREP_TIME: 5\nCOOK_TIME: 5\nSERVINGS: 2\nINGREDIENTS:\n- salt to taste\nBODY:\nb\nTAGS: t";

        $parsed = AiRecipeParser::parse($text, false);

        $this->assertCount(1, $parsed['ingredients']);
        $this->assertSame(['amount' => '', 'item' => 'salt to taste'], $parsed['ingredients'][0]);
    }

    public function test_unrecognized_meal_type_falls_back_to_null_and_difficulty_to_easy(): void
    {
        $text = "TITLE: T\nDESCRIPTION: D\nCUISINE: C\nMEAL: brunch\nDIFFICULTY: nonsense\nPREP_TIME: 5\nCOOK_TIME: 5\nSERVINGS: 2\nINGREDIENTS:\n- 1 | egg\nBODY:\nb\nTAGS: t";

        $parsed = AiRecipeParser::parse($text, false);

        $this->assertNull($parsed['meal_type']);
        $this->assertSame('easy', $parsed['difficulty']);
    }

    public function test_strips_html_and_markdown_from_fields(): void
    {
        $text = "TITLE: **Bold** <b>Title</b>\nDESCRIPTION: D\nCUISINE: C\nMEAL: snack\nDIFFICULTY: easy\nPREP_TIME: 5\nCOOK_TIME: 5\nSERVINGS: 2\nINGREDIENTS:\n- 1 | egg\nBODY:\nStep one <br> done.\nTAGS: t";

        $parsed = AiRecipeParser::parse($text, false);

        $this->assertSame('Bold Title', $parsed['title']);
        $this->assertStringNotContainsString('<br>', $parsed['body']);
    }
}
