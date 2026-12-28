# Source registry

Admin → Government sources (`/admin/gov-sources`), administrators only.

## Fields
Name (Korean, English), source category, community category to publish into, official website,
collection type (RSS, Atom, API, web page, by hand), collection address, publishing mode, check interval
(15 minutes to 7 days), priority 1–5, keywords, notes.

## Rules
- New and imported sources are **switched off**, **manual review**, **unverified**.
- A source that needs an address cannot be switched on without one. Changing the address or type
  marks it unverified again.
- "Publish automatically" is allowed only for jobs, job events, KIIP, TOPIK, EPS-TOPIK, education and society.
- Addresses must be public `https` names: no IP addresses, local names, sign-ins or unusual ports.
  The collector (Milestone 3) must also check what each name resolves to, and each redirect.
- Deleting is a soft delete; the starter list will not bring a deleted source back.
- Every add, edit, switch and delete is written to `gov_activity_logs`.

## Starter list
`resources/data/gov_sources.json`, loaded once by the migration through `SourceImporter`, which only
adds missing keys. The original files are kept in `docs/government-source-registry/`.

## Not yet built
Collection, "Test source", retries and health updates (Milestone 3); crawler selectors and API keys
(Milestone 4). Moving rows from the old `rss_feeds` screen happens with Milestone 3, once collection works.

## App API
`GET /api/v1/gov-sources`: switched-on sources only, with names, category and website.
