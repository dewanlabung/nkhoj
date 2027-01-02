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

## Social graph
`POST users/{id}/follow` toggles follow/unfollow (or sends/cancels a request to a private
account); returns `{action: followed|unfollowed|requested|request_cancelled|blocked, count}`
(`count` is the target's follower count; `blocked` means a block exists either way and nothing
changed). `POST users/{id}/block`, `POST users/{id}/unblock`, `GET me/blocked-users` (paginated
`{id, name, username, avatar_url}`).

A block is mutual: once either side blocks, neither sees the other's posts, profile
(`GET users/{username}` 404s both ways), comments, reactions, or direct messages, and any
existing follow between them is removed. Blocking also removes any pending follow request
in either direction.

## Public reading
`posts`, `posts/{slug}`, `categories`, `events`, `events/{slug}`, `recipes`, `recipes/{slug}`,
`communities`, `communities/{slug}`, `communities/{slug}/posts`,
`questions`, `questions/{slug}`, `pages`, `pages/{slug}`, `pages/{slug}/posts`,
`stories`, `stories/{id}`, `hashtags`, `hashtags/{slug}`, `search`, `users/{username}`, `blog`,
`reaction-types`, `custom-fields`

`GET blog` (optional `?topic={slug}`) is the Hamropatro-style blog hub shown at `/blog`
on the website: one call returns `data.topics` (the tab bar), `data.active_topic`,
`data.top_authors`, `data.popular_pages`, `data.trending_tags`, `data.top_stories`,
`data.picks` and `data.latest` (paginated, same `meta` shape as other lists).

## Government sources
| Method | Path | What it returns |
|---|---|---|
| GET | `/gov-sources` | Switched-on official sources: key, names, category and website. Read limit 120 a minute. Sources are managed only in the admin panel. |

## Polls
| Method | Path | What it returns |
|---|---|---|
| GET | `/polls` | The 30 newest public polls with their answers and vote counts. Read limit 120 a minute. |

## Points and invitations
| Method | Path | What it returns |
|---|---|---|
| GET | `/me/rewards` (token) | Coin balance, the ways to earn, the invite link and its counts. 60 a minute. |

Apps receive alerts through `/device-tokens` (FCM). The website's own browser alerts are not part of the app API.

## Visa center
| Method | Path | What it does |
|---|---|---|
| GET | `/visa/types` | The visa types the site describes. Public. |
| GET | `/visa/rules` | Switched-on rules for changing from one visa to another; `checked_on` is null for a rule not yet compared with an official source. Public. |
| GET | `/visa/tests` | Point tests with their choices and points. Public. |
| GET | `/me/visa` (token) | Your dates, days left, timeline and goal progress. 60 a minute. |
| PUT | `/me/visa` (write token) | Saves everything at once: `visa_code`, `visa_start`, `visa_end`, `contract_start`, `contract_end`, `remind`, `stages[]` (`code`, `start` and `end` as YYYY-MM), `goal_code`, `goal_date`, `income`, `kiip`, `topik`, `volunteer`, `age`, `degree` (0–4), `married`, `checks[]`. 30 a minute. |
| GET | `/me/visa/analytics` (token) | The same as `/me/visa`, with `mismatch` and `years` for the chart. |
| PUT | `/me/visa/dates` (write token) | Only `visa_end`, `contract_end`, optional `visa_start`, `contract_start` (YYYY-MM-DD), `mismatch`, `remind`. |
| PUT | `/me/visa/goal` (write token) | Only `visa_code`, `entry_date`, `goal_code`, `goal_date`, `stages[]`. |
| PUT | `/me/visa/readiness` (write token) | `year`, and any of `income`, `kiip`, `topik`, `assets`, `degree`, targets, `checks[]`. |
| PUT | `/me/visa/progress` (write token) | `rows`, keyed by visa code on your road, each with any of `income`, `kiip`, `topik`, `assets`. Later visas hold your plan. `/me/visa/analytics` returns them under `by_visa`. |
| PUT | `/me/visa/survey/{slug}` (write token) | `consent: true` and `answers` keyed by question position from `/visa/tests`. Saves them and returns the score. |
| DELETE | `/me/visa` (write token) | Removes your saved details. |

