# Anti-Patterns to Exclude (cross-system)

Things found in one or both reference systems that must NOT be carried into the independent platform, with the concrete evidence.

## Shared by both systems

1. **Zero enforced foreign keys.** Sngine: 204 tables, 0 FKs. BeMusic: 252 migrations, 0 FKs. This is not a framework limitation — Laravel makes `->foreign()->constrained()` trivial — it's a convention both vendors simply didn't adopt. Exclude unconditionally; use real FKs from migration #1.
2. **Denormalized counters/balances updated outside a transaction.** Sngine: 5 float balance columns on `users` with no transactional link to ledger rows. BeMusic: `LogTrackPlay`'s `plays` counter increment, and vote counters in the Votes module. Exclude; wrap every derived-counter update in the same transaction as the event that caused it.
3. **Trusting client-supplied metadata for security-relevant decisions.** Sngine: extension-only upload validation for non-image files. BeMusic: `FileUploadValidator` trusts client-supplied MIME type/filename. Exclude; content-sniff (magic bytes) before storage, always.
4. **Disabling TLS verification "just for this one integration."** Sngine: none specifically flagged this pass (unescaped shell_exec is the parallel finding). BeMusic: two independent call sites (`DownloadLocalTrackController`, `WebsocketProviderAPI::getClient()`) disable `verify_peer`. Exclude unconditionally — if a specific host's cert is genuinely problematic, fix the host or pin its cert, never disable verification globally.
5. **Near-absent automated test coverage.** Sngine: no obvious test harness in prior research. BeMusic: `tests/` contains only unmodified Laravel skeleton stubs. Exclude; the independent platform needs real unit/feature/security tests per the `testing-quality` skill from the first module onward, not retrofitted later.

## Sngine-specific, already documented in `engineering/technical-debt.md` and `engineering/security-audit.md`

6. Legacy MD5 password-verification fallback (`class-user.php:3519,3702`).
7. Global mutable state (`global $db/$system/$user/$smarty`) reachable from any function/trait.
8. Two parallel, differently-authenticated API surfaces with an unused version constant.
9. Dual realtime server implementations chosen via a `shell_exec`-spawned admin toggle.
10. Inconsistent `shell_exec` argument escaping across ffmpeg call sites (2 of 4 unescaped).
11. Admin dashboard showing hardcoded fake numbers when the monetization module is absent, visually indistinguishable from real data.

## BeMusic-specific, newly found this pass

12. **Dependency-inversion violation in the "generic" platform package.** `common/foundation/src` hard-imports the concrete product class `App\Models\User`/`App\Models\Channel` in 88 files (e.g. `Core/BaseController.php:5`, `Auth/Models/BaseUser.php:5`, `CommonServiceProvider.php:5-6`). A platform package that depends on its product's concrete classes isn't actually generic — it only appears reusable because this vendor controls both sides. Exclude this coupling direction; bind to an `Authenticatable`-style contract, never a concrete model.
13. **Route-level "authenticate if possible, never reject," with all real enforcement pushed into per-action authorize calls.** The entire `v1` API route group uses `optionalAuth:sanctum`. This already produced a live bug: `RepostController::toggle()` attempts `$this->middleware('auth')` *inside the action body* — a documented Laravel no-op — leaving that endpoint with no effective auth check. Exclude the "optional-auth-by-default" routing posture; make authentication deny-by-default at the route-group level, with authorization as a separate, additional layer.
14. **Hardcoded provider dispatch inside an Eloquent model.** `app/Models/Channel.php:161-170` selects a content source via a hardcoded `match` statement in the model itself, bypassing the very contract pattern the rest of the codebase otherwise uses for swappable infrastructure (billing/websocket/search). Exclude; route all swappable-provider decisions through the contract, even when "it's just one `match` statement" feels like it doesn't need one.
15. **Mass-assignment inconsistency within the same codebase.** `PlaylistController::update()` does `$playlist->fill($request->all())->save()` against `$guarded=[]`, while `TrackController`/`AlbumController` correctly allow-list. Exclude the inconsistency itself as a category: a correct pattern existing *somewhere* in a codebase provides no protection to the endpoints that don't use it — enforce the pattern as a lint rule or base-class contract, not tribal knowledge.
16. **Webhook signature verification that fails open.** Stripe webhook handling trusts an unsigned payload if the webhook secret isn't configured, rather than rejecting the request. Exclude; any signature/secret check must fail closed when its own configuration is missing.
17. **Storing a raw bearer token server-side.** `UserSession` persists the plaintext Sanctum token rather than a hash/identifier. Exclude; store only a hashed or opaque identifier for any credential the server must look up later.
18. **Synchronous third-party API calls and unconfirmed-queued search indexing inside the request cycle** (`AlbumLoader::load()`, Scout's default `queue=false`). Exclude; queue anything that calls an external service or re-indexes search data.
19. **Dual/overlapping representations of the same concept.** Foundation's permissions exist both as an inline JSON blob on roles *and* a normalized polymorphic grant table — two sources of truth. Exclude; one representation per concept.
20. **PK convention drift across a product's lifetime left unresolved** (`increments()` vs `id()` mixed across 252 migrations; soft deletes retrofitted onto only 2 of ~150+ tables years after creation). Exclude the drift itself — decide the convention once, apply it in every migration from day one, and if it must change, migrate everything at once rather than letting old and new conventions coexist indefinitely.

## Meta-lesson

Several of BeMusic's anti-patterns are "the correct pattern exists elsewhere in this same codebase, but wasn't applied here" (mass assignment, contract-based dispatch, FK usage via `foreignId()` without `->constrained()`). This is a stronger argument for automated enforcement (CI lint rules, base-class contracts, static analysis) in the independent platform than for any specific one-off fix — the risk isn't "nobody knew the right pattern," it's "the right pattern wasn't structurally enforced everywhere it applied."
