# BeMusic — Search, Notifications, Comments & Votes

**Why this file exists (supplement note):** this file was not in the original 20-item BeMusic documentation list. It was created because this agent's assigned scope (Media/Storage, Search, Realtime, Notifications, Comments/Votes, Third-Party Integrations) spans two of the existing numbered doc slots (`10-api-and-integration-architecture.md` for realtime+integrations, `12-media-and-storage-management.md` for media) but has no home for Search (section B) and Notifications/Comments/Votes (section D) — so this file covers those two remaining sections rather than overloading an unrelated numbered file. BeMusic is licensed commercial software — described in prose with short illustrative snippets only, per `.claude/CLAUDE.md`.

---

## B. Search

### B.1 Pluggable Scout driver(s) — MySQL fulltext is the shipped default

**VERIFIED.** `composer.json` declares five possible search backends: `laravel/scout` (the abstraction), `algolia/algoliasearch-client-php`, `elasticsearch/elasticsearch` + `matchish/laravel-scout-elasticsearch`, `meilisearch/meilisearch-php`, and `teamtnt/laravel-scout-tntsearch-driver`. But the **shipped default** in `env.example` is:

```
SCOUT_DRIVER=mysql
```

`mysql` is not a Scout-maintained driver — it's custom, implemented in `common/foundation/src/Search/Drivers/Mysql/`:
- `MysqlSearchEngine.php` extends Scout's `Engine` base class but implements `update()`/`delete()`/`flush()`/`createIndex()`/`deleteIndex()` as **no-ops** — there is no separate index to maintain. Instead, `search()`/`paginate()`/`simplePaginate()` all delegate to `buildSearchQuery()`, which calls a `mysqlSearch($query)` method expected on the model itself (i.e., each searchable model defines its own MySQL `MATCH ... AGAINST`/`LIKE` query shape) and applies the Scout builder's `orders`/`limit`/`offset` on top of that Eloquent query. It also implements `PaginatesEloquentModelsUsingDatabase` so Scout's pagination just becomes a normal Eloquent paginate.
- `MysqlFullTextIndexer.php` — creates/updates the actual MySQL `FULLTEXT` index needed for `MATCH AGAINST` to work, driven by `config('scout.mysql.index-settings')` per model (keyed the same way Meilisearch index-settings are keyed — see B.2).
- `Drivers/Tnt/TNTSearchEngine.php` + `TNTSearchScoutServiceProvider.php` — a second self-hosted option (file-based SQLite full-text index via `teamtnt/laravel-scout-tntsearch-driver`), registered as its own service provider so it can be opted into without pulling in Algolia/Elasticsearch/Meilisearch infrastructure.
- `Search/ImportRecordsIntoScout.php` (`execute()`) is the actual driver-dispatch point used by the custom `scout:import`-equivalent flow: it inspects `config('scout.driver')` and, for `mysql`, calls `MysqlFullTextIndexer::createOrUpdateIndex($model)` per model **before** running Scout's own import command; for `meilisearch`, it instead pushes per-model `searchableAttributes`/`filterableAttributes`/`displayedAttributes` index settings via `EngineManager::engine('meilisearch')` (`configureMeilisearchIndices()`), then finally calls Laravel's standard `Artisan::call("scout:import ...")` for every driver (including mysql/tnt, where the import command itself is mostly a no-op since `update()` does nothing).
- `Search/Controllers/SearchSettingsController.php` and `Search/Controllers/NormalizedModelsController.php` (not fully read in this pass) expose admin-facing search configuration and a generic "normalized search results across model types" endpoint respectively — consistent with the `toNormalizedArray()` method seen on `Track`/`Comment` models (B.3) being the shared shape cross-model search results are flattened into.

