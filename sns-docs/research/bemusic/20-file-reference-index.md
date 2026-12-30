# BeMusic Research — File Reference Index

Maps each researched source area to the finding doc(s) that cover it, and to the cross-system comparison file that contrasts it with Sngine.

| Source area | Finding doc(s) | Cross-system comparison |
|---|---|---|
| `bootstrap/app.php`, `common/foundation/src/Core/*` (Application, Bootstrap, Install, Manifest, Middleware, Policies, Rendering, Exceptions, Values, Contracts, Prerender, Demo) | `02-framework-architecture.md`, `03-application-lifecycle.md` | `cross-system-analysis/01-architecture-comparison.md`, `02-framework-comparison.md` |
| `routes/*.php`, middleware stack, `app/Providers/*` | `04-routing-and-middleware.md` | `02-framework-comparison.md` |
| `common/foundation/src/Auth/*` (Fortify, Sanctum, Socialite, Permissions, Roles) | `05-authentication-and-authorization.md` | `03-authentication-comparison.md` |
| `app/Http/Controllers/*`, `app/Services/*`, `app/Models/*`, `app/Policies/*` | `06-controller-service-model-flow.md` | `05-business-logic-comparison.md`, `09-reusable-patterns.md` |
| `bemusic/database/migrations/` (105 files), `common/foundation/database/migrations/` (147 files), all Eloquent models | `07-database-schema.md`, `08-database-relationships.md` | `04-database-comparison.md` |
| `resources/client/*` (React 19/React Router 7), `resources/views/*.blade.php`, `common/foundation` Storybook/shadcn components | `09-frontend-and-blade-architecture.md` | `02-framework-comparison.md` |
| `common/foundation/src/Websockets/*`, third-party integrations (Spotify/Deezer/Last.fm/YouTube/mux/geoip2) | `10-api-and-integration-architecture.md` | `06-feature-comparison.md` |
| `common/foundation/src/Billing/*`, `app/Console/Commands/*`, queue/job config | `11-events-queues-and-background-jobs.md` (incl. §5 Monetization/Billing) | `04-database-comparison.md` (money), `06-feature-comparison.md` (billing) |
| `common/foundation/src/Files/*`, `common/foundation/src/Images/*`, audio-streaming controllers | `12-media-and-storage-management.md` | `07-security-comparison.md`, `06-feature-comparison.md` |
| `common/foundation/src/Search/*`, `common/foundation/src/Notifications/*`, `common/foundation/src/Comments/*`, `common/foundation/src/Votes/*` | `12b-search-notifications-comments-votes.md` | `09-reusable-patterns.md` |
| Full codebase (app/ + foundation), security-focused pass | `13-security-analysis.md` | `07-security-comparison.md` |
| Full codebase, performance-focused pass | `14-performance-analysis.md` | `08-performance-comparison.md` |
| Full codebase, design-pattern evaluation | `15-design-patterns.md` | `09-reusable-patterns.md`, `10-anti-patterns.md` |
| Full codebase, `tests/`, TODO/FIXME scan | `16-code-quality-and-technical-debt.md` | `10-anti-patterns.md` |
| Synthesis across all of the above | `17-reusable-laravel-patterns.md` | `09-reusable-patterns.md` |
| `common/foundation/src/Core/Manifest`, `Core/Install`, extension points | `18-extension-and-customization-guide.md` | `06-feature-comparison.md` (plugin/extensibility row) |
| `composer.json` constraints, `rector.php`, migration `down()` audit | `19-upgrade-and-maintenance-guide.md` | — (informs `.claude/skills/deployment-devops/SKILL.md` and `database-migration-management` skill) |

## Research method note

Produced by 7 parallel read-only research agents (2026-12-29), each briefed on a bounded source scope, writing directly to these files and returning only a short summary to the orchestrating session — see `engineering/system-inventory.md`'s equivalent note for the Sngine research for the same method applied to that system.
