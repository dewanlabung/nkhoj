<?php

namespace App\Domains\Visa\Services;

use App\Domains\GovInfo\Models\CollectedArticle;
use App\Domains\Notification\Models\Notification;
use App\Domains\Visa\Models\VisaProposal;
use App\Domains\Visa\Models\VisaType;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use RuntimeException;

/**
 * Looks through newly collected government notices for visa changes and asks the AI
 * what they would change. Everything it writes waits for an admin; nothing is published.
 */
class VisaNoticeWatch
{
    private const READINGS_PER_RUN = 3;

    public function __construct(private VisaUpdateWriter $writer, private SiteSettingsService $settings) {}

    /** @return string[] the visa codes a notice is about */
    public static function codes(string $text, array $known): array
    {
        $found = [];
        foreach (VisaProgress::targets()['watch_words'] as $line) {
            [$word, $codes] = array_pad(array_map('trim', explode('=', $line, 2)), 2, '');
            if ($word !== '' && mb_stripos($text, $word) !== false) {
                array_push($found, ...array_map('trim', explode(',', $codes)));
            }
        }
        foreach ($known as $code) {
            // "E-7" must not match inside "E-7-4".
            if (preg_match('/(?<![A-Za-z0-9-])' . preg_quote($code, '/') . '(?![A-Za-z0-9]|-[A-Za-z0-9])/u', $text)) {
                $found[] = $code;
            }
        }

        return array_values(array_intersect(array_unique($found), $known));
    }

    /** @return array{read: int, suggested: int} */
    public function run(): array
    {
        $known = VisaType::orderBy('sort')->pluck('code')->all();
        $hasKey = !empty($this->settings->get()['gemini_api_key']);
        $read = $suggested = 0;

        $articles = CollectedArticle::with('source')->whereNull('visa_checked_at')->where('status', '!=', 'duplicate')
            ->where('created_at', '>=', now()->subDays(45))
            ->whereHas('source', fn ($q) => $q->where('enabled', true)->whereNull('deleted_at'))
            ->orderByDesc('published_at')->orderByDesc('id')->limit(200)->get();

        foreach ($articles as $article) {
            $codes = array_slice(self::codes($article->title . "\n" . $article->body, $known), 0, 2);
            if (!$codes) {
                $article->forceFill(['visa_checked_at' => now()])->save();
                continue;
            }
            if (!$hasKey || $read >= self::READINGS_PER_RUN) {
                continue; // stays unread until there is a key, or for tomorrow
            }
            foreach ($codes as $code) {
                $read++;
                try {
                    $items = $this->writer->propose(VisaType::where('code', $code)->firstOrFail(), $article->title . "\n\n" . $article->body);
                } catch (NothingFound) {
                    continue;
                } catch (RuntimeException $e) {
                    report($e);
                    break 2; // the key, the limit or Gemini; try again tomorrow
                }
                VisaProposal::create([
                    'visa_code' => $code, 'source_label' => mb_substr($article->title, 0, 200), 'source_url' => mb_substr((string) $article->url, 0, 500) ?: null, 'items' => $items,
                ]);
                $suggested++;
            }
            $article->forceFill(['visa_checked_at' => now()])->save();
        }

        if ($suggested) {
            foreach (User::where('role', 'admin')->pluck('id') as $id) {
                Notification::create(['user_id' => $id, 'type' => 'visa', 'data' => ['message' => "भिसा अपडेटका {$suggested} सुझाव जाँच्न बाँकी छन्", 'url' => '/admin/visa/updates']]);
            }
        }

        return ['read' => $read, 'suggested' => $suggested];
    }

    /** Changes an admin has approved, newest first, for members to read with the original. */
    public static function approved(?string $code = null): \Illuminate\Support\Collection
    {
        return VisaProposal::where('status', 'applied')->when($code, fn ($q) => $q->where('visa_code', $code))
            ->latest('decided_at')->limit(5)->get(['visa_code', 'source_label', 'source_url', 'decided_at']);
    }
}
