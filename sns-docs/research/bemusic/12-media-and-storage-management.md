# BeMusic — Media & Storage Management

Scope: generic file-upload subsystem (`common/foundation/src/Files/*`), image processing, and BeMusic-specific audio handling (streaming, metadata extraction, remote import). All paths relative to `bemusic/` unless noted. BeMusic is licensed commercial software (CodeCanyon) — this document describes patterns in prose with short illustrative snippets only, per `.claude/CLAUDE.md` rule 2.

---

## A.1 Generic upload pipeline (`common/foundation/src/Files`)

**VERIFIED.** The upload flow is decomposed into small, composable actions rather than one fat controller method:

- `Actions/FileUploadValidator.php` — pure validation (size, space quota, accept-list match on extension/mime/type). Static entry point `validateForUploadType()`.
- `FileEntryPayload.php` — normalizes heterogeneous input (a real `UploadedFile`, an `SplFileInfo`, or raw metadata from Tus/S3 flows) into one typed value object (`clientName`, `clientMime`, `clientExtension`, `size`, `type`, `diskPrefix`, `filename`…). `type` is derived via `GetsEntryTypeFromMime` trait (mime → `image|video|audio|archive|pdf|spreadsheet|word|...`).
- `Actions/StoreFile.php` — writes bytes to the resolved Flysystem disk (`Uploads::disk()`), handles three source shapes (`UploadedFile`, raw string contents, or an existing local path to `rename()` for the local→local fast path). Blocks `.htaccess` uploads and blocks PHP-executable files from landing on a **public** disk (`isPhpFile()` check by extension *or* a `getMimeType() === 'application/x-php'` check).
- `Actions/CreateFileEntry.php` — persists the `FileEntry` row (and, for folder-capable upload types, materializes parent folder rows by name), fires `FileEntryCreated`.
- Upload type definitions (`Uploads/UploadType.php`, driven by `config('filesystems.upload_types.*')`) carry per-type policy: accepted file types, max size, visibility (`public`/`private`), S3 ACL, an optional post-upload `handler` class, and whether the type supports folders / per-user space quotas.

Three upload transports exist side by side for the *same* validation/creation actions:
1. **Simple multipart POST** — `Files/Controllers/FileEntriesController::store()`.
2. **Resumable (Tus protocol)** — `Files/Tus/*`.
3. **Direct-to-S3** (simple presigned PUT, or multipart) — `Files/S3/*`.

RECOMMENDATION: this Action-object decomposition (validate → store bytes → create DB row → fire event → run type-specific handler) is a clean, reusable shape for the SNS platform's own media pipeline (avatars, post images/video, attachments) regardless of which transport is used.

## A.2 Tus resumable uploads vs. Sngine's non-resumable uploads

