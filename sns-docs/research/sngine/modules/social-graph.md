# Sngine v5.1 — Social Graph Engine (Friends, Followings, Blocking)

Scope: `sngine/sngine` only. Verified against source; no vendor code reproduced verbatim — logic is described as pseudocode/prose with `file:line` pointers for re-verification.

Primary files:
- `includes/class-user.php` — relationship state machine (`connect()` / `connect_run()`), id lookups, `connection()` UI-state resolver, mutual friends, "new people" suggestions.
- `includes/traits/tools.php` — admin-seeded "auto connect" onboarding (not an algorithmic suggestion engine).
- `includes/functions-cache.php` — Redis-backed `relations_cache_get()` used to cache the id lists below.
- `includes/traits/chat.php` — `get_contacts()`, the sidebar/chat contact list sourced from the graph.

---

## 1. Data model (as verified from queries, not from a schema file — no `.sql` ships in this folder)

| Table | Verified shape | Directionality |
|---|---|---|
| `friends` | `id` (PK, autoincrement — used as a cursor), `user_one_id`, `user_two_id`, `status` | Symmetric relationship stored as **one row**, oriented by who sent the request |
| `followings` | `user_id`, `following_id`, `time` | One-directional: `user_id` follows `following_id` |
| `users_blocks` | `user_id`, `blocked_id` | Stored one-directional, but *read* as mutual (see §3) |
| `users_top_friends` | `user_id`, `friend_id` | One-directional "favorite" marker, requires an existing accepted friendship |
| `users_pokes` | `user_id`, `poked_id` | One-directional, privacy-gated, single occurrence (no repeat pokes) |
| `auto_connect` | `type` (`friend`\|`follow`\|`like`\|`join`), `country_id`, `nodes_ids` (JSON) | Admin-authored onboarding seed list, not a graph table |

`friends.status` values (confirmed from `connect_run`, `includes/class-user.php:2246-2334`):
- `0` = pending request (`user_one_id` → `user_two_id`)
- `1` = accepted (mutual friendship)
- `-1` = declined, **only if** `system['disable_declined_friendrequest']` is enabled; otherwise a decline **deletes** the row (`includes/class-user.php:2259-2272`). A declined (`-1`) row blocks a fresh request from either side being distinguished as "new" in the UI (`friendship_declined()`, `includes/class-user.php:3177-3188`) but does not appear to be read by `connect_run('friend-add')`'s duplicate check, which matches on "any row exists between the two" regardless of status (`includes/class-user.php:2279-2282`) — so a `-1` row permanently blocks re-requesting unless removed by an admin/job. This is a real edge case worth deciding explicitly in the Laravel port (see Finding F1 below).

---

## 2. Friend request lifecycle

State machine, driven entirely through `User::connect($do, $id)` → `connect_run()` (`includes/class-user.php:2136-2149`, `2176-2334`). Dispatch is a single `switch` over a verb string — there is no separate command object per action.

```
no relation
   │  friend-add (A→B)                         [class-user.php:2274-2308]
   ▼
pending (status=0, user_one=A, user_two=B)
   │                                   │
   │ B: friend-accept                  │ B: friend-decline        │ A: friend-cancel
   │ [2246-2257]                      │ [2259-2272]               │ [2310-2323]
   ▼                                   ▼                            ▼
accepted (status=1)              status=-1 OR row deleted      row deleted
   │                              (declined)
   │ either side: friend-remove
   │ [2325-2334]
   ▼
no relation (row deleted, top-friend mark cleared)
```

