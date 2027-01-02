<?php

namespace App\Domains\Blog\Http\Controllers;

use App\Domains\Blog\Commands\GenerateAiPost;
use App\Http\Controllers\Controller;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

/**
 * An AI picture to sit behind a thumbnail's words. Google bills each one, so
 * only admins and editors may ask, within a site-wide daily limit.
 */
class ThumbnailAiController extends Controller
{
    public const DEFAULT_DAILY_LIMIT = 10;

    public function store(Request $request, SiteSettingsService $settings)
    {
        abort_unless(in_array($request->user()->role, ['admin', 'editor'], true), 403);
        $data = $request->validate(['title' => 'required|string|max:200', 'label' => 'nullable|string|max:60']);

        $s = $settings->get();
        $key = (\App\Services\AiKeys::get('gemini') ?? '');
        $limit = (int) ($s['ai_thumbnail_daily_limit'] ?? self::DEFAULT_DAILY_LIMIT);
        if (!$key || $limit < 1) {
            return response()->json(['message' => 'AI backgrounds are switched off. Set the Gemini key and daily limit in Admin → AI content.'], 422);
        }

        // Counted before calling, so two quick clicks cannot pass the limit together.
        $counter = 'ai-thumbnails:' . now()->toDateString();
        Cache::add($counter, 0, now()->addDays(2));
        $used = Cache::increment($counter);
        if ($used > $limit) {
            return response()->json(['message' => "Today's limit of $limit AI backgrounds is used up."], 429);
        }

        $prompt = 'A wide 16:9 background picture for a news thumbnail about "' . $data['title'] . '"'
            . (empty($data['label']) ? '' : ' (topic: ' . $data['label'] . ')')
            . ', for Nepali readers living in South Korea. Warm natural light, uncluttered, calm space in the lower left. '
            . 'No text, no letters, no numbers, no logos, no flags, no recognisable real people.';

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $key])->timeout(90)->post(
                'https://generativelanguage.googleapis.com/v1beta/models/' . GenerateAiPost::IMAGE_MODEL . ':generateContent',
                ['contents' => [['parts' => [['text' => $prompt]]]]],
            )->throw();

            $part = collect($response->json('candidates.0.content.parts'))->first(fn ($p) => !empty($p['inlineData']['data']));
            $bytes = $part ? base64_decode($part['inlineData']['data'], true) : false;
            if (!$bytes) {
                throw new \RuntimeException('Gemini sent no picture.');
            }
            $jpeg = (new ImageManager(new Driver()))->decode($bytes)->cover(1200, 630)->encodeUsingFormat(Format::JPEG, quality: 82);
        } catch (\Throwable $e) {
            report($e);
            Cache::decrement($counter);

            return response()->json(['message' => 'Gemini could not make a picture just now. Check the key and billing, then try again.'], 502);
        }

        return response()->json(['image' => 'data:image/jpeg;base64,' . base64_encode((string) $jpeg), 'left' => $limit - $used]);
    }
}
