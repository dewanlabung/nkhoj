# Government Information Intelligence: Architecture Assessment (Phase 1)

Status: assessment only. No application code, database or live data was changed.
Assessed on the `master` code of 2026-12-28.

## 1. Existing architecture

| Area | What exists |
|---|---|
| Framework | Laravel 11, PHP `^8.2` (live runs 8.4), MariaDB/MySQL, Blade, Alpine.js, Tailwind (prebuilt in `public/build`) |
| Layout | Modular monolith in `app/Domains/*`, shared code in `app/Core` and `app/Services`, old class names kept as shims in `app/Models` and `app/Http/Controllers` |
| Hosting | cPanel shared hosting with LiteSpeed. Deploy by pushing `master` |
| Jobs | `routes/console.php` runs the scheduler, including `queue:work --stop-when-empty` for the queues `blog,default`, `qna`, `support,account,notifications` |
| Roles | `users.role`: reader, author, editor, admin. Admin screens check the role inside controllers |
| Posts | `posts` with `status` draft, review, published, archived; `body` is a JSON list of blocks; `sources` JSON; tags; soft deletes |
| Taxonomy | `categories` (also used as Topics, with word and hashtag filing rules, including 14 "Life in Korea" topics), `tags` |
| Languages | `name_en` / `name_ne` on categories and tags. Posts have no language field. There is no Korean interface and no `lang/` folder |
| Notifications | `CreateNotification` job |
| Email | Settings in admin (SMTP, sendmail, Gmail API), branded layout `components/email-layout` |
| Newsletter | `newsletter_subscribers`, `newsletter_templates`, `email_campaigns`, `newsletter_deliveries`; `Services/Newsletter/Mailing` sends in batches from cron |
| AI | Three separate paths (see 3.3) |
| API | `routes/api.php` v1 with Sanctum; public reads show published posts |
| Frontend/admin | Shared sidebar layouts, `admin/shell/menu.blade.php` |

## 2. Reusable components

| Need | Reuse |
|---|---|
| Community post | `Domains/Blog/Models/Post` with `status`, `sources`, tags, category. No separate news-post table |
| Approval queue | Post status `review`, then `published` |
| Classification | Categories, Topic filing rules (`Services/Topics`), `Hashtags::findOrCreate` |
| Sanitising | `Support/SafeHtml` |
| Newsletter delivery | `Mailing`: batching, per-minute limit, delivery rows unique per campaign and address |
| AI providers | `Services/SpamGuard/AiProviderClient` (Gemini, OpenAI, Anthropic, DeepSeek, OpenRouter; keys entered in admin) |
| Scheduling | `routes/console.php` with its run monitoring |
| Settings | `SiteSettingsService` (server file, not in git) |

## 3. Missing capabilities and findings

### 3.1 Feed import
- `rss_feeds` and `/admin/rss-feeds` exist, but **import creates no posts**. It counts feed items and reports "Imported N posts". `auto_update` has nothing scheduled behind it.
- There is no source health, run log, duplicate detection, version history or crawler.

### 3.2 Publishing
- The admin and editor screens offer a **scheduled** post status that the `posts.status` column does not allow, so scheduled publishing needs a fix before this system relies on it.
- Publishing logic lives in controllers and `SavesPostContent` (which assumes a signed-in author). It needs a small shared publishing service that a job can call.

### 3.3 AI
- `Domains/Blog/Commands/GenerateAiPost` calls Gemini directly.
- `Services/AI/*` calls a gateway on `localhost:20128`, which shared hosting is unlikely to run.
- `Services/SpamGuard/AiProviderClient` supports several providers and is the best base. It needs a general "complete this prompt, return JSON" method.
- No translation storage, provider interface or AI run log.

### 3.4 Newsletter
- No language or category preference, and no confirmation step for new email subscribers.
- Members are included by default (`users.newsletter_enabled` defaults to true). That is opt-out, **not the consent this project requires**.
- Consumer Gmail limits daily recipients (about 500). A larger list needs a mail delivery service.

### 3.5 Tests
Baseline on a test database: 128 tests, 43 errors, all in older tests (`CommunicationSystemTest`, `tests/Unit/Core`) that reference classes and methods that no longer exist. New work must not add to this number.

## 4. Source registry review

Files are in `docs/government-source-registry/`. 23 records; the two uploaded `sources.json` copies are identical.

| Group | Count | Records | State |
|---|---|---|---|
| RSS | 8 | MOEL (3), MOIS (3), Korea.net (2) | Marked verified and enabled in the registry. **Not verified by us** |
| Official API | 2 | Work24 jobs, events | Need membership, approval and key |
| API to set up | 2 | law.go.kr, data.go.kr | Need registration and dataset choice |
| Crawler candidates | 9 | immigration.go.kr, HiKorea, Soci-Net, TOPIK, EPS-TOPIK, Family Center, Nonsan, Chungnam, Daejeon | No board URL or selectors yet |
| Manual | 2 | Visa portal, Danuri | Reference only |

Verification, from the live server on the owner's run of `curl` (the development environment cannot reach these sites):

| Feed | Result |
|---|---|
| MOEL notices (`/rss/notice.do`) | 200, `text/xml` |
| MOIS press releases (`ctxCd=1012`) | 200, `text/xml` |
| Korea.net policy news (`/rss/news/3`) | 200, `text/xml` |

This shows the three hosts answer. It does not yet show that the XML parses, how fresh the items are, or what the reuse terms and robots.txt allow. The other five RSS feeds are untested. All sources still start **disabled** until a source test on the live server has fetched and parsed them.

