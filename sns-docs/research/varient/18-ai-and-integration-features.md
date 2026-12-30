# Varient — AI Writer, Structured Data & Third-Party Integrations

Scope: the AI Content Generator, Google Indexing API, AWS S3 storage, JSON-LD structured data, and PWA support — the "integration" layer of Varient's feature list. Varient is licensed commercial software — described in prose with short citations only; the one code excerpt below is short and illustrative.

---

## A. AI Content Generator — a direct OpenAI Chat Completions caller

**VERIFIED**, `app/Config/AIWriter.php` (full file read). This is not a wrapper around an AI SDK or a third-party writing service — it's a ~150-line config class that calls OpenAI's REST API directly via raw cURL:

```php
public static $apiUrl = 'https://api.openai.com/v1/chat/completions';
public static $models = ['gpt-3.5-turbo' => ..., 'gpt-4' => ..., 'gpt-4o' => ..., 'gpt-4o-mini' => ...];
```

`generateText($model, $temperature, $tone, $length, $topic, $langCode)` builds a prompt from a **per-language template bank hardcoded into the same config class** — not fewer than ~70 languages, each with its own hand-written prompt string (e.g. `'en' => "Write a {length} article on the topic: {topic}. Tone: {tone}. Create a suitable title for the article."`) — then POSTs to OpenAI with the admin-supplied API key (read via an `aiWriter()` helper from `general_settings.ai_writer`) and returns the generated article body as `nl2br()`'d HTML.

Notable points, in order of how actionable they are:

- **Model/temperature validated server-side with safe fallbacks** (`array_key_exists($model, self::$models)` else `gpt-4o-mini`; temperature clamped to `[0,1]` else `0.7`) — defensive against a tampered or malformed request, a good small habit.
- **No TLS-verification bypass and no obvious injection vector** at this call site — `curl_setopt` doesn't touch `CURLOPT_SSL_VERIFYPEER` (defaults to verify-on in modern cURL/PHP) and the prompt is built from a fixed template with simple `str_replace` substitution of `{topic}`/`{tone}`/`{length}` (admin/author-supplied values, not arbitrary user input from the public) rather than string-built SQL or shell calls — i.e. this specific integration does **not** repeat BeMusic's documented "TLS verification disabled on outbound calls" finding (`sns-docs/architecture/cross-system-analysis/07-security-comparison.md`). Worth noting as a point in Varient's favor, not just a list of problems.
- **The 70-language prompt bank lives in PHP config, not the DB-backed `language_translations` table** that the rest of the UI's i18n strings use (confirmed to exist from the `roles`/`language_translations` schema work in the architecture half of this research pass) — an inconsistency: this is the one place in the app where "what language is this for" is answered by a second, parallel translation mechanism instead of the one the rest of the app already has. Not a bug, just a design seam a maintainer would have to know about separately.
- **REUSABLE ENGINEERING CONCEPT, worth lifting even though the implementation isn't:** a config-driven `{model, temperature, tone, length, prompt-template}` struct with server-side-validated inputs and safe fallbacks is a clean shape for "let an author ask an LLM to draft a post" as a feature. If nkhoj ever wants this, the one thing to do differently is call it through Laravel's HTTP client (`Http::...`) with proper timeout/retry config rather than raw cURL, and keep the per-locale prompt templates wherever nkhoj's actual i18n strings already live rather than inventing a second i18n mechanism just for this feature.

## B. Google Indexing API

**VERIFIED**, `app/Libraries/GoogleIndexer.php` (first 40 lines read). Uses Google's own official PHP client library (`Google\Client`, `Google\Service\Indexing`, vendored under `app/ThirdParty/google-apiclient/`) with a service-account JSON key file read from `WRITEPATH . 'keys/google-service-account.json'` — i.e. **inside CI4's `writable/` directory, outside the public webroot**, which is the correct place for a secret credential file in this framework (not sitting in `public/` where a misconfigured server could serve it). The class degrades gracefully (`$isEnabled = false`, logged, no exception thrown) if the key file is absent — a reasonable "feature is simply off until configured" pattern rather than a hard failure. Purpose: notify Google's Indexing API when a post is published/updated/deleted so it gets crawled faster than waiting for organic discovery — a real SEO feature, not a gimmick, and implemented with the vendor's own supported library rather than a hand-rolled OAuth/JWT flow.

## C. AWS S3 storage

**VERIFIED**, method signatures only (`app/Models/AwsModel.php:34-111`): `uploadFile`/`uploadFileDirect`/`putFileObject`/`downloadFile`/`deleteFile`/`putObject`/`putObjectDirect`/`deleteObject` — a conventional storage-abstraction wrapper (presumably over the official AWS SDK for PHP, not independently confirmed which library, `ThirdParty/` wasn't opened for this specific one). Paired with `general_settings.storage`/`aws_key`/`aws_secret`/`aws_bucket`/`aws_region` as the admin-configurable switch between local disk and S3. This is the same "swappable storage driver" shape Laravel's own `Storage` facade gives you for free via filesystem disks — nothing Varient does here needs porting; if nkhoj ever needs S3, Laravel's built-in `Storage::disk('s3')` is already the equivalent and more idiomatic choice.

## D. Structured data (JSON-LD)

**VERIFIED**, by file presence: `app/Views/common/_json_ld.php` (generic — presumably `Article`/`NewsArticle` schema.org markup for any post) and `app/Views/common/_json_ld_recipe.php` (a **separate, Recipe-schema-specific** JSON-LD partial — `Recipe` structured data needs its own fields: `prepTime`, `cookTime`, `recipeIngredient`, `nutrition`, etc., which is exactly the sub-structure Recipe posts store in `posts.post_data`'s serialized blob, per `10-post-formats-and-content-system.md` §C). This is a genuinely valuable, low-effort SEO feature (Recipe structured data is one of the few schema types Google still shows enhanced "Rich Results" for — star ratings, cook time, calories directly in search results) that has a real, visible payoff for exactly the kind of content ("recipe post type") the user specifically called out as wanting more "systematic" presentation of. **This is a concrete, implementable idea for `19-gap-analysis-vs-nkhoj-blog.md`**: nkhoj already has a proper `recipe_ingredients` JSON column and `post_recipe_ratings` table (confirmed in `10-post-formats-and-content-system.md` §F) — strictly better-structured data than Varient's serialized blob — but (not independently confirmed either way in this pass) may not yet be emitting `Recipe` JSON-LD on its recipe pages; if not, that's a small, high-leverage addition since the underlying data to populate it already exists cleanly.

## E. PWA support

**VERIFIED**, settings only (`general_settings.pwa_status`/`pwa_logo`) — a standard installable-web-app manifest + service-worker toggle. Not traced into the actual manifest/service-worker files (out of this file's budget); flagged only as a feature that exists, with no further finding either way.
