# Business Logic / Algorithm Comparison

BeMusic is a music platform, not a social network, so this comparison is about transferable *patterns*, not like-for-like feature parity.

## Feed / content distribution

- **Sngine** has an actual SNS newsfeed: pure fan-out-on-read (`includes/traits/posts.php` `get_posts()`/`newsfeed_sources_clause()`), inlining the viewer's entire friends/follows/pages/groups/events id arrays into a literal `IN(...)` clause on every request — cost scales unboundedly with the viewer's own connection-graph size. This is the single biggest scaling risk found across either codebase (`engineering/performance-analysis.md`).
- **BeMusic has no feed to compare** — it has curated "Channels" (editorial/algorithmic collections of tracks/albums/artists, optionally auto-synced from Spotify/Deezer) and per-user libraries, but no social activity feed. Its closest relative is the `Channel`/`channelables` polymorphic-collection pattern, which is a distribution/curation primitive, not a feed-ranking algorithm.

**Verdict**: neither system gives the independent platform a safe feed algorithm to copy. Sngine's fan-out-on-read must be replaced (hybrid fan-out, per `sns-feed-engine` skill and `engineering/algorithm-patterns.md`), and BeMusic offers nothing feed-specific to borrow. The Channel/polymorphic-collection pattern **is** reusable for "curated/featured content" surfaces within the new platform, just not for the core feed.

## Recommendations / "smart" features

- **Sngine**: capped friend-of-friend "People You May Know" — a heuristic, not ML.
- **BeMusic**: `RadioController`'s "radio"/recommendations feature is **confirmed not ML-based** — it proxies and caches Spotify's or Deezer's own "related tracks" API (2-day cache); a separate `GetSimilarArtists` is a plain shared-genre-count SQL query.

**Verdict**: both systems' "recommendation" features are honestly just heuristics or third-party API proxies, not in-house ML. This is useful context: the independent platform shouldn't assume either system's "recommendations" branding implies real recommendation-engine sophistication is needed at launch — a genre/graph-overlap heuristic or a cached third-party call is a legitimate v1, matching both reference systems' own actual scope.

## Social-graph-adjacent primitives

- **Sngine**: symmetric `friends` (mutual accept) + one-directional `followings` (auto-toggled on friend accept/decline, not on unfriend) + one-directional blocking (mutual-read).
- **BeMusic** has no friends/followers graph for users generally, but does have **Artist followers** (`Artist/ArtistFollowersController`) — a simple one-directional follow, and `Like`/`Repost` models that are the direct analogue of Sngine's reactions/shares, implemented via the generic polymorphic-pivot pattern described in `04-database-comparison.md`.

**Verdict**: Sngine is the only real reference for the *friends vs. follows* relationship-state-machine problem the SNS platform actually needs (see `social-graph` skill, already grounded in Sngine's functional behavior) — BeMusic's single-direction artist-follow is a much simpler case and doesn't inform the harder bidirectional-friendship design. BeMusic's Like/Repost polymorphic-pivot implementation *does* inform how reactions/shares should be modeled once the graph itself is designed.

## Ordered user collections

- **Sngine**: no clear equivalent surfaced in prior research (playlists aren't a core Sngine concept).
- **BeMusic**: `playlist_track.position` + a single bulk `UPDATE ... CASE WHEN track_id=x THEN position END` query (`PlaylistTracksOrderController`) for drag-reorder — generalizes directly to any ordered user-curated collection in the new platform (e.g. pinned posts, custom navigation, curated media galleries). Currently implemented via string-interpolated SQL rather than bound parameters — safe today only because inputs are pre-validated; **recommendation: use bound parameters when reimplementing**, don't carry the interpolation habit forward.

## "Verified creator" / upgrade flows

- **BeMusic's Backstage request flow** (`BackstageRequestController`, `BackstageRequest` model, `app/Services/Backstage`) — a user requests "artist" status via one typed request table + a JSON payload column, reviewed by an admin approve/deny action with role/claim side effects — is a clean, directly portable pattern for the independent platform's eventual "verified/creator account" or "business page" upgrade flow.
- **Sngine** has no close equivalent surfaced in prior research (its Pages/Groups model is closer to "create a new entity" than "upgrade your existing account").

## Engagement counters

- **BeMusic's `LogTrackPlay`** increments denormalized `plays` counters **outside any transaction** — the same ledger-drift risk class already flagged for money (`04-database-comparison.md`), just applied to an engagement counter instead of currency. **Recommendation**: any denormalized counter (like-count, play-count, view-count) in the new platform should be updated via an atomic increment within the same transaction as the event row it's derived from, or reconciled periodically — not a bare `+1` with no integrity guarantee.

## Self-update / plugin systems (Sngine-only; BeMusic has no equivalent)

- **Sngine's self-update pipeline** (RSA-signed manifests, resumable staged execution, crash-safe maintenance mode) and its **WordPress-style plugin hook registry** (`add_filter`/`add_action`/`do_action_safe`, licence-gated per slug) are both genuinely mature engineering with no BeMusic equivalent to compare against — BeMusic has no plugin/module system at all (`Core/Manifest` is just a PWA manifest builder; `Core/Install` is a self-update/license-check pipeline for CodeCanyon-style deployments, not a plugin loader). If the independent platform needs third-party extensibility, Sngine's hook-registry *concept* (not its licence-gating mechanics) is the only one of the two systems that models it well — but see `engineering/implementation-roadmap.md` for whether this is even needed given Laravel's own event/listener system already covers most of the same ground natively.
