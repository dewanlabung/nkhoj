# Varient — Search, Newsletter & RSS Aggregation

Scope: full-text search, the email newsletter/subscriber system, and the RSS feed aggregator. Varient is licensed commercial software — described in prose with short citations only.

---

## A. Search — real MySQL full-text, correctly parameterized

**VERIFIED.** `PostModel::getSearchPostsPaginated()` (`app/Models/PostModel.php:187-193`):

```php
$search = removeForbiddenCharacters($q);
$escSearch = $this->db->escape($search);
return $this->builder->where("MATCH(title, summary, content) AGAINST({$escSearch} IN NATURAL LANGUAGE MODE)")
    ->limit(...)->get()->getResult();
```

backed by a real `FULLTEXT` index on `posts(title, summary, content)` (`install/sql/install_varient.sql`, confirmed in the `ALTER TABLE posts ... ADD FULLTEXT KEY idx_fulltext` statement). Two things worth noting:

- **Correctly defended against SQL injection** despite building a raw WHERE fragment with string interpolation — `$this->db->escape($escSearch)` quotes the value before it's spliced into the `AGAINST(...)` clause, and `removeForbiddenCharacters()` strips boolean-mode special characters first. This is the right way to do it if you must interpolate into a raw fragment (CI4's query builder has no first-class `MATCH ... AGAINST` helper), though a parameterized binding (`?` placeholder) would have been the safer idiom to reach for by default rather than manual escaping — worth flagging as "correct here, but this pattern needs the same care every time it's reused elsewhere in the codebase, since it's easy to get wrong by omission."
- **NATURAL LANGUAGE MODE**, not BOOLEAN MODE — no `+required -excluded "phrase"` operator support for end users, and no relevance-score exposure/sorting beyond MySQL's default. This is "good enough for a CMS," not a dedicated search engine's feature set (no typo tolerance, no synonym handling, no faceting). Reasonable for the product it's in; not something to hold up as an aspirational target.

## B. Newsletter / subscriber system

**VERIFIED.** `subscribers` (`id`, `email`, `token`, `created_at` — `install/sql/install_varient.sql`) is a flat double opt-out list: `NewsletterModel::addSubscriber($email)` / `unsubscribeEmail($email)` (`app/Models/NewsletterModel.php:16-90` approx.), with a per-subscriber `token` used for one-click unsubscribe links (`getSubscriberByToken($token)`) rather than requiring login. `sendEmail()` (line 108) is the broadcast-send entry point — not traced further into its batching/queue strategy (out of this file's budget), but worth flagging as a question if ever relevant: sending to a large subscriber list synchronously (no visible queue/job dispatch in the method list) risks request timeouts at scale; nkhoj, being Laravel, has `Mail::queue()`/jobs available by default and should prefer that if a newsletter feature is ever built, rather than mirroring a synchronous send loop.

- `newsletter_status`/`newsletter_popup`/`newsletter_image` (`general_settings`) control a sitewide popup subscribe prompt — a simple, common pattern, nothing distinctive.

## C. RSS — both directions (publish-out and aggregate-in)

**VERIFIED**, from the method list only (`app/Models/RssModel.php:16-145`, not traced line-by-line into the actual parsing logic — `app/Libraries/RssParser.php` exists and is presumably the parser used, confirmed to exist but not opened in this pass). Two distinct RSS features, easy to conflate from the vendor's feature list alone:

1. **Publishing the site's own posts as an RSS feed** — `general_settings.show_rss`/`rss_content_type`, and `users.show_rss_feeds` (a per-user opt-out of appearing in author-level feeds). Standard "every blog has an RSS output" feature.
2. **Aggregating external RSS feeds *into* the site as a content source** — `rss_feeds` table (`addFeed()`/`editFeed()`/`getFeedsCron()`/`getFeedsNotUpdated()`/`resetFeedsCronChecked()`/`setFeedCronChecked($feedId)`) is a genuinely different feature: an admin registers an external feed URL, and a cron job (`CronController.php`, confirmed to exist) periodically polls it and creates local `posts` rows from its items — explaining `posts.feed_id` (seen in the index list: `idx_feed_id` on `posts`) as the back-reference from an auto-imported post to the `rss_feeds` row that created it. The vendor's own docs note this "doesn't support full-text RSS" — i.e. it only ingests whatever summary/excerpt the source feed provides, not the full article body, which is the normal limitation of RSS aggregation (most feeds don't publish full content) rather than a bug in Varient's parser.

This aggregator is a genuinely distinctive feature with no nkhoj counterpart — see `19-gap-analysis-vs-nkhoj-blog.md` for whether it's worth prioritizing (short answer, previewed here: it's a content-sourcing/growth feature, not a "systematic/attractive" presentation feature, so it sits outside the scope the user actually asked about, but it's real and worth knowing exists).

## D. Cross-reference: zero foreign keys, confirmed definitively

**VERIFIED**, closing the loop on the earlier-flagged inconclusive grep result: a full read of `install/sql/install_varient.sql`'s `ALTER TABLE` section (every index-creation statement for all 44 tables) contains **no `CONSTRAINT ... FOREIGN KEY ... REFERENCES` clause anywhere** — every `ADD KEY`/`ADD PRIMARY KEY` is a plain index, never a foreign-key constraint. The earlier single grep match for `REFERENCES` (line ~1096) was confirmed to be the substring `references` inside the data literal `'Preferences'` (a language-settings label row), not an actual SQL keyword — a false positive, now resolved. **Varient has zero enforced foreign keys across all 44 tables**, joining Sngine (204 tables) and BeMusic (252 migrations) as the third independent commercial PHP product in this research set with this exact gap. This belongs primarily in the architecture/DB-relationships file of this research pass (the other half of this split); referenced here only because it was verified while reading this same schema dump for search/newsletter/RSS.