Exam sites, checked the same way (2026-12-28):

| Site | Home page | robots.txt | Decision |
|---|---|---|---|
| topik.go.kr | 200 | Returned a "Request Blocked" page | Manual monitoring; do not try to get round the block |
| kiiptest.org | 200 | None (404) | Candidate, after checking terms and that it is the official site |
| socinet.go.kr | 200 | Disallows `/search/` and `/bbs/` for Googlebot only | Candidate, after checking terms; keep to a low rate |

Changes needed before using the supplied files:
- Rename the migration so it sorts after the latest one (`2027_01_10_*`).
- The seeder must not overwrite admin edits or `enabled` on a second run, and must not reset `created_at`.
- Seed everything with publishing mode "manual review" and enabled off.

Coverage gaps: no source yet for public welfare or education beyond the above.

## 5. Risks

| Risk | Mitigation |
|---|---|
| Live cron stops, so nothing is collected or sent | A `schedule:run` entry exists (checked 2026-12-28); show the last scheduler run on the dashboard |
| Korean sites may block the host's network, or need JavaScript | Test from the live server first. No headless browser on shared hosting: such sources stay manual |
| Wrong legal or immigration information | CRITICAL/HIGH always need approval; original Korean text and official link always kept; dates shown only when found in the source |
| Instructions hidden in collected pages steering the AI | Content is data only; AI has no tools and returns a fixed JSON shape; fixed rules set the minimum risk level and AI can only raise it |
| SSRF and unsafe HTML from external content | One fetch service: https only, host allowlist per source, private addresses refused, redirects re-checked, size and time limits; `SafeHtml` on output |
| Copyright and reuse terms (KOGL types differ per item) | Publish our own summary and translation with a link, not full text or images, unless the item's licence allows it |
| Shared hosting limits | Small batches, one job per source, own `sources` queue, per-host delay |
| AI cost | Daily cap, one call per new or changed article, skip irrelevant items by keyword first |

## 6. Proposed design

```
information_sources ─< collected_articles ─< article_versions
                              │            ─< article_translations (ne, en; Korean stays on the article)
                              │            ── post_id (unique) ──> posts
                              └ collection_logs per run
newsletter_subscribers (+ language, categories, confirmed_at) -> email_campaigns -> newsletter_deliveries
```

- New module `app/Domains/GovInfo` (adapters, fetch service, processing jobs, admin, publishing).
- New tables: `information_sources`, `collected_articles`, `article_versions`, `article_translations`, `collection_logs`, `gov_activity_logs`.
- No new post, category, tag, user, campaign or delivery tables.
- `information_sources` replaces `rss_feeds`; existing feed rows are moved over and the old screen redirects.
- Duplicates: unique (source, external id); then canonical URL; then content hash of the normalised title and body. A changed hash creates a new version and flags the linked post for review. Nothing is overwritten.
- A post is created once: unique `post_id` and a row lock while publishing.
- Modes per source and per category: manual (default), automatic (only NORMAL/LOW from an approved source), newsletter only.
- Posts are written by a dedicated "Government updates" account and are identified by their link to a collected article.

## 7. Implementation plan

| # | Milestone | Delivers | Done when |
|---|---|---|---|
| 1 | Audit and plan | This document | Plan approved |
| 2 | Source registry | Tables, safe seeder, admin list/add/edit/enable, permissions, activity log | Sources editable; all disabled; tests pass |
| 3 | RSS and Atom | Safe fetch service, adapters, scheduled jobs, retries, deduplication, versions, "Test source" button | Verified feeds collect on the live server with no duplicates |
| 4 | API and crawler | API adapter (Work24, law.go.kr) when keys exist; crawler with per-source selectors and robots check | Each source verified one by one |
| 5 | AI processing | Provider interface, classification, risk rules, dates, ne/en translation, run log, daily cap | Failures leave the article for manual work |
| 6 | Review and publishing | Review screen, edit, preview, schedule, approve, reject, archive, update; scheduled status fixed | No article can publish twice |
| 7 | Newsletter | Opt-in with confirmation, language and category choice, weekly/monthly/urgent drafts, preview, retry | Only confirmed subscribers receive mail |
| 8 | Dashboard | Counts, filters, failures, health alerts | Matches the database |
| 9 | Hardening | Security review, load checks, deployment guide | Checklist complete |

Every milestone: tests with mocked HTTP, documentation update, regression run, report, and deploy only with the owner's approval. New modules also get v1 API reads for published content (project rule).

The other documents listed in the brief are written with the milestone that builds their subject.

## 8. Decisions needed from the owner

1. **Post languages.** Recommended: one post per announcement with Nepali then English sections, Korean kept on file and linked. Alternative: separate posts per language (more feed duplication).
2. **AI provider** and a daily budget. Recommended: the Gemini key already used for AI posts.
3. **Email delivery** for newsletters. Recommended: keep current mail for testing, choose a delivery service before real subscribers.
4. **First sources.** Recommended: the three MOEL feeds, once verified from the live server.

## 9. Architectural decisions

| Id | Decision | Reason |
|---|---|---|
| D1 | Extend `posts`; no news-post table | Keeps comments, tags, search, API and moderation working |
| D2 | One source registry replaces `rss_feeds` | Avoids two half-overlapping import systems |
| D3 | Rules set the minimum risk; AI only raises it | Safe against model error and injected text |
| D4 | Reuse the newsletter delivery pipeline | Already limits rate and prevents duplicate sends |
