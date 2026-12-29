# Sngine Media Engine — Upload, Processing & Storage Pipeline

Reverse-engineered from Sngine v5.1 (`sngine/` folder). All line numbers refer to the
vendor source as currently checked out; verify against your copy before relying on them.
This is a commercial product — only logic descriptions are given, no large verbatim
code blocks.

## 1. High-level pipeline

```
Browser (chunked XHR upload)
   -> files.php / upload AJAX endpoint -> upload_file() [functions-storage.php:258]
       -> per-type branch (photos | video | reel | audio | file)
       -> chunk reassembly (reassemble_file_chunks / upload_file_chunk)
       -> type-specific validation
       -> processing (GD/Imagick resize, watermark, blur, webp convert — photos only)
       -> local save under uploads/<kind>/<yyyy>/<mm>/<random>.<ext>
       -> save_file_to_cloud() -> one of 11 backend-specific *_upload() functions
       -> DB bookkeeping (users_uploads, users_uploads_pending)
   -> background: ffmpeg_convert() for videos/reels (separate request/cron, async)
   -> serving: direct storage/CDN URL, or files.php for local fallback
```

Entry points: the generic upload endpoint invoked from the publisher/chat/comments UI
(`upload_file()`), `files.php` (local-storage fallback file server), `photo.php` (photo
detail page, privacy-checked), `watch.php` / `live.php` (video/live listing & playback
pages — no media bytes flow through these, they only render posts that reference
already-uploaded media).

## 2. Validation — photos vs. video/audio/file (key asymmetry)

**Photos** (`includes/functions-storage.php:374-871`, `includes/class-image.php`):
- Extension allow-list check first (`jpg, jpeg, png, gif, webp, heic, heif`) via
  `valid_extension()` (`includes/functions.php:2723` — simple case-insensitive string
  match against an admin-configurable comma list, no deeper parsing).
- The decisive check is in `Image::__construct()` (`includes/class-image.php:24-156`):
  it runs `getimagesize()` on the real file content and switches on the **MIME type
  `getimagesize()` reports**, not the extension. It only accepts
  `image/jpeg|png|gif|webp|bmp` (plus HEIC/HEIF converted via Imagick first) and calls
  the matching `imagecreatefromjpeg/png/gif/webp/bmp()` — if the bytes aren't a real
  image of that type, decoding fails and an `Exception` aborts the upload. This is a
  genuine file-signature/content check, not a trust-the-extension check.
- Extra guards: max decoded pixel count 50,000,000 (`class-image.php:79`), minimum
  dimensions for avatars/covers, optional Google Vision adult-content screen, optional
  animated-WebP/GIF ban, EXIF-based orientation fix, trailing-byte sanitization after
  save for WebP/GIF (`sanitize_image_trailing_bytes()`, `functions-images.php:173-256`)
  to strip any data appended after the logical end of the image container (defence
  against polyglot files e.g. image+ZIP/PHP appended after EOF).
- Images are re-encoded (resize/convert to WebP, GD `imagejpeg/imagepng/imagegif/imagewebp`)
  before being written to disk in most paths, which additionally strips most embedded
  non-image payloads.

**Video / Reel / Audio / File uploads** (`functions-storage.php:873-983`,
`upload_file_chunk()` at `:996-1101`):
- Validation is **extension-only**: `get_extension($file_name)` (client-supplied
  filename) checked against an admin-configurable comma-separated allow-list
  (`$system['video_extensions']`, `audio_extensions`, `file_extensions`) via the same
  `valid_extension()` string match.
- **No magic-byte / content-type / codec verification is performed** for these types —
  unlike photos, nothing decodes or parses the file to confirm it is actually a valid
  video/audio/container of the claimed kind before it is stored and (for video) handed
  to ffmpeg.
- Mitigating factors: the stored filename is always server-generated
  (`$system['uploads_prefix'] . '_' . get_hash_token()`, a `random_bytes(16)` hex
  string — `functions.php:2321`), so the attacker cannot choose the on-disk name, only
  the extension, and only from the admin's allow-list. `files.php` serves everything
  with `mime_content_type($file)` (actual sniffed MIME), and the `.htaccess`/web-server
  config is relied on to not execute arbitrary extensions as PHP. There is no extension
  double-check (e.g. a crafted upload named `shell.php.mp4` would still be saved with
  extension `mp4`, taken from `get_extension()`/`pathinfo()`, which only returns the
  last segment — not exploitable as `.php`).
