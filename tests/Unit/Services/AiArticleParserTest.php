<?php

namespace Tests\Unit\Services;

use App\Services\AiArticleParser;
use Tests\TestCase;

class AiArticleParserTest extends TestCase
{
    public function test_parses_an_english_response_with_faq(): void
    {
        $text = <<<'TEXT'
        TITLE: How to renew your E-9 visa
        EXCERPT: A short guide to the renewal steps.
        BODY:
        First paragraph about the process.
        Second paragraph with more detail.
        FAQ:
        Q: Who is eligible to renew?
        A: Workers on an active E-9 contract.
        Q: How long does it take?
        A: Usually two to three weeks.
        TAGS: visa, E-9, Korea
        TEXT;

        $parsed = AiArticleParser::parse($text, false);

        $this->assertSame('How to renew your E-9 visa', $parsed['title']);
        $this->assertSame('A short guide to the renewal steps.', $parsed['excerpt']);
        $this->assertStringContainsString('First paragraph', $parsed['body']);
        $this->assertStringContainsString('Second paragraph', $parsed['body']);
        $this->assertSame(['visa', 'E-9', 'Korea'], $parsed['tags']);
        $this->assertCount(2, $parsed['faq']);
        $this->assertSame('Who is eligible to renew?', $parsed['faq'][0]['q']);
        $this->assertSame('Workers on an active E-9 contract.', $parsed['faq'][0]['a']);
        $this->assertSame('How long does it take?', $parsed['faq'][1]['q']);
    }

    public function test_parses_a_nepali_response_with_faq(): void
    {
        $text = <<<'TEXT'
        SHIRSHAK: EPS कामदारको अधिकार
        SARAMSH: यो लेखले EPS कामदारको अधिकारको बारेमा बताउँछ।
        LEKH:
        पहिलो अनुच्छेद।
        दोस्रो अनुच्छेद।
        PRASHNA_UTTAR:
        Q: EPS के हो?
        A: यो रोजगार अनुमति प्रणाली हो।
        TAGS: EPS, कोरिया
        TEXT;

        $parsed = AiArticleParser::parse($text, true);

        $this->assertSame('EPS कामदारको अधिकार', $parsed['title']);
        $this->assertStringContainsString('यो लेखले', $parsed['excerpt']);
        $this->assertStringContainsString('पहिलो अनुच्छेद', $parsed['body']);
        $this->assertCount(1, $parsed['faq']);
        $this->assertSame('EPS के हो?', $parsed['faq'][0]['q']);
        $this->assertSame(['EPS', 'कोरिया'], $parsed['tags']);
    }

    public function test_body_paragraphs_have_html_and_markdown_stripped_without_losing_line_breaks(): void
    {
        $text = "TITLE: T\nEXCERPT: E\nBODY:\nFirst line <br> with a tag.\n**Bold** second line.\nTAGS: t";

        $parsed = AiArticleParser::parse($text, false);

        $this->assertStringNotContainsString('<br>', $parsed['body']);
        $this->assertStringNotContainsString('**', $parsed['body']);
        $lines = explode("\n", $parsed['body']);
        $this->assertCount(2, $lines);
        $this->assertSame('First line  with a tag.', $lines[0]);
        $this->assertSame('Bold second line.', $lines[1]);
    }

    public function test_response_with_no_faq_block_parses_cleanly(): void
    {
        $text = "TITLE: No FAQ here\nEXCERPT: Just a plain article.\nBODY:\nOnly one paragraph.\nTAGS: test";

        $parsed = AiArticleParser::parse($text, false);

        $this->assertSame('No FAQ here', $parsed['title']);
        $this->assertSame([], $parsed['faq']);
        $this->assertStringContainsString('Only one paragraph', $parsed['body']);
    }

    public function test_strips_markdown_and_literal_html_from_title_and_excerpt(): void
    {
        $text = "TITLE: **Bold Title** <b>tag</b>\nEXCERPT: An <br> excerpt with ## markdown\nBODY:\ntext\nTAGS: a";

        $parsed = AiArticleParser::parse($text, false);

        $this->assertSame('Bold Title tag', $parsed['title']);
        $this->assertSame('An  excerpt with  markdown', $parsed['excerpt']);
    }

    public function test_clean_strips_html_tags_and_markdown_markers(): void
    {
        $this->assertSame('Hello world', AiArticleParser::clean('Hello <br>world'));
        $this->assertSame('Bold text', AiArticleParser::clean('**Bold** text'));
        $this->assertSame('Heading', AiArticleParser::clean('## Heading'));
        $this->assertSame('', AiArticleParser::clean('   '));
    }

    public function test_malformed_faq_pairs_are_dropped(): void
    {
        // A question with no answer before the next Q: should not produce a pair.
        $text = "TITLE: T\nEXCERPT: E\nBODY:\nb\nFAQ:\nQ: Orphan question with no answer\nQ: Second question\nA: Second answer\nTAGS: t";

        $parsed = AiArticleParser::parse($text, false);

        $this->assertCount(1, $parsed['faq']);
        $this->assertSame('Second question', $parsed['faq'][0]['q']);
    }

    public function test_clean_removes_html_code_and_entities_without_joining_words(): void
    {
        $this->assertSame('नमस्ते साथी बोल्ड x', AiArticleParser::clean('नमस्ते&lt;br&gt;साथी&nbsp;**बोल्ड** <div>x</div>'));
        $this->assertSame('शीर्षक', AiArticleParser::clean('## शीर्षक'));
        $this->assertSame('외국인등록증 (विदेशी दर्ता कार्ड)', AiArticleParser::clean('외국인등록증 (विदेशी दर्ता कार्ड)'));
    }

    public function test_parses_a_poll_block_when_present(): void
    {
        $text = "TITLE: T\nEXCERPT: E\nBODY:\nb\nFAQ:\nQ: Q\nA: A\nPOLL_QUESTION: Have you used this service?\nPOLL_OPTIONS:\n- Yes\n- No\n- Not sure\nTAGS: t";

        $parsed = AiArticleParser::parse($text, false);

        $this->assertNotNull($parsed['poll']);
        $this->assertSame('Have you used this service?', $parsed['poll']['question']);
        $this->assertSame(['Yes', 'No', 'Not sure'], $parsed['poll']['options']);
    }

    public function test_poll_is_null_when_no_poll_block_is_present(): void
    {
        $text = "TITLE: T\nEXCERPT: E\nBODY:\nb\nTAGS: t";

        $parsed = AiArticleParser::parse($text, false);

        $this->assertNull($parsed['poll']);
    }

    public function test_poll_is_null_when_fewer_than_two_options_are_given(): void
    {
        $text = "TITLE: T\nEXCERPT: E\nBODY:\nb\nPOLL_QUESTION: Only one option?\nPOLL_OPTIONS:\n- Yes\nTAGS: t";

        $parsed = AiArticleParser::parse($text, false);

        $this->assertNull($parsed['poll']);
    }
}
