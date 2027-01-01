# Cross-System Architecture Comparison: Sngine v5.1 vs. Laravel BeMusic

Synthesized from `sns-docs/` (Sngine, verified 2026-12-29 — see `sns-docs/research/sngine-documentation-verification-report.md`) and `sns-docs/research/bemusic/` (BeMusic, 7-agent parallel research pass, 2026-12-29). Both are licensed commercial CodeCanyon products; findings here are descriptions of architecture, not reproductions of source.

## High-level shape

| Dimension | Sngine v5.1 | Laravel BeMusic |
|---|---|---|
| Language/framework | PHP 8.2+, **no framework** — flat procedural files + Smarty 5 | PHP 8.2+, **Laravel 12** |
| Structural unit | ~45 root `*.php` files, each both controller and view-assembler via `switch($_GET['view'])` | Laravel routes → thin Controllers → Services/Actions → Eloquent models |
| Shared state | `global $db/$system/$smarty/$user` reachable everywhere | Dependency injection via the container; one `User` model, no global mutable state object |
| Business logic location | ~55 PHP traits composed onto one 6,326-line `User` god-object (`includes/class-user.php`) | `app/Services/*` (product-specific) + `common/foundation/src/*/Actions` (platform-generic), one verb-phrase class per operation |
| "Platform vs. product" split | None — Sngine is one monolith; the licensed monetization module is the only thing structurally separated (absent-by-default stub traits) | Explicit two-package split: `bemusic/app` (music-product-specific) depends on `bemusic/common/foundation` (a git-submodule "platform core" reused across the vendor's product line) |
| Frontend | Smarty 5 server-rendered templates, 3 themes (nova/caelus/terminal — only `nova` verified present) | React 19 + React Router 7, client-side SPA, Vite-built, **no SSR/Inertia** — a Blade shell embeds a JSON bootstrap payload and mounts React |
| API surface | **Two parallel, differently-authenticated APIs** (`apis/php/` HMAC+JWT vs. `api.php`/`developers.php` app_id/secret), `API_VER` constant unused | **One** `v1`-prefixed API, OpenAPI-documented via `dedoc/scramble`, typed TS client generated via `orval` |
| Realtime | Dual implementations (PHP Workerman vs. Node socket.js), admin picks one via `shell_exec`-spawned daemon | Pluggable broadcast driver (Pusher/Ably/Reverb/Null) behind one `WebsocketProviderAPI` contract — but only one private per-user channel actually wired (no presence/chat channels yet) |

## The core architectural verdict

Sngine is a **mature procedural application that never adopted a framework's structuring discipline** — its ~55-trait `User` composition is Sngine's own attempt to manage the complexity a framework would normally absorb, and it only partially succeeds (see `sns-docs/research/bemusic/16-code-quality-and-technical-debt.md` and `engineering/technical-debt.md` for both sides' god-object problems). BeMusic is a **conventional, fairly well-organized Laravel application with a genuine platform/product package split** — but that split's dependency direction is inverted (see `09-anti-patterns.md`), and several of BeMusic's own foundational choices (no DB-level FKs, near-zero test coverage) are **exactly the same category of risk** found in Sngine, just at a different layer. BeMusic is the right starting *shape* (Laravel, services, one API, one realtime abstraction) but is not a risk-free foundation to adopt wholesale — see `11-unified-architecture-proposal.md`.

## What to take from each (summary — detail in subsequent files)

- **From BeMusic**: the service/action-class organization, the platform-package/product-package split *concept* (fix its DIP violation), the generic polymorphic pivot pattern for likes/comments/votes/tags, the contract-first Strategy pattern for swappable infrastructure (billing gateways, websocket providers, search drivers), Fortify+Sanctum auth composition, OpenAPI-from-code.
- **From Sngine**: functional/business-logic reference only — the newsfeed fan-out-on-read algorithm (as a pattern to improve on, not copy), the friends/follows/block state machine, the self-update pipeline's resumability/crash-safety qualities, the WordPress-style plugin hook registry concept, the stories 24h-expiry+cron design.
- **From neither**: a schema with real foreign keys, meaningful automated test coverage, and a transactionally-safe money/counter ledger — both reference systems get all three wrong in different ways.