- **This is the one clear "trusts the extension" gap requested by the brief**: for
  video/audio/generic files there is no equivalent of the photo pipeline's
  `getimagesize()`/decode check. A non-video file renamed to `.mp4` (within the admin's
  allowed list) will pass validation and be stored/served as a "video".

## 3. Path / filename handling (traversal risk)

- Upload destination directories are fixed, server-built strings:
  `photos|videos|sounds|files` + `/Y/m/` (current date) — never derived from user
  input.
- The final file name is `uploads_prefix + '_' + get_hash_token() + '.' + $extension`;
  `$extension` comes from `get_extension()` (`pathinfo(..., PATHINFO_EXTENSION)`), which
  cannot contain `/` or `..`, and is additionally constrained to the admin's allow-list
  — so no path-traversal is possible through the extension.
- Chunk reassembly (`reassemble_file_chunks()`, `functions-images.php:129-163` and the
  `upload_file_chunk()` temp-file naming) builds temp file names from
  `md5(user_id . guid . name)` plus a numeric chunk index — not from the raw client
  name, so traversal via `guid`/`name` is not possible in the chunk path either.
- Generic file retrieval (`files.php:19-28`) explicitly rejects `..`, `\0`, a leading
  `/`, and backslashes in `$_GET['file']`, then resolves both the uploads base and the
  requested file with `realpath()` and verifies the resolved file path starts with the
  resolved base directory + separator before serving — a correct, defence-in-depth
  traversal guard (allow-list regex `is_valid_upload_source()` at
  `functions-storage.php:2423-2438` is used elsewhere, e.g. before deleting a file, with
  the same intent).
- Net assessment: **no path-traversal vector found** in the reviewed code — file naming
  is fully server-controlled and defensively re-validated on read/delete.

## 4. Storage backend abstraction

There is **no formal driver interface/class hierarchy** — the "abstraction" is a flat
set of per-provider functions (`<provider>_test()`, `<provider>_upload()`, some also
`<provider>_public_url()`), dispatched by a chain of mutually-exclusive boolean config
flags (`$system['<provider>_enabled']`) in two call sites that must be kept in sync:
`upload_file()`'s photo-upload branch (`functions-storage.php:547-584`) and the shared
`save_file_to_cloud()` helper (`:2718-2760`), which `upload_file_chunk()` also calls for
video/audio/file uploads. `cloud_storage_enabled()` (`:2698-2707`) just OR's all the
flags together.

Providers wired (12, all in `includes/functions-storage.php`):

| Provider | SDK / client | Notes |
|---|---|---|
| Amazon S3 | `aws/aws-sdk-php` `S3Client` | native, `ACL => public-read` |
| Google Cloud Storage | `google/cloud-storage` `StorageClient` | service-account JSON key stored in config |
| DigitalOcean Spaces | `aws/aws-sdk-php` `S3Client` + custom endpoint | S3-compatible |
| Wasabi | `aws/aws-sdk-php` `S3Client` + custom endpoint | S3-compatible |
| Backblaze B2 | `aws/aws-sdk-php` `S3Client` + custom endpoint | S3-compatible |
| Yandex Cloud | `aws/aws-sdk-php` `S3Client` + custom endpoint | S3-compatible |
| Cloudflare R2 | `aws/aws-sdk-php` `S3Client` + custom endpoint | S3-compatible |
| Pushr | `aws/aws-sdk-php` `S3Client` + custom endpoint | S3-compatible |
| OVH Object Storage | `aws/aws-sdk-php` `S3Client` + custom endpoint | S3-compatible |
| Bunny.net | `aws/aws-sdk-php` `S3Client` against Bunny's S3 gateway | public URL comes from a separate CDN "Pull Zone" (`bunny_public_url()`, `:2046-2054`), verified reachable in `bunny_test()` |
| Storj | `aws/aws-sdk-php` `S3Client` + custom endpoint | has its own `storj_public_url()` rewrite |
| FTP | `nicolab/php-ftp-client` | not S3-compatible, plain FTP upload (`ftp_upload()`, `:2384-2422`) |

All providers store under an `uploads/` object-store prefix + the same `<kind>/Y/m/<hash>.<ext>`
relative path used locally, so the relative path is identical across local disk and every
cloud backend — this is effectively the "key convention" that lets the rest of the app
treat `$system['system_uploads'] . '/' . $relative_path` as a universal public URL
(`get_picture()`, `functions-images.php:53-116`) regardless of which backend is active.

