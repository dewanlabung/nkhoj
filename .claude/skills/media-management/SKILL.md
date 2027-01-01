---
name: media-management
description: Use when implementing media upload, validation, processing (image/video/audio), storage, or live-streaming features for the independent SNS platform — grounded in a verified trace of Sngine v5.1's media pipeline, including its one real validation gap and its multi-provider storage/live-streaming patterns.
---

# Media management

## Purpose

Build an upload/processing/storage pipeline that validates content properly for every media type and abstracts storage providers cleanly — reusing the parts of Sngine v5.1's design that work well, and fixing its one confirmed validation gap.

## When to activate

- Any file upload endpoint (photos, videos, audio, documents, avatars).
- Image/video processing (resize, thumbnail, transcode).
- Storage provider configuration or abstraction.
- Live-streaming feature work.

## Architectural principles (verified from Sngine)

1. **Validate by content, not extension, for every media type.** Sngine validates photos correctly — it genuinely decodes them through GD/Imagick (`includes/class-image.php`), which fails on a spoofed extension. But video/audio/generic file uploads are validated by extension allow-list only, with no magic-byte/content check (`functions-storage.php` ~892-977) — a confirmed Medium-severity gap. **Every media type in this platform gets the photo treatment: decode/sniff the actual content, never trust the extension alone.**
2. **One storage abstraction, swappable by config — Laravel gives you this for free.** Sngine's storage layer isn't a formal driver interface; it's an `if/elseif` chain over 12 providers, 11 of which reuse `aws-sdk-php`'s `S3Client` against provider-specific S3-compatible endpoints (DigitalOcean, Wasabi, Backblaze, Cloudflare R2, etc.), one GCS native, one FTP. All share one relative-path convention (`<kind>/Y/m/<32-hex-random>.<ext>`), which is exactly what makes a single uniform URL-building function possible. **Use Laravel's `Storage` facade directly** — it already provides this exact pattern (swappable disks, one `Storage::url()` call) with none of the custom `if/elseif` code.
3. **Server-generated filenames only.** Sngine's uploaded filenames are always server-generated 128-bit random strings — confirmed no path-traversal vector exists because of this. Never derive a stored filename from user input.
4. **No multi-provider fallback/replication exists in Sngine — decide if this platform needs one.** Only one storage backend is active at a time in Sngine, with no fallback; an outage at the configured provider is a full outage. If availability matters more here, consider a replicated or fallback-capable storage strategy deliberately, rather than inheriting the single-provider assumption by default.
5. **All shell-exec media processing must escape arguments, unconditionally.** Sngine's `functions-ffmpeg.php` has 4 call sites invoking ffmpeg via `shell_exec`; 2 correctly use `escapeshellarg()` and 2 don't (lines 141, 149) — exploitability is currently low because the interpolated variables are built only from server-controlled pieces, but it's exactly the kind of inconsistency that becomes RCE the moment an upstream constraint relaxes. **Never call `shell_exec`/`exec` directly; use `symfony/process`/Laravel's `Process` facade, which escapes by construction.**

## Implementation guidelines

