<?php

namespace Tests\Unit\Services;

use App\Services\AiQuestionParser;
use Tests\TestCase;

class AiQuestionParserTest extends TestCase
{
    public function test_parses_an_english_question_response(): void
    {
        $text = <<<'TEXT'
        TITLE: Can I switch employers on an E-9 visa after 6 months?
        CONTENT: I have been working at the same factory for 6 months but the conditions
        are difficult. I heard there are limited cases where switching employers is allowed.

        What are the actual steps to request a transfer, and who do I need to contact first?
        TAGS: e9-visa, employer-change, eps
        TEXT;

        $parsed = AiQuestionParser::parse($text, false);

        $this->assertSame('Can I switch employers on an E-9 visa after 6 months?', $parsed['title']);
        $this->assertStringContainsString('working at the same factory', $parsed['content']);
        $this->assertSame(['e9-visa', 'employer-change', 'eps'], $parsed['tags']);
    }

    public function test_parses_a_nepali_question_response(): void
    {
        $text = <<<'TEXT'
        SHIRSHAK: E-9 भिसामा ६ महिनापछि कम्पनी परिवर्तन गर्न मिल्छ?
        BIBARAN: मैले ६ महिनादेखि एउटै कारखानामा काम गरिरहेको छु तर अवस्था गाह्रो छ।
        कसरी कम्पनी परिवर्तनको लागि आवेदन दिने?
        TAGS: e9-भिसा, कम्पनी-परिवर्तन
        TEXT;

        $parsed = AiQuestionParser::parse($text, true);

        $this->assertStringContainsString('E-9 भिसामा', $parsed['title']);
        $this->assertStringContainsString('एउटै कारखानामा', $parsed['content']);
        $this->assertSame(['e9-भिसा', 'कम्पनी-परिवर्तन'], $parsed['tags']);
    }

    public function test_strips_html_and_markdown_from_fields(): void
    {
        $text = "TITLE: **Bold** <b>Title</b>\nCONTENT: Step one <br> done.\nTAGS: t";

        $parsed = AiQuestionParser::parse($text, false);

        $this->assertSame('Bold Title', $parsed['title']);
        $this->assertStringNotContainsString('<br>', $parsed['content']);
    }

    public function test_missing_content_block_returns_empty_string(): void
    {
        $text = "TITLE: Only a title\nTAGS: t";

        $parsed = AiQuestionParser::parse($text, false);

        $this->assertSame('Only a title', $parsed['title']);
        $this->assertSame('', $parsed['content']);
    }
}