Side effects baked into the transitions (important for an independent re-implementation — these are business rules, not incidental):
- **`friend-add`**: blocked-check first; duplicate-relation check is "any row exists in either direction, any status" (see F1); optional `max_friends` cap enforced on *both* the requester and the target (checked against `status = 1` rows only) — `includes/class-user.php:2283-2298`. Increments the target's `user_live_requests_counter` (a denormalized counter on `users`, not a live `COUNT(*)`). Sends a `friend_add` notification. **Auto-follows the target** (`_follow($id)`, `includes/class-user.php:3399-3416`) — i.e. sending a friend request immediately subscribes the sender to the target's public-privacy posts even before acceptance.
- **`friend-accept`**: flips `status` to `1`; notifies; **auto-follows the requester back** — so after mutual acceptance, *both* directions exist in `followings` only if both sides independently triggered a follow (sender on add, accepter on accept). A friendship therefore does not guarantee a `followings` row for both users unless both of these code paths ran, which is normally true for the happy path but can drift (e.g. an admin force-created friendship via `auto_friend()`, `includes/traits/tools.php:286-339`, inserts both tables directly and explicitly, confirming the intended invariant: **friends ⇒ both directions also recorded in `followings`**).
- **`friend-decline` / `friend-cancel`**: calls `_unfollow($id)`, undoing the implicit auto-follow from the add step.
- **`friend-remove`** (unfriend): deletes the `friends` row (both orientations in one `DELETE ... OR ...`) and removes any `users_top_friends` rows between the pair, but **does not call `_unfollow()`**. This is a real asymmetry: unfriending two mutual friends leaves both `followings` rows intact unless the user separately unfollows. (`includes/class-user.php:2325-2334`.)
- **`max_friends` enforcement is an `exit()`, not an exception**: the limit check calls `modal("MESSAGE", ...)` (`includes/class-user.php:2292`, `2297`), which resolves to `return_json()` → `exit()` (`includes/functions-design.php:19-27`, `includes/functions.php:2785-2789`). The guard works (it does halt before the `INSERT`), but it does so by terminating the HTTP response from inside a domain method — a transport-layer concern leaking into business logic. Flagged as an anti-pattern to avoid in the Laravel port (throw a domain exception instead; let the controller/HTTP layer decide how to respond).

## 3. Following (one-directional)

Independent table, independent lifecycle: `_follow()` / `_unfollow()` (`includes/class-user.php:3399-3438`). Idempotent (checks existence before insert/delete), fires a `follow` notification, and awards/reverses "points" via `points_balance()`. Not privacy-gated on its own — anyone (not blocked) can follow anyone; what following unlocks is downstream, in post-privacy checks (`check_privacy()`, §4).

`connection($user_id, $friendship = true)` (`includes/class-user.php:3009-3058`) is the single function the UI calls to decide which button/label to show, resolving to one of: `me`, `add`, `request`, `cancel`, `remove`, `declined` (friendship mode) or `me`, `follow`, `unfollow` (follow mode). It is a pure read, re-derived on every call from the id-list caches below — not a stored "relationship status" column.

## 4. Blocking semantics