- REUSABLE ENGINEERING CONCEPT: a from-scratch, zero-infrastructure "mysql" Scout driver that reuses standard Eloquent/MySQL fulltext indexing is a pragmatic default for a self-hosted platform that may not have Algolia/Elasticsearch/Meilisearch available in every deployment, while still allowing a drop-in upgrade to a dedicated search engine via one config value and zero application-code changes (because every model talks to Scout's `Builder`/`Searchable` trait, never to the engine directly).
- RECOMMENDATION: the new SNS platform should adopt the same tiered strategy — ship with a MySQL-fulltext (or Postgres `tsvector`, if Postgres is chosen — see `engineering/database-analysis.md` for the DB engine decision) default search driver requiring no extra infrastructure, with Meilisearch/Elasticsearch as an opt-in upgrade path for feed/post search at scale. This avoids forcing every self-hosted deployment of the new platform to run a separate search service on day one, while leaving a real scaling path.

### B.2 `Searchable` trait usage — which models opt in

**VERIFIED.** Confirmed via `use Searchable` grep across `app/Models/`: `Album`, `Artist`, `BackstageRequest`, `Genre`, `Lyric`, `Playlist`, `Tag`, `Track`. `Track` (`app/Models/Track.php:21`) is representative:

```php
class Track extends BaseModel {
    use OrdersByPopularity, HasFactory, Searchable, HasAttachedFileEntries;
    public function toSearchableArray(): array {
        return ['id'=>..., 'name'=>..., 'album'=>$this->album?->name,
                'spotify_id'=>..., 'artists'=>$this->artists->pluck('name'),
                'tags'=>$this->tags->pluck('display_name')];
    }
    protected function makeAllSearchableUsing($query) {
        return $query->with(['artists', 'album', 'tags']); // avoid N+1 during bulk (re)indexing
    }
}
```

`Comment` (`common/foundation/src/Comments/Comment.php`) also implements `toSearchableArray()`/`filterableFields()`/`sortableFields()` (used for the admin comment-moderation search/filter UI) even though it does **not** use the `Searchable` trait directly in the excerpt read — its search integration goes through the generic `Datasource`/`FiltersList` query-builder abstraction instead (see D.2), not Scout. This shows two parallel "searchable" conventions in the codebase: Scout's `Searchable` trait (full-text, swappable-engine) for catalog models, and a home-grown filter/sort/datasource layer for admin list views — worth keeping conceptually distinct when designing the new platform's own search (feed/post full-text) vs. filtering (admin moderation lists) needs.

- RECOMMENDATION: give the new platform's `Post`/`Comment`/`User` models the same `toSearchableArray()`/`filterableFields()`/`sortableFields()` convention from day one, even before a dedicated search engine is wired up — it costs nothing with the MySQL driver and makes the later upgrade to Meilisearch/Elasticsearch purely a config change (per B.1).

---

## D. Notifications & Social Primitives

### D.1 In-app notification delivery (database + broadcast + mail + push)

**VERIFIED.** `common/foundation/src/Notifications/` wraps Laravel's standard notification system with a per-user channel-preference layer:

- `GetsUserPreferredChannels.php` (a trait a concrete `Notification` class uses to implement `via()`) reads the notifiable user's `notificationSubscriptions` for that notification's `NOTIF_ID`, and maps a user-facing toggle set (`browser`/`email`/`mobile`/arbitrary channel name) to Laravel channel names: `browser` → `['database', 'broadcast']` (so it shows up both in the notification-bell list *and* pushes live over the one `App.User.{id}` broadcast channel — see C.2), `email` → `mail`, `mobile` → `NotificationChannels\Fcm\FcmChannel::class` (Firebase Cloud Messaging push). If `app.notif_subs_integrated` is off, it falls back to a fixed `['database', 'mail']` — i.e., per-notification-type channel preferences are an optional layer on top of a sane default.
- `SubscribeUserToNotifications.php` seeds a new user's `notificationSubscriptions` rows from a static config file (`resources/defaults/notification-settings.php`), defaulting every known notification type to every available channel enabled — this is the "what are the default notification settings for a brand-new account" bootstrap, run presumably at registration.
- `Notifications/Controllers/NotificationController.php` — standard list/mark-as-read/bulk-delete endpoints over `Auth::user()->notifications()` (Laravel's built-in `database` notifications table), nothing unusual; `markAsRead()` supports both a specific `ids[]` list and a `markAllAsUnread`-shaped bulk flag, returns the fresh `unreadCount` so the frontend can update a badge without a second round-trip.
- `Notifications/Controllers/NotificationSubscriptionsController.php` (not read line-by-line in this pass) is presumably the settings-UI counterpart to `SubscribeUserToNotifications` — where a user edits their per-type channel toggles.

- REUSABLE ENGINEERING CONCEPT: the `NOTIF_ID`-keyed, per-notification-type, per-channel opt-in/opt-out model (rather than one global "email notifications on/off" switch) is exactly the granularity an SNS platform's users expect (e.g., "notify me on likes via push, but comments via email only"), and the `GetsUserPreferredChannels` trait shape (one `via()` implementation shared by every notification class) is directly portable.
- RECOMMENDATION: adopt this trait-based channel-preference pattern for the new platform's notifications (likes, comments, follows, mentions, messages) from the start — retrofitting granular per-type preferences onto a shipped flat on/off switch is much more painful later.

### D.2 Comments — generic polymorphic attachment + materialized-path threading (the most reusable finding in this scope)

**VERIFIED.** `common/foundation/src/Comments/Comment.php` attaches to **any** model via a standard Eloquent `morphTo('commentable')` (backed by `commentable_id`/`commentable_type` columns) combined with a **materialized path** column (`path`, hidden from API output, exposed only as a derived `depth` attribute) for nested-reply threading:

```php
// Comment.php (abridged)
public function commentable(): MorphTo { return $this->morphTo(); }
public function scopeForCommentable(Builder $b, $commentable): Builder {
    return $b->where('commentable_id', $commentable->id)
             ->where('commentable_type', $commentable->getMorphClass());
}
public function getDepthAttribute(): int {
    return $this->path && $this->parent_id ? count(explode('/', $this->getRawOriginal('path'))) : 0;
}
```

Key supporting pieces:
- **Dynamic model resolution by string type.** Every comment/vote endpoint resolves the target model from a plain string (`commentable_type`/`model_type` request param) via a shared `modelTypeToNamespace()` helper (e.g. `CommentableController::index()`, `VoteController::store()`, `CommentReceivedReply::__construct()`) — so the *same* controller code attaches comments/votes to a `Track`, `Album`, `Artist`, `Playlist`, or (per other BeMusic modules outside this scope) anything else that registers a model-type string, with zero per-model controller duplication. This is the single most reusable concept in this agent's entire assigned scope.
- **Threading via path, not recursive queries.** `CrupdateComment::execute()` saves the comment first, then calls `$comment->generatePath()` (from `HandlesEntryPaths`, shared with the Files module's folder-path generation — i.e., BeMusic reuses one "materialized path" trait across two unrelated domains). `LoadChildComments::execute()` then loads *all* descendants of a page of root comments in **one query** using `path LIKE '<rootpath>%'` conditions OR'd together, then splices each child back in after its parent in application code — avoiding N+1 "load replies for each root comment separately" and avoiding a recursive CTE.
- **Soft "tombstone" deletion that preserves thread structure.** `CommentController::destroy()` checks `$comment->allChildren()->count() > 1`: if a comment has replies, it's marked `deleted = true` (content nulled out at read time in `PaginateModelComments`, but the row — and the thread structure under it — survives) rather than hard-deleted; only genuinely leaf comments are hard-deleted. This is exactly the "don't orphan a reply chain when the parent is removed" behavior a Reddit/HN-style comment system needs.
- **Vote-aware comment ranking combining newest + best**, see D.3.
- **Demo-site comment isolation**: `scopeForCommentable()` has a `config('app.demo')` branch that unions in a fixed set of `demo-$type` rows alongside real ones — a narrow, vendor-specific demo-site concern, **not** a pattern to carry forward, noted only so it isn't mistaken for a generic feature.

- POTENTIAL LIMITATION: `LoadChildComments::execute()` builds its `LIKE` clauses by **string-interpolating** the materialized path value directly into raw SQL (`"LIKE '$path%'"` then `whereRaw("path $paths")`, `LoadChildComments.php:16-27`) rather than using parameter bindings. The `$path` values originate from `$comment->getRawOriginal('path')` — i.e., a server-generated path (not raw user input) — so this is very unlikely to be directly exploitable as-is, but it is still an injection-shaped anti-pattern (string-built raw SQL) that should not be copied verbatim.
- RECOMMENDATION (must-adopt): build the new SNS platform's comments (and any other "attach X to any model" feature — reactions, bookmarks, reports) on this exact polymorphic + materialized-path pattern: `commentable_type`/`commentable_id` with real **composite index** (and, per `.claude/CLAUDE.md` rule 5, a real FK is *not* possible on a polymorphic relation across tables, so this must be compensated with strict application-layer validation that `commentable_type` only ever resolves to an allow-listed model class — never an arbitrary string the `modelTypeToNamespace()`-equivalent helper blindly maps). Rebuild `LoadChildComments`'s single-query descendant-loading idea but with bound parameters (e.g. `whereRaw('path LIKE ?', ["$path%"])` per branch, or `orWhere` closures with bound values) instead of interpolated SQL.
- RECOMMENDATION: keep the "mark-as-deleted-if-has-replies, hard-delete-if-leaf" tombstone rule — it is a genuinely good, non-obvious design decision that a naive first implementation would likely miss (and get support tickets about broken threads for).

### D.3 Votes — generic upvote/downvote + Wilson-score ranking (second most reusable finding)

**VERIFIED.** `common/foundation/src/Votes/` implements a model-agnostic up/down-vote primitive, used by `Comment` (via `OrdersByWeightedScore` trait) and presumably other votable models:

- `Vote.php` — a plain model (no `timestamps`) with a `user_id` **or** `user_ip` identity (`scopeWithCurrentUserVotes()` matches either), i.e., anonymous/guest voting is supported by IP alone when there's no authenticated user.
- `StoreVote::execute($model, $newVoteType, $userIp)` — toggle logic: find the current vote by this user/IP on `$model`, delete it (and decrement the corresponding denormalized counter column, e.g. `downvotes`) if one exists, then create the new vote row and increment the new counter **unless** the new vote type is identical to what was just removed (i.e., voting the same way twice removes the vote — a toggle, not a re-vote). Denormalized `upvotes`/`downvotes` integer columns on the host model are kept in sync via `increment()`/`decrement()`, not recomputed from the `votes` table on every read.
- `VoteController::store()` is the same `modelTypeToNamespace()`-driven generic endpoint pattern as comments (D.2) — one controller, any votable model type.
- `OrdersByWeightedScore` (`Votes/OrdersByWeightedScore.php`) adds a `orderByWeightedScore()` query scope computing a **Wilson score confidence interval** (the classic "Reddit best-comment sort" formula) directly in a raw SQL `SELECT` expression from the `upvotes`/`downvotes` columns:

```sql
(((upvotes + 1.9208) / (upvotes + downvotes)
   - 0.96 * SQRT((upvotes * downvotes) / (upvotes + downvotes) + 0.9604) / (upvotes + downvotes))
 / (1 + 3.8416 / (upvotes + downvotes))) AS weighted_score
```

`PaginateModelComments::execute()` composes this with recency (`orderBy('created_at','desc')->orderByWeightedScore()`) to rank root comments — newest-first as the primary sort with vote-quality as a tiebreak-ish secondary signal (the exact precedence depends on SQL's multi-column ORDER BY semantics, but both are present in the same query).

- REUSABLE ENGINEERING CONCEPT: this is a textbook, battle-tested ranking algorithm (Wilson score lower bound) implemented correctly and cheaply (one SQL expression, no extra table scan) — directly applicable to the new SNS platform's feed-engine ranking work (`sns-feed-engine` skill) for ranking posts/comments by vote quality, not just vote count (which naively favors old items with more total votes regardless of ratio).
- POTENTIAL LIMITATION: denormalized `upvotes`/`downvotes` counters updated via `increment()`/`decrement()` calls (not inside a DB transaction wrapping the `Vote` row write in the code shown) risk drifting from the true count under concurrent requests/retries/failures — the same category of integrity risk already flagged in `.claude/CLAUDE.md` for monetization ledgers, applied here to vote counts instead of money. Low stakes for a vote count, but worth fixing in the new platform's version (wrap the vote-row create/delete and the counter increment/decrement in a single DB transaction, or compute the count from the `votes` table directly when correctness matters more than read speed).
- RECOMMENDATION: port `StoreVote`'s toggle semantics and `OrdersByWeightedScore`'s Wilson-score scope essentially as-is (reimplemented independently, not copied) for the new platform's reactions/voting system, wrapped in a transaction per the limitation above, and reuse the same `model_type` + `model_id` generic-endpoint shape already recommended for comments in D.2.

---

*All findings above are traceable to the file:line references cited inline. No BeMusic source was modified; no large verbatim code blocks were reproduced.*
