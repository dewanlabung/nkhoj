# Spam / Moderation and AI Features

Source: `includes/functions-spam.php` (1691 lines), `includes/functions-ai.php` (811 lines),
`includes/traits/ai.php`, `includes/ajax/ai/generate.php`, `moderator.php`, `install.php` (schema).

## Part A — Spam & content moderation

### A.1 Is it rules-based or "smart"? — **Rules-based, with a plugin extension point; no AI wired in today**

`spam_check($text, $context)` (`functions-spam.php:603`) is the core evaluator. For each row in the
`spam_rules` table it does a plain string/pattern match:

| `rule_type` | Match logic |
|---|---|
| `keyword` | case-insensitive substring match (`mb_strpos`) against the HTML-stripped text |
| `hashtag` | regex `#value(?![\p{L}\p{N}_])` — exact hashtag, not a substring of a longer tag |
| `domain` | extracts hostnames from the text via `spam_text_hosts()` (strips scheme/`www.`) and matches exact host or any subdomain (`str_ends_with($host, '.'.$value)`) |

Each rule carries a `rule_action` of `block | suspect | spammer`, and the highest-severity matching
rule wins (severity order `allow(0) < hold(1) < suspect(2) < block(3) < spammer(4)`). Rule hit
counters (`hits`, `last_hit`) are updated for visibility in the admin UI. Rules are cached 300s via
`system_cache_remember('spam_rules', ...)`.

**The extension point:** immediately after the rule loop, `spam_check()` calls
`apply_filters('spam_check', $result, $text, $context)` (line 647), wrapped in try/catch so a
broken plugin can't break posting. This is the one place an AI/ML-based classifier *could* be
plugged in (a plugin returning a richer `$result['action']`/`$result['score']`), but **no such
hook consumer exists anywhere in this codebase** — `functions-ai.php` never calls `add_filter` on
`spam_check` or any other hook. AI and spam detection are **completely separate, unconnected
subsystems** in this version of Sngine.

Trusted users (`spam_user_status()['status'] == 'trusted'` — staff, verified users if
`spam_trust_verified` is on, Pro subscribers if `spam_trust_pro` is on) bypass rule checking
entirely (`functions-spam.php:609`).

### A.2 User spam status & enforcement modes

Each user has `user_spam_status` ∈ `{new, regular, trusted, suspected, spammer}` and, only when
`spammer`, a `user_spam_mode` ∈ `{readonly, shadow, ban}` (`spam_statuses()`/`spam_modes()`,
lines 19-33). `spam_user_can($action, $user_data)` (line 133) is the single gate used elsewhere in
the app to decide if a user may `create`/act:

- `suspected` → can do everything except `create` (i.e., can browse/react but new posts/comments
  are blocked or held).
- `spammer` + `shadow` → user can still post, but content is invisible to others (classic shadow-ban:
  `spam_hide_content`/visibility SQL, see A.4).
- `spammer` + `readonly` → blocked from everything except filing an appeal.
- `spammer` + `ban` → hard account ban (`users.user_banned = 1`), also kicks the user's cached
  relations/push topics.

New accounts can be put on **probation** (`spam_probation_holds`/`spam_probation_limit`,
lines 401-444) — rate-limiting specific actions for brand-new users independent of the rule engine.
`spam_promote_user(s)` (lines 445-503) auto-promotes `new → regular` after enough time/trust
signals, run from cron (`spam_promote_users`, called from `cronjob.php:147`).

### A.3 Reports (user-submitted) → automatic spam suspicion

