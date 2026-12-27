# NKHOJ app API (v1)

Base: `https://<site>/api/v1/`. Send `Accept: application/json`. Sign in with
`POST auth/token` (`email`, `password`, `device_name`) and send
`Authorization: Bearer <token>`. Writing needs a token with `write` access (the default).

Lists return `{data: [...], meta: {current_page, last_page, per_page, total}}`,
single items `{data: {...}}`, errors `{message, errors?}`.

## Accounts
`POST auth/register`, `POST auth/token`, `DELETE auth/token`, `GET auth/me`,
`POST auth/forgot-password` (`login`), `GET|PATCH account/me`, `PATCH account/password`, `POST account/avatar`

Registration follows the site's sign-up rules (403 with `error` when refused). When email
confirmation is required, `auth/register` returns `verification_required` and no token, and
`auth/token` answers 403 until the address is confirmed.

## Public reading
`posts`, `posts/{slug}`, `categories`, `events`, `events/{slug}`, `recipes`, `recipes/{slug}`,
`questions`, `questions/{slug}`, `pages`, `pages/{slug}`, `pages/{slug}/posts`,
`stories`, `stories/{id}`, `hashtags`, `hashtags/{slug}`, `search`, `users/{username}`, `blog`

`GET blog` (optional `?topic={slug}`) is the Hamropatro-style blog hub shown at `/blog`
on the website: one call returns `data.topics` (the tab bar), `data.active_topic`,
`data.top_authors`, `data.popular_pages`, `data.trending_tags`, `data.top_stories`,
`data.picks` and `data.latest` (paginated, same `meta` shape as other lists).

## Your own content (signed in)
For `posts`, `events`, `recipes`, `questions`, `pages`, `stories`:

| Call | Does |
|---|---|
| `GET me/{type}` | your items, drafts included |
| `GET me/{type}/{id}` | one item, for an edit screen |
| `POST {type}` | create |
| `PATCH {type}/{id}` | change only the fields sent |
| `DELETE {type}/{id}` | delete |

To upload a new photo while editing, send the same fields as multipart `POST {type}/{id}`
(PHP does not read files from PATCH).

| Type | Required to create | Optional |
|---|---|---|
| posts | title, category_id | body, excerpt, tags (comma list), status (published, draft), thumbnail |
| events | title, event_type (in-person, online, hybrid), starts_at | ends_at, description, category, venue, location, organizer, registration_url, ticket_price, thumbnail |
| recipes | title, difficulty (easy, medium, hard) | description, cuisine_type, meal_type, prep_time, cook_time, servings, ingredients[], steps[], thumbnail |
| questions | title | content, category_id, is_anonymous |
| pages | name | username, page_type, bio, website, email, phone, location, country_code, avatar, cover |

`GET pages` also takes `sort` (`popular`, `newest`, `rating`, `name`) and `country` (two-letter code).
| stories | media (file) or post_id | caption (the only field that can be edited) |

Also: `POST questions/{id}/answers` (`content`, `is_anonymous`), `PATCH|DELETE answers/{id}`,
`POST pages/{id}/posts` (`body`, `image`, `video_url`), `DELETE page-posts/{id}`,
`GET hashtags-feed`, `POST hashtags/{id}/follow`.

Recipes are their own module again as of 2026-12-30 (they were briefly stored as a `post`
with `post_format=recipe`); the `/recipes*` JSON fields above are unchanged either way.

## AI Spam Guard
`GET spam-guard/status` (signed in) returns the caller's own moderation status —
`{spam_status, is_read_only, is_banned}` — so the app can explain why posting or
commenting is blocked. `account/me` also includes `is_read_only`. There is no
write endpoint: AI Spam Guard moderates accounts from the admin, not from a
member's own token.

## Page messages

All need a signed-in token; sending needs "write" access and is limited to 20 a minute.

| Request | Who | Does |
|---|---|---|
| `GET me/page-conversations` | member | your threads with pages, with `unread` |
| `GET pages/{id}/conversation` | member | your thread with one page; marks it read |
| `POST pages/{id}/messages` (`body`) | member | message a page |
| `GET pages/{id}/inbox` | page owner or admin | the page's threads |
| `GET page-conversations/{id}` | page owner or admin | one thread; marks it read |
| `POST page-conversations/{id}/messages` (`body`) | page owner or admin | reply as the page |

## Announcements

`GET announcements` lists the banners the caller should see (public; send a token to get members' ones).
`message` is plain text; `message_html` keeps the formatting.
`POST announcements/{id}/dismiss` closes one for the signed-in member.

## Newsletter preference

`GET me/newsletter` returns `{"enabled": true}`. `PUT me/newsletter` with `enabled` (boolean) changes it.
