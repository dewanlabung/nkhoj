<?php

namespace App\Domains\Admin\Http\Controllers;

use App\Models\Core\Widget;
use App\Services\Deploy\RuntimeFiles;
use App\Services\DotEnvEditor;
use Illuminate\Support\Facades\DB;
use App\Services\Mail\MailConfig;
use App\Services\OutgoingMailCredentialsValidator;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class SettingsController extends BaseAdminController
{
    public function __construct(private SiteSettingsService $settings) {}

    // ── General Settings ───────────────────────────────────────

    public function settings()
    {
        $this->requireAdmin();
        // These used to be tabs here; each now has a single page of its own.
        $moved = [
            'appearance' => '/admin/appearance', 'auth' => '/admin/auth-settings', 'email' => '/admin/email-settings',
            'content' => '/admin/content-settings', 'seo' => '/admin/seo', 'security' => '/admin/security',
            'infra' => '/admin/cache',
        ];
        $tab = request()->query('tab');
        if (is_string($tab) && isset($moved[$tab])) {
            return redirect($moved[$tab]);
        }

        return view('admin.settings', ['s' => $this->settings->get()]);
    }

    public function updateSettings(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        foreach ($request->only(['site_name', 'tagline_en', 'tagline_ne', 'site_description', 'contact_email', 'ga_id', 'adsense_id', 'site_url']) as $k => $v) {
            $s[$k] = $v;
        }
        foreach (['social_facebook', 'social_twitter', 'social_instagram', 'social_youtube', 'social_tiktok'] as $k) {
            $s[$k] = $request->input($k, '');
        }
        $s['allow_guest_comments']  = $request->boolean('allow_guest_comments');
        $s['require_post_approval'] = $request->boolean('require_post_approval');
        $s['show_breaking_news']    = $request->boolean('show_breaking_news');
        $this->settings->save($s);
        return back()->with('success', 'Settings saved.');
    }

    private function patchSettings(array $patch): void
    {
        $this->settings->save(array_merge($this->settings->get(), $patch));
    }

    public function updateSettingsUrl(Request $request)
    {
        $this->requireAdmin();
        $this->patchSettings(['site_url' => $request->input('site_url', '')]);
        return back()->with('success', 'Site URL saved.');
    }

    public function updateSettingsName(Request $request)
    {
        $this->requireAdmin();
        $name = $request->input('site_name', 'nkhoj');
        $s    = $this->settings->get();
        $s['site_name'] = $name;
        foreach (array_keys($s['localized'] ?? []) as $lang) {
            $s['localized'][$lang]['app_name'] = $name;
        }
        $this->settings->save($s);
        return back()->with('success', 'Site name saved.');
    }

    public function updateSettingsTagline(Request $request)
    {
        $this->requireAdmin();
        $this->patchSettings($request->only(['tagline_en', 'tagline_ne', 'site_description']));
        return back()->with('success', 'Tagline saved.');
    }

    public function updateSettingsContact(Request $request)
    {
        $this->requireAdmin();
        $this->patchSettings(['contact_email' => $request->input('contact_email', '')]);
        return back()->with('success', 'Contact email saved.');
    }

    public function updateSettingsSocial(Request $request)
    {
        $this->requireAdmin();
        $this->patchSettings($request->only(['social_facebook', 'social_twitter', 'social_instagram', 'social_youtube', 'social_tiktok', 'social_linkedin', 'social_newsletter', 'reader_count', 'reader_label']));
        return back()->with('success', 'Social links saved.');
    }

    public function updateSettingsAnalytics(Request $request)
    {
        $this->requireAdmin();
        $this->patchSettings($request->only(['ga_id', 'adsense_id']));
        return back()->with('success', 'Analytics settings saved.');
    }

    public function appearance()
    {
        $this->requireAdmin();
        return view('admin.appearance', ['s' => $this->settings->get()]);
    }

    public function updateAppearance(Request $request)
    {
        $this->requireAdmin();
        $validRadii  = ['0', '0.25rem', '0.375rem', '0.5rem', '0.75rem', '1rem', '1.5rem', '9999px'];
        $validScales = ['0.9', '0.95', '1', '1.05', '1.1', '1.15'];
        $request->validate([
            'brand_color'   => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'border_radius' => ['nullable', 'in:' . implode(',', $validRadii)],
            'font_scale'    => ['nullable', 'in:' . implode(',', $validScales)],
            'custom_css'    => 'nullable|string|max:65535',
        ]);
        $s = $this->settings->get();
        $s['appearance']['brand_color']   = $request->input('brand_color', '#6366f1');
        $s['appearance']['border_radius'] = $request->input('border_radius', '0.75rem');
        $s['appearance']['font_scale']    = $request->input('font_scale', '1');
        $s['appearance']['custom_css']    = $request->input('custom_css', '');
        $this->settings->save($s);
        return back()->with('success', 'Appearance saved.');
    }

    public function authSettings()
    {
        $this->requireAdmin();
        return view('admin.auth-settings', ['s' => $this->settings->get()]);
    }

    public function updateAuthSettings(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $before = $s['auth'] ?? [];
        $s['auth']['disable_registration']        = $request->boolean('disable_registration');
        $s['auth']['require_email_confirmation']  = $request->boolean('require_email_confirmation');
        $s['auth']['email_verification_method']   = $request->input('email_verification_method', 'both');
        $s['auth']['social_login_require_account'] = $request->boolean('social_login_require_account');
        $s['auth']['single_device_login']        = $request->boolean('single_device_login');
        $s['auth']['domain_blacklist']            = $request->input('domain_blacklist', '');
        $s['auth']['google_login_enabled']        = $request->boolean('google_login_enabled');
        $s['auth']['google_client_id']            = $request->input('google_client_id', '');
        $s['auth']['google_client_secret']        = $request->input('google_client_secret', '');
        $s['auth']['facebook_login_enabled']      = $request->boolean('facebook_login_enabled');
        $s['auth']['facebook_client_id']          = $request->input('facebook_client_id', '');
        $s['auth']['facebook_client_secret']      = $request->input('facebook_client_secret', '');
        $this->settings->save($s);

        // Persist OAuth credentials to .env for config:cache compatibility
        $auth = $s['auth'];
        $env = [];
        foreach (['google_client_id', 'google_client_secret', 'facebook_client_id', 'facebook_client_secret'] as $key) {
            // Empty and never saved here means the key lives only in .env: leave it alone.
            if (filled($auth[$key]) || filled($before[$key] ?? null)) {
                $env[strtoupper($key)] = $auth[$key] ?: null;
            }
        }
        (new DotEnvEditor())->write($env);
        try { Artisan::call('config:clear'); } catch (\Throwable) {}

        return back()->with('success', 'Authentication settings saved.');
    }

    public function updateSettingsBehaviour(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['allow_guest_comments']  = $request->boolean('allow_guest_comments');
        $s['require_post_approval'] = $request->boolean('require_post_approval');
        $s['show_breaking_news']    = $request->boolean('show_breaking_news');
        $this->settings->save($s);
        return back()->with('success', 'Saved.');
    }

    // ── Notifications Settings ─────────────────────────────────

    public function notificationsSettings()
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        return view('admin.notifications-settings', [
            'types'    => \App\Domains\Notification\Models\NotificationPreference::types(),
            'channels' => $s['notifications'] ?? [],
        ]);
    }

    public function updateNotificationsChannels(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['notifications']['email_enabled'] = $request->boolean('email_enabled');
        $s['notifications']['push_enabled']  = $request->boolean('push_enabled');
        $this->settings->save($s);
        return back()->with('success', 'Saved.');
    }

    public function updateNotificationsDefaults(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        foreach (array_keys(\App\Domains\Notification\Models\NotificationPreference::types()) as $type) {
            $s['notifications']['defaults'][$type] = [
                'in_app' => $request->boolean("in_app_{$type}"),
                'email'  => $request->boolean("email_{$type}"),
                'push'   => $request->boolean("push_{$type}"),
            ];
        }
        $this->settings->save($s);
        return back()->with('success', 'Saved.');
    }

    // ── Accounts Settings ──────────────────────────────────────

    public function accountsSettings()
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        return view('admin.accounts-settings', ['accounts' => $s['accounts'] ?? []]);
    }

    public function updateAccountsSettings(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['accounts']['show_website']             = $request->boolean('show_website');
        $s['accounts']['show_bio']                  = $request->boolean('show_bio');
        $s['accounts']['show_relationship_status']  = $request->boolean('show_relationship_status');
        $s['accounts']['show_work_info']            = $request->boolean('show_work_info');
        $s['accounts']['show_education_info']       = $request->boolean('show_education_info');
        $s['accounts']['allow_lock_profile']        = $request->boolean('allow_lock_profile');
        $s['accounts']['social_platforms']          = array_values(array_intersect(
            $request->input('social_platforms', []),
            ['twitter', 'instagram', 'facebook', 'youtube', 'tiktok']
        ));
        $this->settings->save($s);
        return back()->with('success', 'Saved.');
    }

    // ── Chat Settings ───────────────────────────────────────────

    public function chatSettings()
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        return view('admin.chat-settings', ['chat' => $s['chat'] ?? []]);
    }

    public function updateChatSettings(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['chat']['enabled']                     = $request->boolean('enabled');
        $s['chat']['seen_status_enabled']          = $request->boolean('seen_status_enabled');
        $s['chat']['typing_status_enabled']        = $request->boolean('typing_status_enabled');
        $s['chat']['delete_for_everyone_enabled']  = $request->boolean('delete_for_everyone_enabled');
        $this->settings->save($s);
        return back()->with('success', 'Saved.');
    }

    private function uploadBrandAsset(Request $request, string $field, string $settingKey): \Illuminate\Http\RedirectResponse
    {
        $this->requireAdmin();
        if (!$request->hasFile($field)) return back();
        // Saved under public/, so only real pictures. SVG is left out: it can carry script.
        $request->validate([$field => 'file|mimes:png,jpg,jpeg,gif,webp,ico|max:2048']);
        $file = $request->file($field);
        $ext  = $file->extension();
        $name = $field . '_' . time() . '.' . $ext;
        $file->move(public_path('brand'), $name);
        $this->patchSettings([$settingKey => '/brand/' . $name]);
        return back()->with('success', 'Image updated.');
    }

    public function uploadFavicon(Request $request)         { return $this->uploadBrandAsset($request, 'favicon', 'favicon_url'); }
    public function uploadLogoDark(Request $request)        { return $this->uploadBrandAsset($request, 'logo_dark', 'logo_dark_url'); }
    public function uploadLogoLight(Request $request)       { return $this->uploadBrandAsset($request, 'logo_light', 'logo_light_url'); }
    public function uploadLogoCompactDark(Request $request) { return $this->uploadBrandAsset($request, 'logo_compact_dark', 'logo_compact_dark_url'); }
    public function uploadLogoCompactLight(Request $request){ return $this->uploadBrandAsset($request, 'logo_compact_light', 'logo_compact_light_url'); }

    public function removeBrandAsset(string $asset)
    {
        $this->requireAdmin();
        $keyMap = [
            'favicon'            => 'favicon_url',
            'logo-dark'          => 'logo_dark_url',
            'logo-light'         => 'logo_light_url',
            'logo-compact-dark'  => 'logo_compact_dark_url',
            'logo-compact-light' => 'logo_compact_light_url',
        ];
        if (!isset($keyMap[$asset])) return redirect('/admin/settings');
        $s   = $this->settings->get();
        $key = $keyMap[$asset];
        if (!empty($s[$key])) {
            $path = public_path(ltrim($s[$key], '/'));
            if (file_exists($path)) @unlink($path);
        }
        $s[$key] = null;
        $this->settings->save($s);
        return redirect('/admin/settings')->with('success', 'Image removed.');
    }

    // ── Content Settings ───────────────────────────────────────

    public function contentSettings()
    {
        $this->requireAdmin();
        return view('admin.content-settings', ['settings' => $this->settings->get()]);
    }

    public function updateContentSettings(Request $request)
    {
        $this->requireAdmin();
        $s   = $this->settings->get();
        $tab = $request->input('tab', 'general');

        if ($tab === 'general') {
            foreach (['show_featured_section', 'comment_system', 'comment_approval', 'emoji_reactions', 'show_latest_posts'] as $k) {
                $s[$k] = $request->boolean($k);
            }
            $s['posts_per_page'] = (int) $request->input('posts_per_page', 16);
        } elseif ($tab === 'posts') {
            $s['post_url_structure'] = $request->input('post_url_structure', 'slug');
            foreach (['bulk_upload_authors', 'delete_images_with_post', 'audio_download', 'show_post_author', 'show_post_date', 'show_post_view_count', 'require_approval_new', 'require_approval_edited', 'restrict_rss'] as $k) {
                $s[$k] = $request->boolean($k);
            }
            $s['popular_posts_limit'] = (int) $request->input('popular_posts_limit', 5);
            $s['related_posts_limit'] = (int) $request->input('related_posts_limit', 6);
        } elseif ($tab === 'post_formats') {
            $s['formats_enabled'] = [];
            foreach (['article', 'gallery', 'sorted_list', 'table_of_contents', 'video', 'audio', 'trivia_quiz', 'personality_quiz', 'poll', 'recipe', 'event'] as $f) {
                $s['formats_enabled'][$f] = (bool) $request->input("formats_enabled.$f", false);
            }
        } elseif ($tab === 'file_upload') {
            $s['image_format']        = $request->input('image_format', 'webp');
            $s['allowed_extensions']  = implode(',', $request->input('extensions', []));
            foreach (['max_image_size', 'max_video_size', 'max_audio_size', 'max_file_size'] as $k) {
                $s[$k] = (int) $request->input($k, 20);
            }
        } elseif ($tab === 'featured') {
            $s['featured_source']   = $request->input('featured_source', 'manual');
            $s['featured_sort']     = $request->input('featured_sort', 'order');
            $s['featured_duration'] = (int) $request->input('featured_duration', 10);
            $s['featured_limit']    = (int) $request->input('featured_limit', 15);
        }

        $this->settings->save($s);
        return back()->with('success', 'Settings saved.');
    }

    public function updateAiSettings(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['ai_enabled']       = $request->boolean('ai_enabled');
        $s['ai_provider']      = $request->input('ai_provider', 'gemini');
        $s['ai_api_key']       = $request->input('ai_api_key', '');
        $s['ai_model']         = $request->input('ai_model_gemini', 'gemini-2.5-flash-lite-legacy');
        $s['ai_model_chatgpt'] = $request->input('ai_model_chatgpt', 'gpt-4o-mini');
        $this->settings->save($s);
        return back()->with('success', 'AI settings saved.');
    }

    public function updateAutoDelete(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['auto_delete_enabled'] = $request->boolean('auto_delete_enabled');
        $s['auto_delete_days']    = (int) $request->input('auto_delete_days', 30);
        $s['auto_delete_scope']   = $request->input('auto_delete_scope', 'all');
        $this->settings->save($s);
        return back()->with('success', 'Auto-delete settings saved.');
    }

    // ── Widgets ────────────────────────────────────────────────

    public function widgets()
    {
        $this->requireAdmin();
        $widgets = Widget::orderBy('where_to_display')->orderBy('display_order')->get();
        return view('admin.widgets', [
            'widgets'     => $widgets,
            'types'       => Widget::types(),
            'positions'   => Widget::positions(),
            'presets'     => Widget::colorPresets(),
            'spPresets'   => Widget::socialPlatformPresets(),
            'topics'      => \App\Domains\Blog\Models\Category::orderBy('name_en')->get(['id', 'name_en', 'slug', 'icon', 'color']),
        ]);
    }

    private function widgetConfigRules(): array
    {
        return [
            'config'                          => 'nullable|array',
            'config.html'                      => 'nullable|string',
            'config.show_search'                => 'nullable|boolean',
            'config.search_placeholder'         => 'nullable|string|max:150',
            'config.tile_source'                => 'nullable|string|in:manual,topics',
            'config.sort_mode'                  => 'nullable|string|in:manual,trending',
            'config.limit'                       => 'nullable|integer|min:1|max:24',
            'config.discover'                    => 'nullable|integer|min:0|max:6',
            'config.poll_mode'                   => 'nullable|string|in:latest,chosen,random',
            'config.poll_id'                     => 'nullable|integer|exists:polls,id',
            'config.categories'                 => 'nullable|array',
            'config.categories.*.icon'          => 'nullable|string|max:20',
            'config.categories.*.label'         => 'nullable|string|max:60',
            'config.categories.*.link'          => 'nullable|string|max:300',
            'config.categories.*.color_key'     => 'nullable|string|in:' . implode(',', array_keys(Widget::colorPresets())),
            'config.categories.*.pinned'        => 'nullable|boolean',
            'config.post_types'                  => 'nullable|array',
            'config.post_types.*'                => 'nullable|string|in:post,recipe,question',
            'config.window_hours'                => 'nullable|integer|min:1|max:8760',
            'config.reader_count'                => 'nullable|string|max:30',
            'config.reader_label'                => 'nullable|string|max:150',
            'config.social_links'                => 'nullable|array',
            'config.social_links.*.platform'     => 'nullable|string|max:30',
            'config.social_links.*.url'          => 'nullable|url|max:300',
            'config.social_links.*.followers'    => 'nullable|string|max:20',
            'config.description'                 => 'nullable|string|max:200',
            'config.placeholder'                 => 'nullable|string|max:60',
            'config.button_label'                => 'nullable|string|max:40',
            'config.privacy_note'                => 'nullable|string|max:150',
            'config.theme'                        => 'nullable|string|in:' . implode(',', array_keys(Widget::newsletterThemes())),
        ];
    }

    /**
     * Widget forms post every editor's fields in one request (each hidden except
     * the one matching the selected type), so this scopes config down to just the
     * fields that widget type actually uses instead of letting them all pile up.
     * A type with no case here (e.g. custom_html) keeps whatever was posted, as
     * before — it has no structured editor of its own yet.
     */
    private function normalizeWidgetConfig(array $data): array
    {
        $posted = $data['config'] ?? [];
        $type = $data['type'] ?? null;

        if ($type === 'category_grid') {
            $data['config'] = [
                'show_search'        => isset($posted['show_search']) ? (bool) $posted['show_search'] : false,
                'search_placeholder' => $posted['search_placeholder'] ?? 'Search topics…',
                'tile_source'        => $posted['tile_source'] ?? 'manual',
                'sort_mode'          => $posted['sort_mode'] ?? 'manual',
                'limit'              => (int) ($posted['limit'] ?? 9),
                'discover'           => (int) ($posted['discover'] ?? 0),
                'categories'         => collect($posted['categories'] ?? [])
                    ->filter(fn ($c) => !empty($c['label']))
                    ->map(fn ($c) => $c + ['pinned' => !empty($c['pinned'])])
                    ->values()->all(),
            ];
        } elseif ($type === 'trending_now') {
            $data['config'] = [
                'post_types'   => array_values(array_intersect($posted['post_types'] ?? ['post'], ['post', 'recipe', 'question'])) ?: ['post'],
                'window_hours' => (int) ($posted['window_hours'] ?? 24),
                'limit'        => (int) ($posted['limit'] ?? 5),
            ];
        } elseif ($type === 'voting_poll') {
            $mode = $posted['poll_mode'] ?? 'latest';
            $data['config'] = ['poll_mode' => $mode, 'poll_id' => $mode === 'chosen' ? (int) ($posted['poll_id'] ?? 0) : null];
        } elseif ($type === 'social_proof') {
            $data['config'] = [
                'reader_count' => $posted['reader_count'] ?? null,
                'reader_label' => $posted['reader_label'] ?? null,
                'social_links' => collect($posted['social_links'] ?? [])
                    ->filter(fn ($l) => !empty($l['url']))
                    ->values()->all(),
            ];
        } elseif ($type === 'newsletter') {
            $data['config'] = [
                'description'   => $posted['description'] ?? null,
                'placeholder'   => $posted['placeholder'] ?? null,
                'button_label'  => $posted['button_label'] ?? null,
                'privacy_note'  => $posted['privacy_note'] ?? null,
                'theme'         => array_key_exists($posted['theme'] ?? null, Widget::newsletterThemes()) ? $posted['theme'] : 'gradient',
            ];
        } elseif (isset(Widget::LIST_WIDGET_DEFAULTS[$type])) {
            $data['config']['limit'] = max(1, min(24, (int) ($posted['limit'] ?? Widget::LIST_WIDGET_DEFAULTS[$type])));
        }

        return $data;
    }

    public function storeWidget(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'type'             => 'required|in:' . implode(',', array_keys(Widget::types())),
            'title'            => 'required|string|max:150',
            'where_to_display' => 'required|in:' . implode(',', array_keys(Widget::positions())),
            'display_order'    => 'nullable|integer|min:0|max:999',
        ] + $this->widgetConfigRules());
        $data = $this->normalizeWidgetConfig($data);
        Widget::create($data + ['is_active' => true, 'display_order' => $data['display_order'] ?? 0]);
        $this->flushWidgetCaches();
        return back()->with('success', 'Widget created.');
    }

    public function editWidget(int $id)
    {
        $this->requireAdmin();
        return view('admin.widget-edit', [
            'widget'      => Widget::findOrFail($id),
            'types'       => Widget::types(),
            'positions'   => Widget::positions(),
            'presets'     => Widget::colorPresets(),
            'spPresets'   => Widget::socialPlatformPresets(),
            'topics'      => \App\Domains\Blog\Models\Category::orderBy('name_en')->get(['id', 'name_en', 'slug', 'icon', 'color']),
        ]);
    }

    public function updateWidget(Request $request, int $id)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'type'             => 'required|in:' . implode(',', array_keys(Widget::types())),
            'title'            => 'required|string|max:150',
            'where_to_display' => 'required|in:' . implode(',', array_keys(Widget::positions())),
            'display_order'    => 'nullable|integer|min:0|max:999',
        ] + $this->widgetConfigRules());
        $data = $this->normalizeWidgetConfig($data);
        Widget::findOrFail($id)->update($data + ['is_active' => $request->boolean('is_active'), 'display_order' => $data['display_order'] ?? 0]);
        $this->flushWidgetCaches();
        return redirect('/admin/widgets')->with('success', 'Widget updated.');
    }

    public function deleteWidget(int $id)
    {
        $this->requireAdmin();
        Widget::findOrFail($id)->delete();
        $this->flushWidgetCaches();
        return back()->with('success', 'Widget deleted.');
    }

    // ── SEO ────────────────────────────────────────────────────

    public function seo()
    {
        $this->requireAdmin();
        $robotsPath = public_path('robots.txt');
        $robots = File::exists($robotsPath) ? File::get($robotsPath)
            : "User-agent: *\nAllow: /\n\nSitemap: " . url('/sitemap.xml');
        $s = $this->settings->get();
        return view('admin.seo', compact('robots', 's'));
    }

    public function updateRobots(Request $request)
    {
        $this->requireAdmin();
        $request->validate(['robots' => 'required|string']);
        File::put(public_path('robots.txt'), $request->robots);
        return back()->with('success', 'robots.txt updated.');
    }

    public function updateSeoMeta(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['site_keywords']    = $request->input('site_keywords', '');
        $s['og_default_image'] = $request->input('og_default_image', '');
        $s['enable_jsonld']    = $request->boolean('enable_jsonld');
        $s['verify_google']    = $request->input('verify_google', '');
        $s['verify_bing']      = $request->input('verify_bing', '');
        foreach (['home', 'post', 'category', 'author', 'tag', 'search'] as $page) {
            $s["seo_title_{$page}"] = $request->input("seo_title_{$page}", '');
            $s["seo_desc_{$page}"]  = $request->input("seo_desc_{$page}", '');
        }
        $this->settings->save($s);
        return back()->with('success', 'Meta settings saved.');
    }

    public function updateSeoSettings(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        // The sitemap form posts here too, without the analytics fields.
        if ($request->has('ga_enabled')) {
            $s['ga_enabled'] = $request->boolean('ga_enabled');
        }
        if ($request->has('ga_id')) {
            $s['ga_id'] = $request->input('ga_id') ?? '';
        }
        $s['sitemap_frequency'] = $request->input('sitemap_frequency', 'auto');
        $s['sitemap_lastmod']   = $request->input('sitemap_lastmod', 'none');
        $s['sitemap_priority']  = $request->input('sitemap_priority', 'none');
        $this->settings->save($s);
        return back()->with('success', 'SEO settings saved.');
    }

    // ── Storage & Cache ────────────────────────────────────────

    public function storage()
    {
        $this->requireAdmin();
        return view('admin.storage', ['s' => $this->settings->get()]);
    }

    public function updateStorage(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['active_storage'] = $request->input('active_storage', 'local');
        foreach (['s3', 'r2', 'b2'] as $driver) {
            if ($request->has($driver)) {
                $s[$driver] = array_map('trim', $request->input($driver, []));
            }
        }
        $this->settings->save($s);
        return back()->with('success', 'Storage settings saved.');
    }

    public function cache()
    {
        $this->requireAdmin();
        return view('admin.cache');
    }

    public function queueSettings()
    {
        $this->requireAdmin();
        return view('admin.queue-settings', ['s' => $this->settings->get()]);
    }

    public function updateQueueSettings(Request $request)
    {
        $this->requireAdmin();
        $request->validate(['queue_connection' => 'required|in:sync,database,redis,beanstalkd,sqs']);
        $s = $this->settings->get();
        $s['queue']['connection'] = $request->input('queue_connection');
        $this->settings->save($s);
        config(['queue.default' => $s['queue']['connection']]);
        return back()->with('success', 'Queue driver set to "' . $s['queue']['connection'] . '". No restart needed.');
    }

    public function clearCache(Request $request)
    {
        $this->requireAdmin();
        $type = $request->input('type', 'all');
        try {
            match ($type) {
                'app'    => \Artisan::call('cache:clear'),
                'view'   => \Artisan::call('view:clear'),
                'route'  => \Artisan::call('route:clear'),
                'config' => \Artisan::call('config:clear'),
                default  => (function () {
                    \Artisan::call('cache:clear');
                    \Artisan::call('view:clear');
                    \Artisan::call('route:clear');
                    \Artisan::call('config:clear');
                })(),
            };
        } catch (\Throwable) {}
        return back()->with('success', ucfirst($type) . ' cache cleared.');
    }

    public function backup()
    {
        $this->requireAdmin();
        $dbName   = config('database.connections.mysql.database');
        $dbUser   = config('database.connections.mysql.username');
        $dbPass   = config('database.connections.mysql.password');
        $dbHost   = config('database.connections.mysql.host');
        $filename = 'nkhoj_backup_' . date('Ymd_His') . '.sql';
        $path     = storage_path('app/' . $filename);
        $cmd      = sprintf('mysqldump --host=%s --user=%s --password=%s %s > %s',
            escapeshellarg($dbHost), escapeshellarg($dbUser), escapeshellarg($dbPass),
            escapeshellarg($dbName), escapeshellarg($path));
        exec($cmd);
        if (File::exists($path)) {
            return response()->download($path, $filename)->deleteFileAfterSend(true);
        }
        return back()->with('error', 'Backup failed. Ensure mysqldump is in PATH.');
    }

    // ── Security ───────────────────────────────────────────────

    public function security()
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        return view('admin.security', compact('s'));
    }

    public function updateSecurity(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'max_login_attempts'  => 'required|integer|min:1|max:100',
            'lockout_time'        => 'required|integer|min:1|max:1440',
            'min_password_length' => 'required|integer|min:4|max:128',
            'password_complexity' => 'nullable|boolean',
            'post_links'          => 'nullable|string|max:50',
            'public_links'        => 'nullable|string|max:50',
        ]);
        $s = $this->settings->get();
        $s['security'] = array_merge($s['security'] ?? [], [
            'max_login_attempts'  => (int) $data['max_login_attempts'],
            'lockout_time'        => (int) $data['lockout_time'],
            'min_password_length' => (int) $data['min_password_length'],
            'password_complexity' => (bool) ($data['password_complexity'] ?? false),
            'post_links'          => $data['post_links'] ?? 'nofollow',
            'public_links'        => $data['public_links'] ?? 'remove',
        ]);
        $this->settings->save($s);
        return back()->with('success', 'Security settings saved.');
    }

    public function updateCaptcha(Request $request)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'captcha_enabled'  => 'nullable|boolean',
            'captcha_provider' => 'nullable|string|in:turnstile,recaptcha',
            'captcha_site_key' => 'nullable|string|max:200',
            'captcha_secret'   => 'nullable|string|max:200',
        ]);
        $s = $this->settings->get();
        $s['captcha'] = [
            'enabled'  => (bool) ($data['captcha_enabled'] ?? false),
            'provider' => $data['captcha_provider'] ?? 'turnstile',
            'site_key' => $data['captcha_site_key'] ?? '',
            'secret'   => $data['captcha_secret'] ?? '',
        ];
        $this->settings->save($s);
        return back()->with('success', 'Captcha settings saved.');
    }

    public function generateCronToken()
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['cron_token'] = Str::random(40);
        $this->settings->save($s);
        return back()->with('success', 'Cron token generated.');
    }

    public function revokeCronToken()
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['cron_token'] = null;
        $this->settings->save($s);
        return back()->with('success', 'Cron token revoked.');
    }

    // ── Email Settings ─────────────────────────────────────────

    public function emailSettings()
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $s['email'] = $this->effectiveEmail($s['email'] ?? []);

        // Mail waiting this long means nothing on the server is running the queue.
        try {
            $waiting = DB::table('jobs')->where('created_at', '<', now()->subMinutes(10)->getTimestamp())->count();
        } catch (\Throwable) {
            $waiting = 0;
        }

        return view('admin.email-settings', compact('s', 'waiting'));
    }

    /** Saved mail settings, with anything never saved taken from the running config (.env). */
    private function effectiveEmail(array $saved): array
    {
        $port = config('mail.mailers.smtp.port') ?: 587;
        // Older saves offered provider names that all connected over SMTP.
        if (isset($saved['service']) && !in_array($saved['service'], ['smtp', 'sendmail', 'gmail-api'], true)) {
            $saved['service'] = 'smtp';
        }

        $live = [
            'service'      => in_array(config('mail.default'), ['sendmail', 'gmail-api'], true) ? config('mail.default') : 'smtp',
            'auth'         => filled($saved['username'] ?? config('mail.mailers.smtp.username')),
            'encryption'   => config('mail.mailers.smtp.encryption') ?: ((int) $port === 465 ? 'ssl' : 'tls'),
            'host'         => config('mail.mailers.smtp.host'),
            'port'         => $port,
            'username'     => config('mail.mailers.smtp.username'),
            'password'     => config('mail.mailers.smtp.password'),
            'from_address' => config('mail.from.address'),
            'title'        => config('mail.from.name'),
        ];

        return array_merge($saved, array_filter($live, fn ($v, $k) => blank($saved[$k] ?? null), ARRAY_FILTER_USE_BOTH));
    }

    public function updateSmtpSettings(Request $request)
    {
        $this->requireAdmin();
        $request->validate([
            'mail_service'  => 'required|in:smtp,sendmail,gmail-api',
            'mail_host'     => 'nullable|required_if:mail_service,smtp|string|max:200',
            'mail_port'     => 'nullable|integer|min:1|max:65535',
            'mail_username' => 'nullable|string|max:200',
            'mail_password' => 'nullable|string|max:200',
            'mail_from'     => 'nullable|email|max:200',
            'reply_to'      => 'nullable|email|max:200',
            'mail_title'    => 'nullable|string|max:100',
            'contact_email' => 'nullable|required_if:contact_forward,1|email|max:200',
        ]);

        // Google shows app passwords in groups of four; the spaces are not part of the password.
        if (preg_match('/(gmail|google)/i', (string) $request->input('mail_host'))) {
            $request->merge(['mail_password' => preg_replace('/\s+/u', '', (string) $request->input('mail_password'))]);
        }

        $s = $this->settings->get();
        $port = (int) $request->input('mail_port') ?: 587;
        $s['email'] = array_merge($s['email'] ?? [], [
            'service'         => $request->input('mail_service'),
            'auth'            => $request->boolean('mail_auth'),
            'encryption'      => MailConfig::usesSsl($port, $request->boolean('mail_ssl') ? 'ssl' : 'tls') ? 'ssl' : 'tls',
            'host'            => trim((string) $request->input('mail_host')),
            'port'            => $port,
            'username'        => trim((string) $request->input('mail_username')),
            // The box is never filled in for the admin, so empty means "no change".
            'password'        => $request->input('mail_password') ?: $this->effectiveEmail($s['email'] ?? [])['password'] ?? '',
            'from_address'    => (string) $request->input('mail_from'),
            'reply_to'        => (string) $request->input('reply_to'),
            'title'           => (string) $request->input('mail_title') ?: config('app.name'),
            'contact_forward' => $request->boolean('contact_forward'),
            'contact_email'   => (string) $request->input('contact_email'),
        ]);
        $this->settings->save($s);

        $em = $s['email'];

        // Keep .env in step, for command-line tasks and config:cache rebuilds.
        (new DotEnvEditor())->write([
            'MAIL_MAILER'       => $em['service'],
            'MAIL_HOST'         => $em['host'] ?: 'null',
            'MAIL_PORT'         => $em['port'],
            'MAIL_USERNAME'     => $em['auth'] ? ($em['username'] ?: 'null') : 'null',
            'MAIL_PASSWORD'     => $em['auth'] ? ($em['password'] ?: 'null') : 'null',
            'MAIL_ENCRYPTION'   => $em['encryption'],
            'MAIL_FROM_ADDRESS' => $em['from_address'] ?: 'null',
            'MAIL_FROM_NAME'    => $em['title'],
        ]);

        MailConfig::apply($em);

        try { Artisan::call('config:clear'); } catch (\Throwable) {}

        return back()->with('success', 'Email settings saved.');
    }

    public function testSmtpConnection(Request $request)
    {
        $this->requireAdmin();
        $s = $this->settings->get();
        $em = $s['email'] ?? [];

        $recipient = auth()->user()->email;
        $error = (new OutgoingMailCredentialsValidator())->validate($em, $recipient);

        if ($error) {
            return back()->with('error', $error);
        }

        return back()->with('success', 'Test email sent to ' . $recipient . '. Check your inbox.');
    }

    public function sendTestEmail(Request $request)
    {
        $this->requireAdmin();
        $request->validate(['test_email' => 'required|email']);

        $s  = $this->settings->get();
        $em = $this->effectiveEmail($s['email'] ?? []);

        $error = (new OutgoingMailCredentialsValidator())->validate($em, $request->test_email);

        if ($error) {
            return back()->with('error', $error);
        }

        return back()->with('success', 'Test email sent to ' . $request->test_email . '. Check your inbox.');
    }

    // ── Deploy ─────────────────────────────────────────────────

    public function deploy()
    {
        $this->requireAdmin();
        return view('admin.deploy');
    }

    public function runDeploy(Request $request)
    {
        $this->requireAdmin();
        $log     = [];
        $success = true;

        $composerBin = trim(shell_exec('which composer 2>/dev/null') ?: 'composer');
        $commands = [
            'git fetch origin master',
            'git reset --hard origin/master',
            'HOME=/tmp ' . $composerBin . ' install --no-dev --optimize-autoloader --no-interaction',
            PHP_BINARY . ' artisan migrate --force',
            PHP_BINARY . ' artisan cache:clear',
            PHP_BINARY . ' artisan config:clear',
            PHP_BINARY . ' artisan config:cache',
            PHP_BINARY . ' artisan view:clear',
            PHP_BINARY . ' artisan view:cache',
            PHP_BINARY . ' artisan route:cache',
        ];

        foreach ($commands as $cmd) {
            $output = [];
            $code   = 0;
            $run = function () use ($cmd, &$output, &$code) {
                exec('cd ' . base_path() . ' && ' . $cmd . ' 2>&1', $output, $code);
            };
            // The reset would otherwise put git's old copy over the saved site settings.
            str_starts_with($cmd, 'git reset') ? RuntimeFiles::preserve(base_path(), $run) : $run();
            $log[] = ['cmd' => $cmd, 'output' => implode("\n", $output), 'ok' => $code === 0];
            if ($code !== 0) {
                $success = false;
                break;
            }
        }

        return response()->json(['success' => $success, 'log' => $log]);
    }

    public function webhookDeploy(Request $request)
    {
        $secret = (string) config('app.deploy_secret');

        // No secret configured means nobody can be trusted, not everybody.
        if ($secret === '') return response('Unauthorized', 401);

        $bearer     = (string) $request->bearerToken();
        $signature  = (string) $request->header('X-Hub-Signature-256', '');
        $authorized = ($bearer !== '' && hash_equals($secret, $bearer))
            || ($signature !== '' && hash_equals('sha256=' . hash_hmac('sha256', $request->getContent(), $secret), $signature));

        if (!$authorized) return response('Unauthorized', 401);

        $composerBin = trim(shell_exec('which composer 2>/dev/null') ?: 'composer');
        $commands = [
            'git fetch origin master',
            'git reset --hard origin/master',
            'HOME=/tmp ' . $composerBin . ' install --optimize-autoloader --no-interaction',
            // Safe to run every deploy: exits 0 whether it creates the link or finds it already there.
            PHP_BINARY . ' artisan storage:link',
            PHP_BINARY . ' artisan migrate --force',
            PHP_BINARY . ' artisan cache:clear',
            PHP_BINARY . ' artisan config:clear',
            PHP_BINARY . ' artisan config:cache',
            PHP_BINARY . ' artisan view:clear',
            PHP_BINARY . ' artisan view:cache',
            PHP_BINARY . ' artisan route:cache',
        ];

        $failed = [];
        foreach ($commands as $step => $cmd) {
            $output = [];
            $code   = 0;
            $run = function () use ($cmd, &$output, &$code) {
                exec('cd ' . base_path() . ' && ' . $cmd . ' 2>&1', $output, $code);
            };
            // The reset would otherwise put git's old copy over the saved site settings.
            str_starts_with($cmd, 'git reset') ? RuntimeFiles::preserve(base_path(), $run) : $run();
            if ($code !== 0) {
                // Full output stays in the server log; the response only names the step.
                logger()->error('Deploy step failed', ['cmd' => $cmd, 'output' => implode("\n", $output)]);
                $failed[] = $step + 1;
            }
        }

        return $failed
            ? response('Deploy step(s) failed: ' . implode(', ', $failed), 500)
            : response('OK ' . trim((string) exec('cd ' . base_path() . ' && git rev-parse HEAD')), 200);
    }
}