**Only one backend can be active at a time** (the dispatch is `if/elseif`, first true
flag wins) — there is no multi-backend fan-out, replication, or fallback. If upload to
the cloud fails, the FastCGI/LiteSpeed-only async path (`upload_file_chunk():1083-1095`)
leaves a `.cloud` marker file that a retry job (`retry_cloud_uploads()`, `:1315-1337`)
later re-attempts for up to 7 days — a basic, cron-driven at-least-once retry, not a
queue.

## 5. End-to-end upload flow (photos, representative of all types)

1. Client chunks the file and POSTs each chunk with `name`, `guid`, `chunkIndex`,
   `totalChunks`, a per-session `secret` (CSRF-style guard, checked against
   `$_SESSION['secret']`), `type`, `handle` (what the upload is for — avatar, cover,
   publisher post, comment, chat, tinymce…), and `multiple`.
2. Per-day upload quota is enforced from `users_uploads` (`SUM(file_size)` for the
   current user today) unless admin/moderator.
3. Per-feature enable flags and per-handle permission are checked (e.g.
   `chat_photos_enabled`, `can_upload_videos`, `can_add_reels`).
4. Extension check, then chunk is written to a temp file; once the last chunk arrives,
   chunks are concatenated into the final randomly-named file.
5. For photos: size check, `Image` decode (real validation), HEIC/HEIF→JPG, animated
   WebP/GIF policy, resolution floor for avatars/covers, optional adult-content scan
   (Google Vision), optional blur+watermark for restricted previews, optional
   watermark for normal publisher photos, resize to `uploads_max_dimension`, optional
   WebP conversion, optional "keep original if smaller" logic with trailing-byte
   sanitization.
6. Upload to the active cloud backend (if any) via `save_file_to_cloud()`; local file is
   deleted by each `*_upload()` function once the cloud copy is confirmed present.
7. Bookkeeping: insert into `users_uploads` (quota ledger) and, unless the handle is a
   profile/cover picture (which are applied immediately), into `users_uploads_pending`.
8. `handle`-specific side effect: for avatar/cover handles this directly updates
   `users`/`pages`/`groups`/`events` and inserts a `posts`/`posts_photos` row; for other
   handles the file name is simply returned to the client, to be attached later by the
   publisher/comment/chat submit call.
9. Whichever trait method finally consumes the file (`traits/publisher.php`,
   `traits/comments.php`, `traits/chat.php`, etc.) calls `remove_pending_uploads()` to
   clear the `users_uploads_pending` row once the file is actually attached to a
   permanent record.

## 6. `users_uploads` / `users_uploads_pending` — verified semantics

Contrary to a "moderation queue" hypothesis, these are **not** content-moderation
tables:
- `users_uploads` (`insert_id, user_id, file_name, file_size, insert_date`) is a flat
  per-user upload ledger, used solely to enforce the daily upload-size quota
  (`max_daily_upload_size`) and as the ownership record checked by
  `delete_uploads_file()` before allowing a non-admin to delete a file.
- `users_uploads_pending` (`id, user_id, file_name, file_size, handle, insert_date`) is
  an **orphan-file tracking table**: every upload is inserted here immediately (except
  avatar/cover handles, which attach immediately and skip it) and is removed via
  `remove_pending_uploads()` the moment the consuming feature (post, comment, chat
  message, static page, admin setting, etc. — about 40 call sites across
  `includes/traits/*.php` and `includes/ajax/admin/*.php`) actually persists a reference
  to the file. A cron job, `clear_pending_uploads()` (`functions-storage.php:1299-1307`),
  deletes any row — and its underlying file, local and cloud — still unclaimed after 24
  hours. Purpose: garbage-collect storage used by abandoned/never-submitted uploads
  (e.g. user picked a photo then closed the composer), not to gate content for
  publication.

## 7. Video transcoding — `includes/functions-ffmpeg.php`

Trigger: `ffmpeg_convert($post_id, $post_author_id, $video_name, $thumbnail, $post_type)`,
invoked asynchronously after a video/reel post is created (while the post is flagged
`processing = 1`), not inline with the upload request. All invocations use
`shell_exec()` (requires it enabled; the function self-checks `function_exists('shell_exec')`
and `$system['ffmpeg_enabled']`/`ffmpeg_path`).

What it runs, per post:
1. Resolves `ffprobe_path` by string-substituting `ffmpeg`→`ffprobe` in the configured
   ffmpeg path (`:130`).