- Stored one-directional (`users_blocks.user_id` blocked `blocked_id`), but **read as mutual**: `blocks_ids()` unions both `WHERE user_id = me` and `WHERE blocked_id = me` (`includes/class-user.php:3104-3119`), and `blocked()` consults that list in either direction (`includes/class-user.php:3084-3096`). So either party blocking the other hides content from both.
- `blocked()` is bypassed entirely for admins/moderators (`user_group < 3`) — blocks never hide content from site staff (`includes/class-user.php:3087-3090`).
- Blocking a user (`connect_run('block', ...)`, `includes/class-user.php:2201-2220`) cascades: removes any `friends` row, unfollows in both directions (deletes the viewer's `followings` row *and* directly deletes the target's `followings` row pointing at the viewer — the only place in the codebase that mutates the *other* user's row directly rather than going through `_follow`/`_unfollow`), inserts the block, and removes any dating match if the dating module is enabled.
- `unblock` only deletes the block row — it does **not** restore the prior friendship/follow state. Users must re-request/re-follow.
- What blocking hides: post visibility (`_check_post()`, `includes/traits/posts.php:2068-2071`, returns `false` outright if either side blocked the other), and it is layered into `get_posts()`'s `newsfeed_sources_clause()` indirectly through the friends/followings id lists it consumes (a blocked user is never in `friends_ids()`/`followings_ids()` because blocking force-removes those rows).
- Blocking is **not** consulted when computing `get_new_people()` suggestions beyond the final per-row filter (`includes/class-user.php:1899-1903` checks `blocked()` on each candidate after the candidate pool is built) — so a blocked user can still occupy a slot in the candidate pool before being dropped, a minor inefficiency at scale.

## 5. Privacy interplay (how the graph gates content)

`check_privacy($privacy, $author_id)` (`includes/traits/posts.php:2450-2477`) is the single gate used for posts *and* reused for profile sections (work/location/education in `get_user_card_details()`, `includes/class-user.php:1758-1769`):
- `public` → always visible.
- `friends` → visible if admin/moderator, if viewer is the author, or if `friendship_approved($author_id)` is true.
- `me` → never passes this check (only the author/admin bypass it elsewhere).

**Important subtlety**: `friendship_approved($user_id)` (`includes/class-user.php:3128-3138`) does **not** always mean "accepted friends." It is config-dependent:
```
if system.friends_enabled:
    return user_id in friends_ids()          # true bidirectional friendship
else:
    return user_id in followings_ids()        # viewer follows user_id — one-directional!
```
So on an install with the friends feature disabled, a post marked `privacy = friends` is actually gated by "does the viewer follow the author," not by any reciprocal relationship. This is a deliberate feature-flag fallback, not a bug, but it means the privacy label `friends` is semantically overloaded across configurations — worth naming distinctly in an independent design (e.g. separate `FRIENDS_ONLY` vs `FOLLOWED_ONLY` privacy levels rather than one flag-dependent level).

`profile_locked()` (`includes/class-user.php:3148-3168`) is a separate, friends-only gate (only meaningful when both `profile_lock_enabled` and `friends_enabled` are on) that hides a profile's content entirely from non-friends regardless of per-post privacy.

## 6. Mutual friends

- `get_mutual_friends_count($id)` / `get_mutual_friends($id)` (`includes/class-user.php:1688-1721`): plain `array_intersect()` of the viewer's `friends_ids()` and the target's `get_friends_ids()` (the latter is **not** cached — it's a fresh query per call, `includes/class-user.php:674-700`). Pagination of the intersected id list is cursor-based (`user_id DESC`), but the intersect itself is computed fully in PHP memory every time — O(min(|A|,|B|)) for the intersect plus two O(|friends|) queries, acceptable at normal friend-count scale but not indexed/short-circuited for very high friend counts (see algorithm-patterns.md).
- `get_mutual_friends_preview()` (`includes/class-user.php:1783-1800`) and its batch form `preload_people_cards()` (`includes/class-user.php:848-904`) do the same intersect but batch it across many target users in one query (one `UNION` query fetching every candidate's friends, grouped in PHP) — this is the N+1-avoidance pattern used throughout the newsfeed/people pages.

## 7. "People You May Know" (`get_new_people`, `includes/class-user.php:1810-1912`)

Not a background job / precomputed table — it is a request-time, tiered candidate builder:
1. Exclude existing friends, followings, incoming/outgoing friend requests, the viewer, user id `1` (reserved), banned/spammer/incognito/suggestion-opted-out accounts.
2. **If `random` mode and the viewer has friends**: sample up to 30 of the viewer's own friends, pull up to 1500 of *their* friends from each side of the `friends` table (`UNION ALL ... LIMIT 1500` each), tally occurrence counts in PHP (a crude "number of mutual friends" proxy), keep the top 200 by count (random tie-break via `shuffle()` before a stable `usort()`), then take the configured page size from that ranked list.
3. Fill any remaining slots from, in priority order: nearby users by geolocation (if enabled) → `sample_ids()` random sampling over the `users` table (pivot-based reservoir-style sampling, see algorithm-patterns.md) → newest-accounts-first cursor query as the non-random fallback.
4. Per-row `blocked()` filter is applied last, after the pool is already built.

This is a legitimate, if unweighted, mutual-friend-count heuristic — not a trained/ML ranking. It has no concept of interaction recency, profile similarity, or negative feedback ("hide this suggestion" only removes via `user_suggestions_hidden`, an all-or-nothing opt-out, not a per-suggestion dismiss with memory).

## 8. "Auto Connect" (admin onboarding, not a suggestion engine)

`auto_friend()` / `auto_follow()` / `auto_like()` / `auto_join()` (`includes/traits/tools.php:279-515`) run at signup. An admin pre-configures, per country (or a global default), a fixed JSON list of user/page/group ids (`admin.php:4476-4482`, `includes/ajax/admin/tools.php:180-194`, stored via `add_custom_auto_connect()`, `includes/traits/tools.php:519-564`). On signup the new user is force-friended (status inserted directly as `1`, bypassing the request lifecycle) and/or force-followed to that fixed list, purely to avoid a brand-new account seeing an empty feed. This has nothing to do with graph-based recommendation and should not be confused with §7 — it is static admin content seeding.

## 9. Top friends / favorites

`users_top_friends` requires an existing accepted friendship (`friendship_approved()` check in `connect_run('favorite', ...)`, `includes/class-user.php:2227-2239`) and is cleared automatically when that friendship ends (`friend-remove`, `includes/class-user.php:2333`). Purely a UI/sorting affordance (used to bias ordering in some contact pickers); it carries no feed-visibility weight in `get_posts()`.

## 10. Caching of the graph

All of the hot id-list getters (`friends_ids()`, `followings_ids()`, `friend_requests_ids()`, `friend_requests_sent_ids()`, `blocks_ids()`) go through `relations_cache_get($user_id, $list, $builder)` (`includes/functions-cache.php:563-608`), which is a Redis hash per user (`relations:<user_id>:<epoch>:<version>`), TTL 3600s, invalidated surgically via `relations_cache_forget($user_id, $other_id)` (bumps a per-user version counter, `includes/functions-cache.php:611-632`) every time `connect()` finishes a graph-mutating verb (`includes/class-user.php:2142-2144`), or globally via `relations_cache_reset()` (bumps a global epoch — used for structural changes). If Redis is disabled or down, `relations_cache_get()` transparently falls back to running `$builder()` directly (`includes/functions-cache.php:574-575`), so correctness never depends on Redis being up — only latency does, with a 15-second circuit breaker (`redis_fail()`, `includes/functions-cache.php:382-388`) to stop hammering a down Redis instance.

## 11. Findings for the Laravel port

- **F1 (data integrity gap)**: `friend-add`'s "any existing row blocks a new request" check does not special-case `status = -1` rows, so a declined request can permanently block re-requesting with no UI path to clear it other than an admin/DB fix. Decide explicitly in the Laravel model: either expire/soft-delete declines after N days, or add an explicit re-request affordance.
- **F2 (asymmetric invariant)**: `friend-remove` not unfollowing is an intentional product decision (people can stay "followed" after unfriending) — preserve this as an explicit design choice, not an oversight, if replicated; otherwise decide to unify friends+follow into one concept.
- **F3 (transport leakage)**: domain methods calling `exit()`/emitting HTTP JSON directly (max-friends cap) should become exceptions in the Laravel port; let controllers/Form Requests map exceptions to responses.
- **F4 (privacy ambiguity)**: the `friends`-privacy level's meaning changes with a feature flag (`friends_enabled`). An independent design should make "friends-only" and "followed-only" distinct, explicit audience types rather than one label with config-dependent semantics.
- **F5 (suggestion quality)**: "People You May Know" has no per-suggestion dismissal memory and does no weighting beyond raw mutual-friend counts; a Laravel version could use a proper graph-weighted score (e.g. Adamic-Adar over mutual friends, recency-weighted) computed by a scheduled job into a dedicated `suggested_connections` table rather than at request time.
