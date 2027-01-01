# Varient — System Overview

## Identity

**Varient — News & Magazine Script**, by vendor "Codingest", sold on CodeCanyon as a purchase-code-gated commercial product (`https://codecanyon.net/item/varient-news-magazine-script/21035226`). Version in this workspace: **2.4.3**.

Same licensing category as Sngine and BeMusic already researched in this workspace: proprietary, purchase-code-gated. The same rule applies — research only, describe logic in our own words with file:line citations, never reproduce large verbatim code blocks or redistribute the source.

> **Path note:** the actual extracted application used for this research lives at `varient/` at the workspace root (`varient/app`, `varient/system`, `varient/install`), **not** `varient_v2.4.3/Upload` as originally pointed to — that folder's `Upload/` subdirectory is empty; `varient_v2.4.3/` holds only the vendor's raw zip contents (`documentation/` + an empty `Upload/`). `varient/` is a separately-extracted, fully populated copy of the same v2.4.3 product (confirmed via `varient/version.txt`), and is what every citation in this `sns-docs/research/varient/` subtree points into. The `.zip` siblings of both folders remain out of scope per this workspace's `CLAUDE.md`.

## What it is

A single-site news/magazine CMS with social-network-adjacent features bolted on: user accounts, following, comments, reactions, reading lists, a creator payout/reward system. It is CodeIgniter 4, not Laravel — relevant because nkhoj (this workspace's actual build target) is Laravel 11, so Varient is purely an *ideas* reference, not a code-porting source (CI4's Model/Controller/Entity shapes don't map 1:1 onto Eloquent anyway).

## Role model

Four roles, defined in the `roles` table (`varient/install/sql/install_varient.sql:1777`) and seeded with three rows (`:1789`):

| role_id | name | permissions (CSV) | notes |
|---|---|---|---|
| 1 | Super Admin | — | `is_super_admin = 1`, bypasses every permission check |
| 2 | Author | `add_post,admin_panel` | can reach `/admin` and create posts, nothing else by default |
| 3 | Member | *(empty)* | default role for self-registered users; no admin access |

A fourth role, "Moderator", exists conceptually in the vendor's own feature list (`varient/documentation/index.html:216`: *"Membership System with 4 Roles (Admin, Moderator, Author, User)"*) but is **not** one of the three seeded rows — it's created ad hoc by a Super Admin assigning a custom `permissions` CSV to a new role row, not a fixed role_id the code branches on. Authorization is fully data-driven (see `05-authentication-and-authorization.md`), not a hardcoded 4-way switch.

## Tech stack

- **Framework:** CodeIgniter 4 (confirmed via `varient/system/CodeIgniter.php`, `app/Config/*` CI4-shaped config classes).
- **DB:** MySQL/MariaDB, InnoDB, `utf8mb4` — 43 tables (`07-database-schema.md`), **zero `FOREIGN KEY` constraints** (`08-database-relationships.md`) — the same pattern this workspace already found in both Sngine (204 tables) and BeMusic (252 migrations); now confirmed a third time.
- **Frontend:** server-rendered CI4 Views + Bootstrap (per vendor docs), no SPA.
- **Sessions:** database-backed (`ci_sessions` table), 7-day expiry (`app/Config/Session.php:43`).
- **Integrations:** Facebook/Google/VKontakte OAuth login, AWS S3 (optional media storage), reCAPTCHA, an OpenAI-backed "AI Content Generator" (`app/Config/AIWriter.php`), a Google Indexing API push on publish, an RSS aggregator with a cron-driven auto-import.

## Feature surface relevant to "attractive, systematic blog posts" (the user's stated pain point)

- **Post *formats*, not just a generic post type** — Article, Gallery, Sorted List, Table of Contents, Trivia Quiz, Personality Quiz, Recipe, Audio, Video, plus a standalone Poll — one `posts` row with a `post_type` discriminator, each format backed by its own satellite table(s) (`07`/`15`).
- Scheduled / pending / draft post states, bulk CSV import, per-post SEO fields, Google Indexing API auto-submission.
- Sidebar **widgets** (popular/recommended/random-slider posts, tags cloud, voting poll), each independently orderable and scoped to "all pages" or one category.
- **Reading list** (save-for-later), **emoji reactions** (like/dislike/love/funny/angry/sad/wow), threaded + guest comments, follow/unfollow.
- Creator **reward system**: per-pageview payout accrual into a `balance` column (see `16-code-quality-and-technical-debt.md` for the integrity concerns this raises — same "balance column, no ledger" theme already flagged for Sngine/BeMusic in `engineering/security-audit.md`).

See `20-file-reference-index.md` for the concrete files behind every claim above.