2. Probes original resolution via `ffprobe ... -show_entries stream=width,height -of json`
   (`:133`, **argument IS wrapped in `escapeshellarg()`**).
3. Probes duration via `ffprobe ... -show_entries format=duration ...` (`:141`).
4. If no thumbnail exists yet, extracts one frame with
   `ffmpeg -ss <time> -i <input> -vframes 1 -f mjpeg <output>` (`:149`).
5. For each enabled target resolution (240p…2160p, admin-configurable), transcodes with
   `ffmpeg -y -i <input> [watermark filter_complex] -c:v libx264 -preset <speed> -crf 26
   [-maxrate/-bufsize] -pix_fmt yuv420p -c:a aac -b:a 128k -movflags +faststart <output>`
   (`:211`, **wrapped in `escapeshellarg()`**).
6. Successfully produced renditions are uploaded via `save_file_to_cloud()` and recorded
   in `posts_videos`/`posts_reels` (`source_<resolution>` columns); the post's
   `processing` flag is cleared and the author is notified either way (even on
   failure/shutdown, via `register_shutdown_function`).
7. `ffmpeg_release_stuck()` is a maintenance job that frees posts stuck in
   `processing = 1` for >6h (likely crashed workers) and best-effort retries the cloud
   upload of the original.

### Security finding — inconsistent shell-argument escaping (verified)

- `functions-ffmpeg.php:133` and `:211` **do** wrap the video path in
  `escapeshellarg()` before interpolating it into the `shell_exec()` command string.
- `functions-ffmpeg.php:141` (`ffprobe ... -of default=noprint_wrappers=1:nokey=1 " .
  $original_video_local_path`) and `:149` (`ffmpeg -ss "$extraction_time" -i
  $original_video_local_path -vframes 1 -f mjpeg $thumbnail_path 2<&1`) **interpolate
  `$original_video_local_path` and `$thumbnail_path` directly, with no
  `escapeshellarg()`/`escapeshellcmd()`.** `$extraction_time` is also unescaped but is a
  value computed server-side from `$duration` (a float derived from ffprobe output), not
  user input.
- Exploitability in the current flow is **low but not zero**: both unescaped variables
  are built exclusively from server-controlled pieces — `ABSPATH`, the admin-configured
  `uploads_directory`, a fixed `photos/<Y>/<m>/` path, and a filename of the form
  `<uploads_prefix>_<32-hex-random>.<ext>` where `<ext>` must already have passed the
  `video_extensions` allow-list check at upload time (§2) — so there is no currently
  reachable way for a client to inject shell metacharacters through these specific call
  sites. The concern is **defense-in-depth and maintainability**: the same function mixes
  escaped and unescaped interpolation of conceptually identical path variables, which is
  exactly the kind of inconsistency that turns into an RCE the next time someone adds a
  custom extension, a custom `uploads_prefix` containing shell metacharacters, or a code
  path that passes a less-constrained path into `ffmpeg_convert()`. **Recommendation:**
  wrap every path/variable interpolated into an ffmpeg/ffprobe command string in
  `escapeshellarg()` unconditionally, with no exceptions, rather than relying on upstream
  constraints to stay safe.
- No other `exec()`/`proc_open()`/`passthru()` calls were found in the media pipeline;
  `shell_exec()` is the only shell-invocation primitive used, confined to
  `functions-ffmpeg.php`.

## 8. URL generation / access control for serving media

- Canonical public URL for any uploaded file is
  `$system['system_uploads'] . '/' . $relative_path` (`get_picture()`,
  `functions-images.php:53-116`), where `system_uploads` is either the local web root's
  uploads path or the active cloud provider's public base URL (bucket public endpoint,
  or in Bunny's case a separate CDN "Pull Zone" domain, `bunny_public_url()`).
- **There is no signed-URL / expiring-token access model for uploaded media.** Cloud
  objects are uploaded with `ACL => public-read` (S3 and equivalents) or implicitly
  public buckets (GCS, Bunny pull zone verified public in `bunny_test()`); locally,
  `files.php` serves any file under the uploads root to anyone who can reach the URL
  (its own gate is only: require login if `system_public` is off and the request isn't
  from a recognized mobile-app API client — not a per-file privacy/ownership check).