- Upload flow: FormRequest validates MIME via content-sniffing (`finfo`) for every type → store under a server-generated name via `Storage::putFile()` → queue a job for any processing (resize/thumbnail/transcode) → never process inline in the request.
- Thumbnails/resizing: Intervention Image (or equivalent) decoding the actual image data, same principle as Sngine's (correct) photo path.
- Video/audio transcoding: queued job wrapping `Process`, never raw `shell_exec`; validate input file by content before passing to ffmpeg.
- Access control: signed URLs (Laravel's `Storage::temporaryUrl()` where the driver supports it, or a signed-route proxy) for any private media — don't rely on an unguessable-but-public URL as the only access control if the product needs real private media.
- Live streaming: if using Agora and/or LiveKit (both wired correctly in Sngine — server-minted, role-scoped, channel-pinned tokens, secrets never reaching the client), prefer LiveKit if RTMP ingress (OBS-style external streaming) is a requirement, since Sngine's research confirmed only LiveKit supports it there.

## Database considerations

- Store the canonical relative path + provider/disk name per media row, not a hardcoded full URL — lets `Storage::url()` regenerate correctly if the provider changes.
- An "orphan upload" cleanup table (Sngine's `users_uploads_pending`, confirmed to be garbage-collection for abandoned uploads, not a moderation queue) is a reasonable pattern if uploads can be created before being attached to a parent record — just make sure the sweep job has a sane window (Sngine's is 24h).

## Security requirements

- Content-sniff every upload, every type, every time (principle 1 — this is the actual fix for the one real gap found).
- Escape every shell-exec argument, every time, no exceptions (principle 5).
- Never trust a client-supplied filename or extension for anything beyond a display hint.
- Live-streaming tokens: always server-minted, role-scoped (publisher vs. viewer), short-lived, never generated or held client-side.

## Common failure patterns to avoid

- Validating images by content but falling back to extension-only checks for "the other" media types, exactly as Sngine does.
- A new processing call site that reuses an older, unescaped shell-exec pattern copy-pasted from elsewhere in the codebase (how Sngine's inconsistency likely arose).
- Hardcoding a full CDN/provider URL in the database instead of a relative path + disk reference.

## Debugging procedures

- Upload rejected unexpectedly → check the content-sniffing logic against the actual file bytes, not just its claimed MIME/extension.
- Processing job failing → check whether arguments passed to the underlying process are escaped/validated, especially after any recent change to filename conventions.

## Testing requirements

- Upload validation tests with deliberately mismatched extension/content (e.g., a `.jpg` that's actually a script) for every accepted media type, not just images.
- A security test asserting no `shell_exec`/`exec` call site in the codebase accepts unescaped interpolated input (a static grep-based CI check is reasonable here).

## Cross-system update (BeMusic, 2026-12-29)

Laravel BeMusic's upload architecture (`sns-docs/research/bemusic/12-media-and-storage-management.md`) is more sophisticated than Sngine's — a clean Action pipeline (validate → store → create DB row → event → type handler) shared across three transports (simple multipart, resumable Tus, direct-to-S3), plus a `FileResponseFactory` strategy for serving (local range-response, S3 presigned redirect, X-Sendfile/X-Accel, streamed) — but it **repeats Sngine's exact validation gap, just dressed differently**:

6. **A pipeline with a validation step is not the same as a validation step that actually checks content.** BeMusic's `FileUploadValidator` trusts the client-supplied MIME type and filename rather than sniffing magic bytes — `getID3` does parse real file bytes, but only *after* storage, as a metadata-extraction step, not as a security gate before the file is written. Build a second, equally well-engineered pipeline with the wrong check at the front and you've reproduced Sngine's Medium finding at higher architectural cost. **Content-sniff before storage, as part of the validate step itself, not after.**
7. **Adopt BeMusic's pipeline/transport architecture, with the fix above applied.** The Action-based pipeline (one pipeline, pluggable transports, a response-serving strategy) is a strong reusable shape for this platform's own upload system — build it the same way, just with a real magic-byte check as the validation step.
8. **Never disable TLS verification for a remote-fetch feature.** A confirmed High-severity finding, separate from upload validation: BeMusic's server-side remote-track-download feature (fetching a user-supplied URL server-side) disables TLS certificate verification process-wide and has no host/scheme allowlist — an SSRF vector. If this platform ever fetches a user-supplied URL server-side (remote media import, link previews, webhook callbacks), validate/allowlist the target and never relax TLS verification to make an integration "just work."

## References

- `sns-docs/modules/media-engine.md` — full pipeline trace, security findings.
- `sns-docs/modules/live-streaming.md` — Agora/LiveKit token flow and moderation model.
- `engineering/security-audit.md`, `engineering/technical-debt.md` — the specific findings this skill addresses.
- `sns-docs/research/bemusic/12-media-and-storage-management.md`, `13-security-analysis.md` — BeMusic's independently audited upload/storage findings.
- `sns-docs/architecture/cross-system-analysis/06-feature-comparison.md`, `07-security-comparison.md` — the direct comparison this update summarizes.