**VERIFIED.** `Files/Tus/TusServer.php` implements the [tus.io](https://tus.io) resumable-upload protocol directly (no third-party package — `composer.json` has no tus library dependency): `OPTIONS`/`HEAD`/`PATCH`/`POST`/`DELETE` handlers, `Tus-Resumable`/`Upload-Metadata`/`Upload-Offset`/`Upload-Checksum` header handling, and a `TusCache` (presumably Redis/cache-backed, keyed by an upload key with a 1-day TTL) to track in-progress upload state (`offset`, `size`, `file_path`, decoded `metadata`). Upload metadata is extracted from the base64-encoded `Upload-Metadata` header (`extractMeta()`), **validated against `FileUploadValidator` before a `POST` creates the upload session** (`handlePost()`), and again authorized via `Gate::authorize('store', ...)`. On `PATCH`, bytes are appended to a temp file under `storage_path('tus/$uploadKey')` via `TusFile::upload()`, with offset-conflict (409), content-type (415), and checksum-mismatch (custom 460) handling. When the client later calls `Files/Tus/TusFileEntryController::store()`, the already-validated temp file is moved into the permanent disk location (`StoreFile` with `moveFile: true`) and a `FileEntry` is created — i.e., validation happens once at session-creation time, not re-verified against the final assembled file's actual bytes.

Sngine, by contrast (per prior Sngine research), uses a single-shot, non-resumable `$_FILES` upload with no session/offset concept — large audio/video files must complete in one HTTP request, so a track's upload is fragile over flaky connections and is bounded by PHP's `upload_max_filesize`/`post_max_size`/execution-time limits.

- REUSABLE ENGINEERING CONCEPT: resumable upload is the correct choice for an SNS platform's own largest assets (video posts, long audio). BeMusic's design proves the protocol can be hand-rolled over Laravel cache without a heavyweight dependency.
- POTENTIAL LIMITATION: validation at session-creation time trusts the *declared* `Upload-Metadata` (client-reported size/mime/extension) — the actual assembled file's bytes are never re-validated before being promoted to a permanent `FileEntry` (see A.4 below for the mime-trust issue this compounds).
- RECOMMENDATION: for the new platform, keep a tus-style resumable flow for large media, but add a final byte-level check (magic-byte sniff + real `filesize()` comparison) at the point the assembled file is moved to permanent storage, not only at session creation.

## A.3 Direct-to-S3 vs proxied uploads

**VERIFIED.** Both the generic `env.example` flags and the dedicated controllers confirm a fully pluggable storage backend:

```
# bemusic/env.example
REMOTE_FILE_VISIBILITY=private
USE_PRESIGNED_S3_URLS=true
STATIC_FILE_DELIVERY=null
UPLOADS_DISK_DRIVER=local
PUBLIC_DISK_DRIVER=local
```

- `Files/S3/S3SimpleUploadController::presignPost()` — authorizes, re-runs `FileUploadValidator`, then returns a presigned `PutObject` URL (1 hour TTL) with an ACL derived from `UploadType::getS3ACL()` (`public-read` or `private`).
- `Files/S3/S3MultipartUploadController.php` — full multipart flow: `create()` (CreateMultipartUpload + validation), `getUploadedParts()`, `batchSignPartUrls()` (30-minute presigned `UploadPart` URLs, one call for N parts), `complete()`, `abort()`. `S3/AbortOldS3Uploads.php` is a scheduled cleanup command for abandoned multipart sessions (cost control — S3 charges for incomplete multipart parts).
- Response-side, `Files/Response/FileResponseFactory.php` picks one of five strategies per request based on config and entry state: `RemoteFileResponse` (redirect to a public/presigned/CDN URL), `XSendFileResponse`/`XAccelRedirectFileResponse` (offload byte-serving to the web server when `STATIC_FILE_DELIVERY` is set), `StreamedFileResponse`, or `RangeFileResponse` (manual HTTP Range handling for inline audio/video — see A.5).

REUSABLE ENGINEERING CONCEPT: the `FileResponseFactory` strategy-selection pattern (local vs S3, public vs private, presigned vs proxied, range vs whole-file) cleanly separates "how do we store it" from "how do we serve it," and is a better shape than Sngine's typically-one-way local/public upload model. RECOMMENDATION: adopt an equivalent factory for the SNS platform so storage backend (local disk in dev, S3 in prod) is swappable without touching controllers — this directly supports the FK/engineering-discipline goals already stated in `.claude/CLAUDE.md`.

## A.4 Content validation — mime/extension trust (confirmed weakness, comparable to Sngine)

**VERIFIED.** `FileUploadValidator::validateFileType()` (`common/foundation/src/Files/Actions/FileUploadValidator.php:91-138`) accepts a file if **any** of extension, mime, or broad type (`image/*`, `video/*`, `audio/*`) matches the upload type's configured accept-list. Critically, the `$mime` value it checks is **client-supplied**, not server-verified:

- For ordinary multipart uploads, `FileEntryPayload::prepareData()` sets `clientMime = $file->getClientMimeType()` — Symfony's *client-reported* Content-Type from the multipart part, not a magic-byte sniff (`FileEntryPayload.php:55-56`).
- For Tus and S3 flows, `clientMime`/`clientExtension` come straight from attacker-controlled request metadata (`Upload-Metadata` header / JSON body) with no independent server-side verification at all (`TusServer::handlePost()`, `S3MultipartUploadController::create()`).
- The one place genuine binary parsing happens is `app/Services/Tracks/ExtractMetadataFromTrackFile.php`, which runs `getID3` (`james-heinrich/getid3`) against the stored file's actual bytes to pull ID3/audio metadata — but this runs **after** the file is already accepted and stored, and is not wired as a security gate (a non-audio file with a spoofed `audio/mpeg` mime would still be stored; getID3 would simply fail to parse useful tags from it).

This is the same class of weakness already flagged in `engineering/security-audit.md` for Sngine (extension-only validation for non-image uploads) — BeMusic is marginally better (it also checks an `accept` type bucket like `audio/*`), but still fundamentally trusts attacker-supplied metadata rather than inspecting the actual bytes.

- POTENTIAL LIMITATIONS: a file with a `.mp3` extension and spoofed `audio/mpeg` mime but arbitrary (e.g. HTML/JS, or polyglot) content would pass this layer; served later as `inline` via `RangeFileResponse`/`StreamedFileResponse` with `Content-Type: $entry->mime` taken from the stored (attacker-chosen) value, this is a stored-content-type / potential XSS-via-upload risk if ever served from the same origin as the app, and a straightforward social-engineering vector regardless.
- RECOMMENDATION (must-fix for the new platform, flagged in `.claude/CLAUDE.md` §6 and `engineering/security-audit.md` as mandatory, not optional): server-side magic-byte detection (PHP `finfo_file()` against the actual stored/temp bytes, or a dedicated content-type sniffing library) must gate acceptance, in addition to — not instead of — extension/accept-list checks. For audio specifically, a successful `getID3` parse (or equivalent container-format check) should be a precondition for marking a track "ready," not just a metadata-enrichment step.

## A.5 Audio streaming — Range requests, not transcoding

**VERIFIED.** There is no transcoding pipeline in BeMusic (no ffmpeg dependency in `composer.json`, no transcode job found). Audio/video playback instead relies on HTTP Range requests against the original uploaded bytes:

- `Files/Response/FileResponseFactory::shouldReturnRangeResponse()` returns true when `$entry->type === 'video' || $entry->type === 'audio' || $entry->mime === 'application/ogg'`, routing such entries to `RangeFileResponse` for `inline` disposition (`FileResponseFactory.php:56-61`).
- `Files/Response/RangeFileResponse.php` hand-parses `$_SERVER['HTTP_RANGE']` (`bytes=(\d+)-(\d*)`), opens a read stream from the Flysystem disk, seeks to the requested offset, and streams in 16KB chunks with `206 Partial Content` / `Content-Range` / `Accept-Ranges: bytes` headers — i.e., a manual re-implementation of what a CDN or `X-Accel-Redirect`/`X-Sendfile` would otherwise do, used as the fallback when neither applies.
- When S3 + presigned URLs are configured (`USE_PRESIGNED_S3_URLS=true` in the shipped `env.example`), `FileResponseFactory` instead returns `StreamedFileResponse` and the browser/player talks to S3 directly — S3 natively supports Range requests, so true seeking still works without this app-level code path.
- `app/Http/Controllers/DownloadLocalTrackController.php` handles **downloads** (not inline playback) of a track: for a locally-uploaded track it reuses `FileResponseFactory::create($uploadedSrc, 'attachment')`; for a **remote** track (`$track->src` is a URL, not an uploaded `FileEntry`) it proxies the remote file via `file_get_contents()` inside a `response()->stream()` closure, after disabling TLS verification process-wide (`stream_context_set_default(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]])`) to fetch `get_headers()`/the body.

- POTENTIAL LIMITATION: `DownloadLocalTrackController`'s remote-proxy path (a) globally disables SSL/TLS certificate verification for the rest of the request lifecycle (not scoped to just that one call) and (b) loads the entire remote file into memory via `file_get_contents()` rather than streaming it — both are real weaknesses, not just style issues: (a) is a MITM exposure for any other HTTP call made later in the same request, and (b) is a memory/availability risk for large remote files.
- RECOMMENDATION: for the SNS platform, (1) never globally mutate the default SSL context — use a scoped Guzzle/HTTP-client option instead; (2) proxy remote downloads with a true stream (Guzzle's streaming body, or `fopen`+`fpassthru`), never `file_get_contents()`; (3) reuse the Range-response strategy-factory idea (local Range fallback + S3/CDN passthrough when available) for any user-uploaded audio/video in the new platform, rather than building a bespoke streaming controller per media type.
- RECOMMENDATION: if/when the new platform needs adaptive bitrate or format normalization, that is a genuinely new capability relative to BeMusic (which has none) — budget it as a distinct milestone, not something to retrofit onto the Range-response pattern.

## A.6 Image processing (`common/foundation/src/Images`)

**VERIFIED.** The `Images/` namespace contains only `UnsplashImagesController.php` — a thin proxy to the Unsplash API (search/list photos, track a download per Unsplash's API terms) for picking **stock** images in admin UI, not a general image-processing module. Actual image resizing/thumbnailing lives elsewhere:

- `Files/Listeners/CreateThumbnailForUploadedFile.php` (queued listener on `FileUploaded`) uses `intervention/image` (`ImageManager` with the GD driver) to generate a `350×250` cover-cropped thumbnail for any **private** image upload over 500KB, encoding to PNG (if source is PNG) or JPEG quality 60 otherwise, stored alongside the original and flagged via `thumbnail => true` on the `FileEntry` row. Public images skip this (they're assumed served at original size, e.g. via a CDN/public disk).
- VERIFIED: `intervention/image` (`^3.0`) is a real dependency and is used exactly once, here — there's no broader "image pipeline" (no responsive-image/multi-size generation, no WebP conversion observed in this scope).

RECOMMENDATION: for the new platform's avatar/post-image handling, a similar queued post-upload listener generating one or more fixed-size derivatives is sufficient and matches this pattern; consider adding WebP/AVIF derivative generation and multiple breakpoints (not present in BeMusic) if the SNS feed needs responsive images — this would be a genuine improvement over the reference, not scope creep, given feed images are higher-traffic than BeMusic's private-file thumbnails.

## A.7 Audio metadata extraction (getID3)

**VERIFIED.** `app/Services/Tracks/ExtractMetadataFromTrackFile.php` wraps `james-heinrich/getid3`: reads the stored file via `$fileEntry->getDisk()->readStream(...)`, calls `$getID3->analyze(...)`, normalizes ID3 "comments" (title/artist/album/genre/date/embedded picture/lyrics) into a flat array, and optionally auto-creates/matches `Artist`/`Album` rows by name (gated behind a `music.update` or `music.create` permission + an `uploads.autoMatch` setting) when the uploading user has sufficient permission. An embedded cover-art picture (`picture.data`) is written out as a new `FileEntry` via the same generic `StoreFile`/`CreateFileEntry` actions used for ordinary uploads (`storeMetadataPicture()`).

- REUSABLE ENGINEERING CONCEPT: treating "extract structured metadata from an uploaded binary and optionally auto-link it to existing catalog rows" as its own service (separate from upload storage) is a clean separation BeMusic gets right — useful if the SNS platform ever needs similar enrichment (e.g., extracting EXIF/GPS from photos, or video duration/codec info).
- UNRESOLVED: whether getID3 parse failures/malformed-file exceptions are caught anywhere above this call (not visible in this file) — worth confirming before reusing the pattern, since an uncaught parser exception on attacker-controlled binary data is a known historical class of vulnerability in metadata-extraction libraries generally.

## A.8 Mix of S3/local visibility and space-usage enforcement

**VERIFIED.** `Actions/GetUserSpaceUsage.php` (referenced from `FileUploadValidator::validateForUploadType()`) and `UploadType::supportsMaxSpaceUsage()`/`defaultMaxSpaceUsage()` show a per-user storage-quota system keyed by upload type and a configurable settings value — this exists in BeMusic for its generic "Files" app module (likely an unused/optional feature in the music context) but the mechanism itself (used-space vs available-space check at validation time, not after the fact) is a correct pattern worth preserving if the new SNS platform offers any per-user storage quota (e.g., video upload limits for free vs paid tiers).

---

*All findings above are traceable to the file:line references cited inline. No BeMusic source was modified; no large verbatim code blocks were reproduced (snippets shown are short, illustrative excerpts of licensed commercial software, per `.claude/CLAUDE.md`).*
