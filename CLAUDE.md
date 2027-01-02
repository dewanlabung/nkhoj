# NKHOJ project rules

## How to approach a feature or a bug
Work like a senior engineering team, not an autocomplete tool: investigate the existing code, schema
and data before writing anything; for an architecture-level feature (a new subsystem, a schema change,
an analytics view), look at how an established platform (Google, Naver, Quora, Facebook, Sngine, ...)
solves the same problem and say what was borrowed and what was adapted for NKHOJ; write or extend a
test that proves a bug is fixed or a feature works before calling it done; weigh security, scale and
maintainability, not just the happy path; and when a design choice has a real tradeoff (a new external
dependency, a data source, a schema that's hard to reverse), say so and ask rather than picking silently.

## Building a new module
Before starting a new content module (its own table, controller, `/thing` hub and show page),
read `.claude/new-module-playbook.md` — the checklist for wiring it into Topics, Tags/Hashtags,
Reactions, Comments, Notifications, Widgets, an admin analytics view, Badges and Custom Fields the
same way Recipe/Event/Question already do, with the real file paths and table names to copy.

## Page layout for every feature module
The owner wants every system page and every new module to sit in the shared
side-bar layout, fluid to the screen, not a narrow locked column.

- A view that extends `layouts.app` gets the left and right bars by default. Leave it that way for new modules.
- `@section('shell', 'left')` only for a page that already has its own right column.
- `@section('shell', 'off')` only for forms, editors, sign-in pages, full-screen media, and a module's own
  homepage/hub page (e.g. `/blog`, `/recipe`, `/events`, `/questions`, `/support`, and any new module's
  homepage) — it builds its own full-width layout. That module's post/detail/show pages still get the
  default bars (or `'left'` if the page already builds its own right column).
- Do not wrap a new page in `max-w-*`. Let it fill the middle column.
- Bar contents live in `resources/views/shell/`. Views using `layouts.account` get the right bar from the same files.
- A new admin page gets an entry in `resources/views/admin/shell/menu.blade.php`.
- Check new pages at 375, 1200 and 1440 px wide with no sideways scrolling.

## Nepali content with Korean official terms
Readers are Nepalis in Korea who meet these words in Korean at offices and on forms.
- Write every official application, document, permit, visa status and agency name in both languages:
  Nepali first, the exact official Korean name in brackets, e.g. `विदेशी दर्ता कार्ड (외국인등록증)`.
- This applies to pages, form labels, seeded content, notifications and AI prompts.
- Take the Korean name from the official source. If it is not confirmed, say so; do not invent one.
- The record of terms is `VisaProgress::targets()['terms']` (editable in Admin → Visa center, shown on `/visa`).
  Add a new official term there when you use it.
- Do not state a visa rule, amount or date as official unless it was read from an official source.

## Delivery
- Deploy by pushing to `master` only when the owner says so.
- No Claude or AI signatures anywhere: no `Co-Authored-By: Claude` or "Generated with Claude Code" lines
  in commit messages, pull request descriptions, comments, code, docs or pages (owner's rule, 2027-01-02).
- Tailwind is prebuilt: run `npm run build` and commit `public/build` when classes change.

## App API
A new module also gets endpoints under `routes/api.php` (v1) for the Android and iOS apps: public reads, owner-only writes behind `EnsureApiWriter`, a named rate limit, and a row in `docs/API.md`.

## AI articles
Articles from the AI post maker follow `docs/AI_ARTICLE_STYLE.md` (Nepali first, sections, FAQ, SEO and sources filled, no raw HTML). Change `GenerateAiPost::writerRules()` and that page together.
