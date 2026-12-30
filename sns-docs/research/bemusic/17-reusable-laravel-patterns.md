# BeMusic — Top Reusable Laravel Patterns for the Independent SNS Platform

This is a synthesis, not a restatement of files 15/16/18/19 — it picks the handful of concepts from the whole BeMusic codebase that are actually worth carrying into the new Laravel SNS, each with the concrete evidence it's based on and the caveat to apply when adapting it. Ranked roughly by expected value to the new platform.

## 1. Single-action "verb-phrase" Action/Service classes — ADOPT

The dominant, consistent shape across both `app/Services/*` and `common/foundation/src/*/Actions/*`: one class per business operation, named as an imperative (`DeleteTracks`, `CreateUser`, `CrupdateAlbum`), one public `execute()` method, constructor-injected dependencies, called from a thin controller via `app(ClassName::class)->execute(...)`. Verified in `app/Http/Controllers/TrackController.php` and `PlaylistController.php` (controllers stay 1-page long and contain zero persistence/business logic beyond trivial relation calls) and across `common/foundation/src/{Auth,Files,Workspaces}/Actions/*`.

**Why it's worth it:** it makes every unit of business logic independently unit-testable (constructor-inject fakes, call `execute()`, assert) without spinning up HTTP — directly serves `.claude/CLAUDE.md` operating rule 7 ("every important feature needs tests"), which BeMusic itself ironically does not exercise (file 16 §1). Adopt the pattern; don't inherit the untested state.

**Adaptation note:** pick **one** namespace convention project-wide and stick to it — BeMusic itself is inconsistent (`App\Services\*` with no suffix vs. `Common\*\Actions\*` with an explicit suffix, file 15 §A.1/16 §2). Recommend `App\Actions\<Domain>\<VerbNoun>` uniformly for the new SNS.

## 2. Contract-first Strategy pattern for swappable infrastructure — ADOPT, with the counter-example as a warning

`Common\Billing\Gateways\Contracts\CommonSubscriptionGatewayActions` (implemented by `Stripe`/`Paypal`) and `Common\Websockets\API\WebsocketProviderAPI` (implemented by `Ably`/`Pusher`/`Reverb`/`Null`) are clean examples of defining the contract first and letting config/container resolution choose the implementation. This is exactly the shape the new SNS's own swappable concerns need: payment gateway, websocket/broadcast driver, search driver, and — per `.claude/CLAUDE.md`'s existing skills — feed ranking strategy and media storage driver.

**The cautionary counterexample to learn from, not copy:** `app/Models/Channel.php:161-170` picks a content-source implementation via a hardcoded `match` statement inside the Eloquent model instead of through a contract — meaning every new content source requires editing that model directly (file 15 §A.4). The lesson for the new SNS: *any* time there's more than one implementation of the same concept (even just two), define the interface up front rather than deferring it "because there are only two cases right now" — BeMusic shows that the shortcut doesn't get revisited later.

## 3. Template-Method query/filter builder (`BaseQueryBuilder`) — ADOPT

`common/foundation/src/Database/QueryBuilder/BaseQueryBuilder.php` (abstract class; read in full) centralizes filter-parsing from request params, sortable/filterable-field allowlisting, pagination, and even multi-tenant/workspace scoping (`shouldScopeToWorkspace()`) as template methods, leaving only `abstract protected function applyFilter(Filter $filter)` for subclasses to implement per-model. This is a strong, genuinely reusable pattern for any Laravel admin/listing API endpoint — it's a lightweight alternative to a full repository layer (file 15 §A.2) that solves the actual recurring problem (index-endpoint filtering/sorting/pagination boilerplate) without the ceremony of a repository interface per model. The new SNS's feed/listing endpoints (`sns-feed-engine` skill scope), admin user/content management, and any "list X with filters" API should use this exact shape.

**Adaptation note:** keep the `abstract applyFilter()` extension point narrow and per-field (as BeMusic does), not a single giant `switch`, to avoid the `Channel.php`-style anti-pattern creeping back in at the filter level.

## 4. "Platform package + product package" split via base classes — ADOPT THE IDEA, FIX THE DIRECTION

BeMusic's `common/foundation` (platform-generic, shipped as a separate Composer PSR-4 root/git submodule per `.gitmodules`) + `app/` (product-specific, extends the foundation's base classes: `BaseModel`, `BaseController`, `BasePolicy`, `BaseBootstrapData`) is a legitimate, workable strategy for a company maintaining multiple products on one shared core — and is directly relevant if the new SNS ever needs to separate "platform concerns" (auth, permissions, billing, file storage, settings) from "SNS-specific concerns" (feed, social graph, posts).

