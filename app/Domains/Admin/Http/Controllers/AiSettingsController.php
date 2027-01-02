<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Domains\Blog\Commands\GenerateAiPost;
use App\Services\SiteSettingsService;
use App\Services\SpamGuard\AiProviderClient;
use App\Services\SpamGuard\SpamGuardService;
use Illuminate\Http\Request;

/**
 * Admin > Settings > AI: the one place for every AI API key, shared by all features.
 * The Gemini key runs AI posts, recipes, questions, thumbnails, comment replies and
 * the visa and government tools; any provider's key can run AI Spam Guard.
 * Which features run, and how often, stays on each feature's own page.
 */
class AiSettingsController extends BaseAdminController
{
    public function __construct(private SiteSettingsService $settings, private SpamGuardService $spamGuard) {}

    public function index()
    {
        $this->requireAdmin();

        $providers = [];
        foreach (AiProviderClient::PROVIDERS as $key => $label) {
            $config = $this->spamGuard->providerConfig($key);
            unset($config['api_key']);
            $providers[$key] = $config + ['label' => $label];
        }

        return view('admin.ai-settings', [
            'providers'      => $providers,
            'activeProvider' => $this->spamGuard->settings()['active_provider'] ?? null,
            'geminiModel'    => GenerateAiPost::resolveModel($this->settings->get()['gemini_model'] ?? null),
            'geminiModels'   => GenerateAiPost::MODELS,
        ]);
    }

    public function update(Request $request, string $provider)
    {
        $this->requireAdmin();
        abort_unless(array_key_exists($provider, AiProviderClient::PROVIDERS), 404);

        $data = $request->validate([
            'api_key'      => 'nullable|string|max:300',
            'model'        => 'nullable|string|max:120',
            'gemini_model' => 'nullable|string|max:120',
            'remove_key'   => 'nullable|boolean',
        ]);

        $this->spamGuard->saveProviderKey($provider, $data['api_key'] ?? null, $data['model'] ?? null, $request->boolean('remove_key'));

        if ($provider === 'gemini' && $request->has('gemini_model')) {
            $s = $this->settings->get();
            $s['gemini_model'] = GenerateAiPost::resolveModel($data['gemini_model'] ?? null);
            $this->settings->save($s);
        }

        return back()->with('success', AiProviderClient::PROVIDERS[$provider] . ' settings saved.');
    }
}