`reports` / `reports_categories` tables: any user can report a post/comment/message/user against a
category (Nudity, Violence, Harassment, Spam, Hate Speech, Terrorism, etc. — `category_spam = 1`
flags the "Spam" category specifically). `spam_report_filed()` (line 722):
1. Fires `do_action_safe('report_created', ...)` (a generic plugin hook, independent of spam logic).
2. If `$system['spam_reports_threshold']` is set and the **distinct reporter count** from
   non-spam-flagged accounts (`user_spam_status IN ('regular','trusted')`) on that node (or on that
   author across all their content) reaches the threshold, the author is auto-marked `suspected`
   via `spam_mark_user()` with `source = 'report'`. This is a simple crowd-sourced signal, not an
   ML model — it only counts reports, with a basic Sybil defense (reporters who are themselves
   spam-flagged don't count).

### A.4 Mark / hide / restore content, and the appeal workflow

- `spam_mark_user($user_id, $status, $args)` (line 796) is the single state-transition function:
  validates the target isn't staff, computes old/new enforcement mode, flips `user_banned` if the
  mode is `ban`, hides (`spam_hide_content`) or restores (`spam_restore_content`) the user's content,
  **auto-resolves any open appeal** (`spam_appeals.status = 'accepted'`) if the user is being
  un-flagged, writes an audit row to `users_spam_log`, and fires `do_action_safe('spam_status_changed', ...)`.
- `spam_mark_content($node_type, $node_id, $verdict, $args)` (line 1487) is the per-post/comment
  analogue — writes to `spam_marks` (keeps a `snapshot` of the content at mark time) rather than
  acting on the whole user.
- **Appeals**: `spam_appeals` table (`appeal_id, user_id, message, status ∈ {open,accepted,rejected},
  reviewed_by, reviewed_time, time`). A restricted user can file one open appeal
  (`spam_notice()`, line 228, surfaces whether they currently can). `spam_mark_user()` auto-accepts
  any open appeal the moment staff clears their status (no separate "resolve appeal" action needed
  for the happy path); staff presumably rejects via the admin panel (not found as a bare function —
  likely inline in `admin.php`'s reports/moderation screen, not traced further here).
- `users_spam_log` (schema in `install.php:5637`) is the full audit trail: every status transition
  with `from_status`, `to_status`, `mode`, `source` (`admin|rule|report|...`), `by_user_id`
  (0 = system/automated), free-text `reason`, optional `node_type/node_id`, and a numeric `score`
  column (currently only ever populated from `$result['score']` in `spam_check()`, which nothing
  sets today — a ready-made slot for a future ML confidence score).
- `spam_purge()` / `spam_purge_comment()` (lines 1535, 1601) — cron-driven cleanup of old
  hidden/marked content past a retention window, batched with a deadline parameter so a single cron
  tick doesn't run long (same "deadline" micro-batching pattern used by sitemap/story cleanup in
  `cronjob.php`).

### A.5 Moderator role (`moderator.php`)

The entire file is 14 lines:
```php
$moderator_mode = true;
require('admin.php');
```
"Moderator" is **not a separate app** — it's the full `admin.php` controller running with a flag
that (based on usage elsewhere, not re-traced here) presumably narrows the admin menu/permissions
to moderation-relevant screens (reports queue, spam rules, user spam status) rather than exposing
full site administration. This means the moderator review flow has no dedicated routing/controller
layer of its own to document beyond "it's admin.php in a restricted mode" — the real logic is the
spam/report functions above, called from whatever `admin.php` sections render reports/spam_rules.

### Key tables (from `install.php`)
`spam_rules(rule_id, rule_type, rule_value, rule_action, source, hits, last_hit, created)`,
`spam_marks(mark_id, node_type, node_id, author_id, author_type, verdict, snapshot, by_user_id, source, time)`,
`spam_appeals(appeal_id, user_id, message, status, reviewed_by, reviewed_time, time)`,
`users_spam_log(log_id, user_id, from_status, to_status, mode, source, by_user_id, reason, node_type, node_id, score, time)`,
`reports(report_id, user_id, node_id, node_type, category_id, reason, time)`,
`reports_categories(category_id, category_parent_id, category_name, category_description, category_spam, category_order)`.

---

## Part B — AI features (the novel finding)

### B.1 Which provider is "active"? — **There is no single active provider; it's a pluggable multi-provider abstraction, configured per-feature by the admin**

`functions-ai.php` defines `ai_providers()` (line 19) listing **seven** providers, each with its own
API-key setting, model list, and capability flags:

| Provider | Text? | Image? | SDK/transport used |
|---|---|---|---|
| OpenAI | yes | yes | `openai-php/client` (`OpenAI::factory()->...`, `responses()->create()`, `images()->create()`) |
| **Anthropic Claude** | yes | no | `anthropic-ai/sdk` (`new Anthropic\Client(...)`, `$client->beta->messages->create(...)`) |
| Google Gemini | yes | yes | raw cURL to `generativelanguage.googleapis.com` (no SDK) |
| xAI Grok | yes | yes | raw cURL, OpenAI-compatible chat schema |
| DeepSeek | yes | no | raw cURL, OpenAI-compatible chat schema |
| OpenRouter | yes | no | raw cURL, OpenAI-compatible chat schema (proxies many model vendors) |
| Replicate | no | yes | raw cURL to Replicate's prediction API, polled until `succeeded` |

So: **both `openai-php/client` and `anthropic-ai/sdk` in `composer.json` are genuinely used**, not
dead dependencies — `ai_text_openai()` and `ai_text_anthropic()` are real, distinct code paths
(lines 191 and 221). Which provider actually runs for a given feature is an **admin setting**, not
a hardcoded choice: `$system['ai_posts_provider']`, `$system['ai_blogs_provider']`,
`$system['ai_images_provider']` select the provider id independently per feature
(`includes/traits/ai.php:72,154`), so e.g. post captions could use Claude while blog drafts use
GPT and images use Gemini/Replicate, all on the same install. There is no telemetry in this
codebase indicating which one a *specific* deployment has chosen — that is a runtime config value,
not something discoverable from source.

### B.2 What features actually use AI

Only **content-authoring assistance**, gated by package/permission flags, surfaced through one AJAX
endpoint (`includes/ajax/ai/generate.php`) with three `handle` values:

1. **`post`** — generate post caption/body text from a user prompt (`can_generate_ai_posts`
   permission, `generate_ai_text($prompt, $max_result_length)` in `includes/traits/ai.php:25`).
2. **`blog`** — generate a blog title + body (`can_generate_ai_blogs` permission, same method with
   `$is_blog = true`).
3. **`image`** — generate an image from a prompt (`can_generate_ai_images` permission,
   `generate_ai_image($prompt, $image_size)`, `includes/traits/ai.php:122`).

There is **no AI-based moderation, no chatbot, no alt-text generation, no translation-via-AI, and no
AI search/recommendation** anywhere in this file or its callers. The entire AI surface is "help me
write/generate content for my post or blog." Users without permission are redirected to the
Packages/pricing page (`check_module_package_permission`) — AI generation is a monetized,
package-gated feature, not a free utility.

Permission failure for demo accounts is blocked explicitly (`$user->_data['user_demo']` check in
`generate.php:23`) — consistent with the rest of the codebase's demo-account restrictions.

### B.3 Usage/quota tracking — `users_ai_usage` + a credits wallet (two independent limiters)

Two separate, stackable limiting mechanisms, both implemented in `includes/traits/ai.php`:

1. **Daily usage cap** — `users_ai_usage(user_id, usage_type ∈ {text,image}, usage_date, usage_count)`.
   `_ai_usage_reserve()` does an atomic upsert that only increments if under
   `$system['ai_texts_daily_limit']` / `ai_images_daily_limit`; `_ai_usage_release()` decrements on
   failure so a failed generation doesn't burn the daily allowance.
2. **Credits wallet** — `users.user_ai_credits_balance`, debited by `_ai_credits_reserve($amount)`
   before the call (word-cost × word count for text, flat cost for images, from
   `ai_text_credit_enabled`/`ai_image_credit_enabled` settings) and refunded
   (`_ai_credits_refund`) on any failure or for unused reserved words. This is the monetization lever
   — site owners can sell AI-generation credits as a paid add-on/package perk.

Both limiters are enforced *before* the outbound API call and rolled back together on any exception,
so a user is never charged/limited for a request that didn't actually reach the provider
successfully.

### B.4 Privacy implication (explicit finding for the user)

Whenever `ai_text()`/`ai_image()` is invoked, the **user's freeform prompt text is sent verbatim to
a third-party API** (OpenAI, Anthropic, Google, xAI, DeepSeek, OpenRouter, or Replicate, per the
admin's per-feature provider choice) over HTTPS, along with the site's API key for that provider.
Nothing in `functions-ai.php` redacts, logs-separately, or anonymizes this prompt before sending it.
`ai_error()` (line 610) does redact API keys *from error messages* shown back to the admin, but this
is about not leaking the site's own secret, not about user privacy. Implications for the Laravel
rebuild / for site operators:

- **Data leaves the platform.** A user typing anything in an "AI generate" prompt — including
  potentially personal information, if they paste it into the prompt — is transmitted to whichever
  third-party LLM vendor is configured. This should be disclosed in a privacy policy / ToS, and
  ideally the prompt field should carry a short inline notice.
  (This is an unavoidable-by-design feature, not a bug, but it is the clearest "third-party data
  exposure" surface in the codebase and worth calling out as a day-one privacy/compliance item.)
- No prompt/response content is persisted to a dedicated audit table in this codebase (only usage
  *counts* are persisted, not prompt text) — so there is no built-in way to review what was sent,
  which cuts both ways (less retained-data liability, but also no abuse-audit trail for AI-generated
  content specifically, distinct from the spam system's `snapshot`-based audit trail for posts).

### B.5 Error handling and model discovery (supporting detail)

`ai_error()` normalizes provider error messages into user-facing strings (bad key, rate limit,
no credit, unknown model, timeout) and always redacts key-looking substrings via regex before
display. `ai_models_fetch()` (line 668) lets the admin panel pull a live model list per provider
(cached to `content/cache/ai/{provider}.json`) so the admin picks a real, currently-available model
id rather than typing one freehand (except Replicate, which has no fetchable list — the admin types
a `owner/model` string directly, validated by regex, line 412).

## Laravel equivalent

| Sngine mechanism | Laravel equivalent |
|---|---|
| `spam_check()` rule loop over `spam_rules` + `apply_filters('spam_check', ...)` | A `SpamEvaluator` service implementing a small **pipeline** (`Illuminate\Pipeline\Pipeline::send($text)->through($stages)`), where built-in stages are keyword/hashtag/domain matchers (Eloquent-backed `SpamRule` model) and third-party stages (e.g. an AI classifier) are registered via a tagged service container binding — directly mirroring the plugin-filter extension point, but DI-native and testable in isolation. |
| `user_spam_status`/`user_spam_mode` enum pair + `spam_user_can()` | A `SpamStatus` enum + a small policy/gate (`Gate::define('create-content', ...)`) consulting it — keep the same 5-state/3-mode model, it is well-designed (staff bypass, trusted bypass, graduated enforcement). |
| `reports` + threshold auto-suspicion | `Report` model + a `ReportObserver`/listener on `ReportCreated` event that counts distinct non-flagged reporters and dispatches a `MarkUserSuspected` action — same anti-Sybil counting rule. |
| `spam_appeals` + auto-accept-on-clear | `Appeal` model with a `status` enum; auto-transition handled inside the same `SpamStatusService::markUser()` that updates the user, as one transaction — preserve the "clearing a user auto-resolves their open appeal" behavior, it's good UX. |
| `users_spam_log` audit trail incl. nullable `score` | Keep as an audit table (or event-sourced via Laravel's `Activitylog`-style package), explicitly keeping a nullable confidence `score` column so a future ML signal has a landing spot without a migration. |
| `moderator.php` = admin.php in a restricted mode | A real **Spatie permissions**-style `moderator` role with its own route group/controllers scoped to reports + spam queues — don't replicate the "one controller, one flag" shortcut; give moderators their own thin controller surface over the same services admins use. |
| `ai_providers()` static array + `ai_text()`/`ai_image()` switch | An `AiProvider` **interface** (`generateText()`, `generateImage()`) with one concrete class per vendor (`OpenAiProvider`, `AnthropicProvider`, `GeminiProvider`, ...), bound in a `AiProviderManager` (Laravel's `Manager` pattern, same idea as `Illuminate\Cache\CacheManager`) selected by a per-feature config key (`config('ai.posts_provider')` etc.) — this cleanly generalizes Sngine's "pick a provider per feature" admin setting and keeps provider SDK/HTTP details out of the calling code entirely. |
| `users_ai_usage` daily cap + `user_ai_credits_balance` wallet | Two independently composable **rate limiters**: Laravel's built-in `RateLimiter` for the daily cap, and a `Wallet`/ledger table (debit-before-call, refund-on-failure wrapped in a DB transaction) for credits — keep the "reserve, then refund on failure" ordering, it is correct and should not be simplified away. |
| No persisted prompt audit trail | Deliberately decide this up front for the rebuild: either explicitly document "we don't log prompts" (today's behavior) or add an opt-in `AiGenerationLog` for abuse review — don't let it happen by omission. |

**Most important finding to carry forward:** AI is *not* currently used for trust & safety at all in
Sngine — it is a paid content-authoring perk, fully decoupled from the rules-based spam system.
If the Laravel rebuild wants AI-assisted moderation, that is new product scope, not a port of
existing behavior — the `apply_filters('spam_check', ...)` hook is the only hint the original
vendor left that this was anticipated but never built.