**The flaw to fix, not inherit (file 16 §3):** the "platform" package reaches back into the "product" package by hard-importing concrete classes — `use App\Models\User;` appears in 88 files under `common/foundation/src`, including `Core/BaseController.php`, `Auth/Models/BaseUser.php`, and `CommonServiceProvider.php`. A truly product-agnostic core should depend on `Illuminate\Contracts\Auth\Authenticatable` (or a config-resolved model class) — never a hardcoded `App\Models\X` FQCN. If the new SNS platform adopts any core/product split, enforce one-way dependency (product → core only) with an automated check (e.g. a deptrac/PHPStan rule banning `App\*` imports inside the core namespace), something BeMusic visibly lacks.

## 5. Demo-mode and destructive-action gating via attributes — ADOPT

`#[BlockedOnDemoSite]` attribute on destructive controller actions (`TrackController.php:74,88,102`, `PlaylistController.php:111`) cleanly separates "this is a demo-site safety concern" from business logic, and is declarative/visible at the route-method level rather than buried in an `if` inside the method body. Worth adopting verbatim as a pattern for any "block this in demo/staging mode" or "require explicit confirmation" cross-cutting concern the new SNS needs (ties into `.claude/CLAUDE.md` rule 3, "never run destructive commands against production data" — an attribute-based guard is a good enforceable mechanism for that at the code level, independent of any manual-process safeguard).

## 6. Decimal columns for money — ADOPT (already project policy, and confirmed good practice here)

`common/foundation/database/migrations/2022_08_11_160401_create_prices_table.php` stores `amount` as `decimal('amount', 13, 2)`, not float/int-cents. Matches `.claude/CLAUDE.md`'s explicit rule. Confirmed as the one piece of BeMusic's money handling that's unambiguously right — but see file 16 §5: don't assume the rest of BeMusic's billing/ledger design is equally solid; `moneyphp/money` is used in exactly one narrow spot (Stripe amount formatting), not as a pervasive internal value object, and no dedicated ledger table was found. Take the decimal-column convention; don't assume a ledger pattern to copy — design that part independently per `engineering/security-audit.md`'s monetization-integrity concern.

## 7. Position-based, admin-editable navigation ("menu editor") — ADOPT THE CONCEPT, NOT THE STORAGE

Added 2026-12-29 after the user flagged this as one of BeMusic's best features. Verified: `common/foundation/resources/defaults/menu-editor-config.php` defines a fixed set of named navigation **positions** (`admin-sidebar`, `footer`, `footer-secondary`, `auth-dropdown`, `custom-page-navbar`, `account-settings-page`, `notifications-page`, `billing-page`/`checkout-page-navbar` when billing is enabled, etc.) — each an independently editable, ordered list of menu items, managed through a dedicated React admin screen (`common/foundation/resources/client/admin/settings/pages/menu-settings/menu-settings.tsx`, `admin/menus/menu-item-form.tsx`). Dynamic content sources plug in via an `itemsLoader` class per menu-item type (`Common\Pages\LoadCustomPageMenuItems`, `Common\Channels\LoadChannelMenuItems` — see `common/foundation/config/menus.php`), so a menu item can represent a static link, a custom page, or an auto-populated list of channels without special-casing the admin UI.

**Why it's worth it:** every nav surface in the app (header, footer, sidebar, dropdowns) is edited in one place without a code deploy, and new "item types" (e.g. a future Group or Event link) are added by registering a loader class, not by touching the menu UI. This is a genuinely reusable, general-purpose CMS primitive — not SNS-specific — and maps well onto nkhoj's own admin-controller-per-domain convention (it would live as its own small `Domains/Navigation` module).

**The flaw to fix, not inherit:** `Common\Core\Install\CreateDefaultMenus.php` stores the entire menu structure as **one JSON blob under the `settings` table** (keyed `'menus'`), not a normalized `menus`/`menu_items` table with real rows and FKs. That's consistent with BeMusic's broader zero-FK pattern (file 16 §4) and this project's own standing rule against it. Adopt the *concept* (named positions, ordered items, pluggable dynamic-item loaders, no-code admin editing) with a proper relational `menus`/`menu_items` schema (real FK from `menu_items.menu_id` to `menus.id`, a `position` integer column for ordering, a `type`+`payload` column pair or a polymorphic `linkable` relation for the dynamic-item case) instead of a settings-table JSON blob.

## 8. What NOT to carry over

- **Zero foreign-key constraints across all 252 migrations inspected** (file 16 §4) — directly contradicts this project's own stated database-discipline rule. Do not treat BeMusic's schema as a model for referential integrity.
- **Near-zero automated test coverage** (file 16 §1) — do not treat "it's in BeMusic" as license to skip tests on an equivalent new-platform feature.
- **Stale tooling config** (file 19) — `rector.php` still targets PHP 8.0/Laravel 9 rule sets while the app runs PHP 8.2+/Laravel 12; a reminder that adopting a tool once isn't the same as keeping its config current.