- Effective privacy model is **security-by-unguessability + UI-level gating**: filenames
  are 128-bit random (`get_hash_token()`), so URLs cannot be enumerated, but the server
  does not re-check, at fetch time, whether the requester is allowed to view the post /
  photo / message the file belongs to. Privacy enforcement happens one layer up, in
  pages like `photo.php` (which does call `$user->get_photo($id, true)` and throws
  `PrivacyException` → HTTP 403 if the viewer can't see the *post*), and in which pages
  render an `<img src>`/`<video src>` at all — but **if a "friends-only" photo's direct
  file URL leaks (shared link, browser cache, Referer header, etc.), the raw bytes are
  fetchable by anyone**, exactly like most mainstream social platforms (Facebook, etc.)
  that use the same unguessable-URL model. This is a known, accepted trade-off in this
  class of application, not a bug, but it should be called out explicitly as a design
  limitation if message/DM attachments or paid/subscriber-only media rely on the same
  mechanism — worth checking whether any paid-content paths (`posts.is_paid`,
  monetization) reuse this same unauthenticated URL scheme, which would be a real gap
  (not independently verified in this pass; flagged for follow-up).

## 9. Supporting DB tables (context, from `install.php` schema)

- `posts_media` — stores embedded external media/oEmbed-style link previews
  (`source_url`, `source_provider`, `source_type`, `source_title/text/html/thumbnail`),
  unrelated to the uploads pipeline proper (no file on this server).
- `posts_photos` / `posts_photos_albums` — uploaded photo posts; `source` is the same
  relative path produced by `upload_file()`; `blur` flags adult-content-blurred images;
  reactions are denormalized counters on the row.
- `posts_videos` / `posts_videos_categories` — one row per video post; `source_<res>`
  columns (240p…2160p) populated incrementally by `ffmpeg_convert()`; category tree is a
  simple parent/child table used by `watch.php`.
- `posts_audios` — analogous row for audio posts (not separately walked in this pass;
  structurally parallel to `posts_videos` minus resolutions).
- `users_uploads` / `users_uploads_pending` — see §6.

## 10. Laravel equivalent — recommended design

- **Storage abstraction**: use Laravel's `Storage` facade with one configured disk per
  environment (`local`, `s3`, and for GCS/Backblaze/etc. the existing
  league/flysystem-based community adapters), instead of a hand-rolled `if/elseif`
  chain. Selecting the "active" backend becomes `filesystems.php`'s `default` disk,
  set from an admin-editable config value — same operational idea, properly
  abstracted behind one interface (`Illuminate\Contracts\Filesystem\Filesystem`)
  instead of 12 near-duplicate `_upload()` functions.
- **Upload validation**: a `FormRequest` (or dedicated `MediaUploadRequest`) per media
  kind with Laravel's `file` / `mimes:` / `mimetypes:` rules — crucially, use
  `mimetypes:` (content-sniffed via `finfo`) rather than `mimes:` (extension-based) for
  video/audio/generic files, to close the gap identified in §2. For images, still
  decode with Intervention Image (GD/Imagick) as a second, authoritative check, mirroring
  Sngine's `Image` class behavior.
- **Filename/key generation**: always server-generated (`Str::random()` /
  `Str::uuid()` + validated extension from the allow-list, never the client-sent
  extension verbatim beyond that allow-list), stored under a date-partitioned path —
  same convention Sngine already uses, worth keeping.
- **Processing pipeline**: dispatch a queued Job (`Illuminate\Bus\Queueable`) for
  anything heavier than a thumbnail — video transcoding via `php-ffmpeg/php-ffmpeg`
  (which wraps `Symfony\Process`, escaping arguments automatically, avoiding the
  raw-`shell_exec()` string-building risk entirely), run on a dedicated queue/worker so
  uploads don't block web workers and so retries/backoff are handled by the queue
  rather than a bespoke `.cloud`-marker-file + cron retry mechanism.
- **Access control on serving media**: replace "public URL + unguessable name" with
  Laravel's temporary signed URLs (`Storage::temporaryUrl()` on S3-compatible disks, or
  a signed `URL::temporarySignedRoute()` for a controller-mediated stream) for any
  media attached to non-public content (friends-only posts, DMs, paid/subscriber
  content). Keep plain public URLs only for genuinely public content (public posts,
  public page/group covers) where today's model is adequate. This directly closes the
  gap noted in §8.
- **Orphan-upload cleanup**: model `users_uploads_pending` as a `pending_uploads` table
  tied to the authenticated user and a `created_at`, cleared by whichever Eloquent model
  event finally attaches the file (observer on the owning model's `created`/`saved`
  event rather than being removed manually at ~40 call sites), and swept by a scheduled
  Job (`Schedule::job(...)->daily()`) mirroring `clear_pending_uploads()`.
