<?php

namespace Tests\Unit\Blog;

use App\Domains\Blog\Services\NepaliPostConverter;
use App\Models\Blog\Post;
use Tests\TestCase;

class NepaliPostConverterTest extends TestCase
{
    public function test_english_posts_are_found_and_nepali_ones_are_not(): void
    {
        $english = new Post(['title' => '7 Ways Migrant Workers in Korea Stretch Every Won', 'excerpt' => 'Simple ways to save money.',
            'body' => [['type' => 'paragraph', 'content' => 'Use K-Pass for buses and trains, and cook at home.']]]);
        $nepali = new Post(['title' => 'कोरियामा पैसा बचाउने ७ तरिका', 'excerpt' => 'K-Pass र घरमै खाना पकाएर बचत गर्नुहोस्।',
            'body' => [['type' => 'paragraph', 'content' => 'बस र मेट्रोमा K-Pass प्रयोग गर्नुहोस्, र 이마트 को छुट दिन हेर्नुहोस्।']]]);

        $this->assertTrue(NepaliPostConverter::isEnglish($english));
        $this->assertFalse(NepaliPostConverter::isEnglish($nepali));
    }
}
