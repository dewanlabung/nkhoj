# Database design

## Built (Milestone 2)
`information_sources`: one row per source. Unique `key`; optional `category_id` → `categories`
(set to null if the category is removed); indexes on `category`, `enabled`, `priority`; soft deletes.

`gov_activity_logs`: `user_id`, `action`, `source_id`, `source_name`, `changes` (JSON of old and new), `created_at`.

Migration `2027_01_11_000000_create_information_sources_table` is reversible (drops both tables) and
changes no existing table.

## Built (Milestone 3)
`collected_articles` (unique `source_id` + `external_hash`, unique `post_id`), `article_versions`,
`collection_logs` (kept 60 days), and `consecutive_failures`, `etag`, `last_modified` on `information_sources`.

## Planned
`article_translations`, and three
columns on `newsletter_subscribers`. See the architecture assessment.
