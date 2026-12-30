# Korea Foreign-Resident Government Source Registry

Starter registry for a Laravel-based Korean government information collector.

## Included

- `sources.json`: 23 source/feed records.
- `database/migrations/2026_12_28_000001_create_information_sources_table.php`
- `database/seeders/GovernmentSourcesSeeder.php`
- `database/seeders/sources.json`: seeder-local copy for simple deployment.

## Install

1. Copy the migration into your Laravel project's `database/migrations/`.
2. Copy `GovernmentSourcesSeeder.php` into `database/seeders/`.
3. Copy `sources.json` into the Laravel project root OR keep the copy in `database/seeders/`.
4. Run:

```bash
php artisan migrate
php artisan db:seed --class=GovernmentSourcesSeeder
```

## Adapter meanings

- `rss`: RSS endpoint documented by the source's official RSS directory.
- `api`: API documentation exists; API key/approval is still required.
- `crawler_candidate`: official homepage identified, but notice-board URL/selectors must be configured after checking the live site.
- `api_candidate`: official API portal exists; register and configure API credentials.
- `manual_monitor`: reference site without a configured feed/API.
- `api_catalog`: discover datasets and register each dataset separately.

## Important safety defaults

- Only verified RSS records are enabled by default.
- Crawlers, API integrations and manual monitors are disabled until configured.
- Do not treat a press release or legislative proposal as an enacted legal amendment.
- Store `published_at`, `effective_at`, `collected_at`, original Korean content, source URL and content hash on each collected article.
- Keep original Korean text immutable. Store translations and AI summaries separately.
- Respect each site's terms, robots.txt, rate limits, copyright and API attribution requirements.
- Do not bypass logins, CAPTCHA, access controls or anti-bot protections.
- Work24 API requires account registration, approval and an issued key. Keep keys in `.env`, never in this JSON file.

## Suggested `.env` values

```dotenv
WORK24_API_KEY=
LAW_OPEN_API_KEY=
GOV_SOURCE_DEFAULT_TIMEOUT=15
GOV_SOURCE_USER_AGENT="YourAppName/1.0 (contact: admin@example.com)"
```

## Suggested next implementation

Build a `SourceFetchJob` that dispatches by `adapter`, then normalize results into a separate `collected_articles` table. Use a unique key such as `(source_id, external_id)` where available; otherwise use a canonical URL plus normalized content hash. Add retries with exponential backoff and retain fetch status/error logs.

## Verification notes (2026-12-28)

- MOEL official RSS directory lists the three configured feeds: notices, policy materials, and legislative/administrative notices.
- MOIS official RSS directory lists the three configured feeds: press releases, explanatory materials, and notices.
- Korea.net official RSS directory lists the policy and society feeds included here.
- Work24 official API documentation describes recruitment information APIs and requires authentication/approval.
- All other homepage records are intentionally marked as candidates or manual monitors until their current board URLs and crawling rules are verified.
- Korea.kr Policy Briefing RSS was intentionally excluded because its official notice says RSS service ended on 2026-07-01.

## Official documentation

- MOEL RSS: https://www.moel.go.kr/site/rss/rssList.do
- MOIS RSS: https://www.mois.go.kr/frt/sub/a08/rss/screen.do
- Korea.net RSS: https://www.korea.net/Others/Subscribe-to-Koreanet/RSS-Service
- Work24 API introduction: https://www.work24.go.kr/cm/e/a/0110/selectOpenApiIntro.do
- Work24 recruitment API: https://www.work24.go.kr/cm/e/a/0110/selectOpenApiSvcInfo.do?fullApiSvcId=000000000000000000000000000000%5E000000000000000000000000000001%5E000000000000000000000000000003
- National Law Information Center: https://www.law.go.kr/
