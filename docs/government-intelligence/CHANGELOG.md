# Changelog

## Nepali drafts (part of Milestones 5 and 6)
- Write Nepali post button, optional automatic drafting per source, daily limit, one post per notice.

## Milestone 3: RSS and Atom collection
- Guarded fetcher, feed reader, duplicate detection, versions, run logs; `gov:collect` every five minutes.
- Test and Collect now buttons; Collected notices screen.
- The old RSS feeds screen redirects here; its saved feeds are copied over, switched off. The `rss_feeds` table is kept.

## Milestone 2: source registry
- Tables `information_sources` and `gov_activity_logs`; starter list of 23 sources, all switched off.
- Admin screens to list, filter, add, edit, switch and delete sources, with recent changes.
- `GET /api/v1/gov-sources`.
- 7 tests in `tests/Feature/GovSourceTest.php`.

## Milestone 1: assessment
- Architecture assessment and the supplied source registry added under `docs/`.