## Reactions

`GET reaction-types` lists the admin-managed reaction package (Admin > Customization >
Reactions) people can leave on a post or a comment — `{key, label_en, label_ne, emoji}`,
in display order, enabled ones only. Send the `key` as `emoji` to `POST react/{postId}`
or `POST comments/{comment}/react` (unauthenticated web endpoints, not under `/api/v1`).

## Custom Fields

`GET custom-fields?for=user` (default `user`; also `page`, `event`, `question`, `recipe`,
`support_ticket`) lists the admin-defined extra fields (Admin > Customization > Custom
Fields) for that kind of thing — id, label, description, type (`text`, `textarea`,
`select`, `multiselect`, `checkbox`, `date`, `url`), `options` (for select/multiselect),
place, length, mandatory, and whether it belongs on a registration form or in search, so
the app can build the right input.

For your own user fields: `GET me/custom-fields` returns the same, each with your saved
`value`. `PUT me/custom-fields` (`fields`: `{field_id: value}`) saves them — needs a
"write" token, limited to 20 a minute; a mandatory field left empty, or a value over its
length or not one of its options, is rejected with the usual `{message, errors}` shape.

Questions, recipes and support tickets carry their own saved custom field values too, sent
and accepted as `custom_fields` (`{field_id: value}`) wherever that type is created, updated,
or read — see "Your own content" and "Support tickets" below. A bad value (a mandatory
field left empty, too long, or not one of a select's options) is rejected the same way as
`PUT me/custom-fields`, and for creation the item is never saved at all when that happens.

Page and event custom fields are saved on the website (page settings, event creation,
and the registration form all show fields marked "Show in Registration"/"Show on Profile"
the same way the account page does for users), but a page's or event's own *saved* values
aren't in the app API yet — only the field definitions (`GET custom-fields?for=page|event`)
are. `GET pages/{slug}` / `GET events/{slug}` don't include them today.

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

`recipes` and `questions` also take `custom_fields` (`{field_id: value}`) on create and
update, and `GET questions/{slug}`, `GET recipes/{slug}`, `GET me/questions/{id}` and
`GET me/recipes/{id}` include a `custom_fields` array — `{id, label, value}` on the public
`show` (only fields marked "Show on Profile" with a value), `{id, label, type, options,
is_mandatory, value}` on `me/.../{id}` (every active field, for an edit screen).

Also: `POST questions/{id}/answers` (`content`, `is_anonymous`), `PATCH|DELETE answers/{id}`,
`POST pages/{id}/posts` (`body`, `image`, `video_url`), `DELETE page-posts/{id}`,
`GET hashtags-feed`, `POST hashtags/{id}/follow`.

## Support tickets

Tickets are private to their requester (and to staff on the website), so there is no
public index or show — only your own.

| Call | Does |
|---|---|
| `GET me/tickets` (`?status=`) | your tickets, newest first |
| `GET me/tickets/{id}` | one ticket, its replies, and its `custom_fields` (every active field, for an edit screen) |
| `POST tickets` (`subject`, `body`, `priority?`, `custom_fields?`) | open a ticket — limited to 10 a minute |
| `POST tickets/{id}/replies` (`body`) | add your own reply — limited to 20 a minute |

`support_ticket` is the `field_for` value for custom fields on tickets. A bad or missing
mandatory custom field value is rejected and the ticket is never created.

Recipes are their own module again as of 2026-12-30 (they were briefly stored as a `post`
with `post_format=recipe`); the `/recipes*` JSON fields above are unchanged either way.

## Samaj

Groups members join and post into together — public, closed (join needs approval) or
secret (members-only). Renamed from "Communities" (2027-01); same endpoints, `/samaj`
prefix. Not part of the generic "Your own content" table above since membership, not
ownership, is what gates reading and posting.

| Call | Does |
|---|---|
| `GET samaj` (`?q=`) | public Samaj, most members first |
| `GET samaj/{slug}` | one Samaj (403 if private and you're not an approved member/admin) |
| `GET samaj/{slug}/posts` | its posts (published only, plus your own pending ones) |
| `GET me/samaj` (token) | Samaj you've joined |
| `POST samaj` (`name`, `privacy`, `category_id?`, `description?`, `require_post_approval?`, `cover?`) | create — you become its first admin/owner; modules and the daily post limit start from the site's Advanced Samaj settings default, editable on the website afterward |
| `POST samaj/{slug}/join` | join (pending if closed/secret) — limited to 20 a minute |
| `POST samaj/{slug}/leave` | leave (the creator/owner can never leave; other admins can't if they're the only one left) |
| `POST samaj/{slug}/posts` (`body`) | post into a Samaj you've joined — limited to 15 a minute; held for approval if the Samaj requires it; 429 once you've hit that Samaj's own daily member post limit (admins/mods are exempt; its admin sets the limit, 0 = unlimited) |
| `POST samaj/{slug}/pin` | toggle pinning the Samaj on your own list |
| `POST samaj/{slug}/buddy` | opt in/out of being a welcome buddy — when a new member is approved, one opted-in buddy is picked at random and both get notified (no in-app chat; each points to the other's profile) |
| `POST samaj/{slug}/notifications` (`level`: `all`\|`highlights`\|`off`) | set how much this Samaj notifies you |
| `GET samaj/{slug}/aid` | open posts on the Samaj's mutual-aid board (404 if the Samaj hasn't turned it on) |
| `POST samaj/{slug}/aid` (`type`: `offer`\|`need`, `title`, `body?`) | post "I can help with X" or "I need help with Y" — limited to 10 a minute |
| `POST samaj/{slug}/aid/{post}/respond` (`message?`) | respond to an open post (not your own); notifies the poster — no in-app chat, just a heads-up who to reach out to — limited to 20 a minute |
| `POST samaj/{slug}/aid/{post}/resolve` | poster or admin/mod marks a post resolved |
| `GET samaj/{slug}/resources` | approved entries in the Samaj's vouched local-resource directory, most-vouched first (404 if not turned on) |
| `POST samaj/{slug}/resources` (`category`: `doctor`\|`lawyer`\|`mechanic`\|`restaurant`\|`grocery`\|`other`, `name`, `phone?`, `address?`, `languages?`, `notes?`) | submit a resource — starts `pending`, admin-moderated before it's listed; limited to 10 a minute |
| `POST samaj/{slug}/resources/{resource}/vouch` | toggle your vouch ("I've used this too") on an approved resource — limited to 20 a minute |
| `GET samaj/{slug}/chapters` | this Samaj's regional chapters, most members first (404 if not turned on) |
| `POST samaj/{slug}/chapters` (`name`, `confirm?`) | start a chapter (any approved member can) — you join it automatically; limited to 10 a minute, and to one new chapter a week per member (admins/mods exempt, 429 past that). A name close to an existing chapter gets a `409` with `needs_confirmation: true` and `similar_chapter` — resend with `confirm: true` to create it anyway |
| `POST samaj/{slug}/chapters/{chapter}/join` | join a chapter — leaves whatever chapter you were in first, since you can only be in one per Samaj; limited to 20 a minute |
| `POST samaj/{slug}/chapters/{chapter}/leave` | leave a chapter |

Moderation (approving members/posts, invites, settings, admin roles), reporting a Samaj
or a post (website's generic `/report`), the AI fact-check banner, plus the Timeline
and Proposals governance features are website-only for now.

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
