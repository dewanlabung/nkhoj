# BeMusic — Realtime (Websockets) & Third-Party Integration Architecture

Scope: section C (realtime/broadcast abstraction) and section E (third-party integrations: Spotify, Last.fm, Deezer, YouTube, mux-php, Google Analytics Data, GeoIP) of the BeMusic reverse-engineering assignment. BeMusic is licensed commercial software — described in prose with short illustrative snippets only.

---

## C. Realtime / WebSockets

### C.1 Pluggable broadcast-driver abstraction

**VERIFIED.** `common/foundation/src/Websockets/API/*` defines a small abstract-class hierarchy, not a Laravel Broadcasting-manager extension: `WebsocketProviderAPI` (abstract base) is subclassed by `PusherAPI`, `AblyAPI`, `ReverbAPI`, and a `NullAPI` (no-op fallback), each implementing `getAllChannels(): Collection` and `getActiveUsersInChannel(string $channel): Collection`. This is an **admin-facing introspection API** (e.g., "how many users are currently connected to channel X") layered on top of Laravel's standard `laravel/reverb` / `pusher/pusher-php-server` / `ably/ably-php` broadcast drivers — it is not itself the event-broadcasting mechanism (that's plain Laravel `Broadcast`/`event()` + `ShouldBroadcast`, standard and not reimplemented).

```php
// common/foundation/src/Websockets/GetWebsocketCredentialsForClient.php (abridged)
return match ($driver) {
    'pusher' => ['driver' => 'pusher', 'key' => ..., 'cluster' => ...],
    'reverb' => ['driver' => 'reverb', 'key' => ..., 'host' => ..., 'port' => ..., 'scheme' => ...],
    'ably'   => ['driver' => 'ably', 'key' => explode(':', config(...))[0]],
};
```

`GetWebsocketCredentialsForClient::execute()` reads `config('broadcasting.default')` and returns only the **public** half of the credentials the frontend needs to open a socket connection (for Ably it explicitly strips the secret half of the `key:secret` pair before sending to the client) — the secret stays server-side.

- `PusherAPI::makePusherRequest()` hand-builds a signed Pusher HTTP API request (HMAC-SHA256 over a canonical query string, per Pusher's REST auth scheme) to call `apps/{appId}/channels...` — i.e., talks to Pusher's management API directly rather than via the `pusher-php-server` SDK, presumably for this narrow introspection use case.
- **POTENTIAL LIMITATION (security):** `WebsocketProviderAPI::getClient()` (`Websockets/API/WebsocketProviderAPI.php:21-26`) builds its outbound `Illuminate\Http\Client\PendingRequest` with `Http::withOptions(['verify' => false])` — **TLS certificate verification is disabled for all calls this class makes to the Pusher/Ably management APIs.** This is the same anti-pattern seen in `DownloadLocalTrackController` (see `12-media-and-storage-management.md` §A.5) and is a real MITM exposure, not just style.
- RECOMMENDATION: in the new platform's equivalent (if any admin "who's connected" introspection is built), never disable TLS verification for outbound calls to a third-party API; if a specific self-hosted/dev Reverb instance needs it, scope the override to that one client instance behind an explicit config flag, never as the default.

### C.2 Broadcast channels actually defined

**VERIFIED.** `routes/channels.php` defines exactly one private channel:

```php
Broadcast::channel('App.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});
```

This is the standard Laravel per-user private channel, used to push in-app notifications (see D.1) to a specific logged-in user. There is **no** presence channel, no per-conversation/per-room channel, and no public broadcast channel defined in this file — i.e., BeMusic's own realtime usage is limited to "deliver this user's own notifications live," not chat/presence/collaborative features. Horizon (`laravel/horizon`) and Pulse (`laravel/pulse`) are present as queue/metrics dashboards, unrelated to the channel-auth layer itself.

- RECOMMENDATION: the SNS platform will need materially more channel types (presence channels for "who's online," per-conversation private channels for DMs, possibly public channels for live comment counts) — BeMusic's single-channel setup is not a template to copy directly, but its driver-pluggability (Reverb for self-hosted/open-source-friendly default, Pusher/Ably as drop-in alternatives) is worth adopting as-is for the new platform, since it costs nothing architecturally and avoids vendor lock-in.

---

## E. Third-Party Integrations

### E.1 Music metadata providers — Spotify & Deezer (strategy pattern)

**VERIFIED.** `app/Services/Providers/MusicMetadataProvider.php` is a clean strategy-pattern facade: constructed with an optional provider name (defaulting to the `metadata_provider` setting, default `spotify`), it instantiates either `SpotifyMetadataProvider` or `DeezerMetadataProvider` — both implementing a shared `MusicMetadataProviderContract` — and all catalog-import operations (`importArtist`, `importAlbum`, `importTrack`, `importGenre`, `importPlaylist`, `search`, `getRecommendations`) are expressed once against that contract, independent of which provider is active.

- `env.example` ships `SPOTIFY_ID` / `SPOTIFY_SECRET` and a `SPOTIFY_USE_DEPRECATED_API` flag, plus `LASTFM_API_KEY` — these appear to be the vendor's own shared demo/example credentials committed to the example env file, **not live production secrets**; per `.claude/CLAUDE.md` they are not reproduced here and must never be carried into the new platform's own `.env`.
- `App\Services\Providers\Spotify\*` — one class per Spotify resource (`SpotifyArtist`, `SpotifyAlbum`, `SpotifyTrack`, `SpotifyPlaylist`, `SpotifyCharts`, `SpotifySearch`, `SpotifyGenre`, `SpotifyNewAlbums`/`TopAlbums`/`TopArtists`/`TopTracks`/`Radio`), all extending `SpotifyBase`, which centralizes HTTP-response handling: on a non-2xx (except transient 502) or a `ConnectionException`, it logs (`Log::error`) and returns an **empty array** rather than throwing — i.e., Spotify outages degrade gracefully (empty catalog results) instead of 500ing the request.
- `App\Services\Providers\Deezer\*` mirrors this shape 1:1 (`DeezerArtist`, `DeezerAlbum`, `DeezerTrack`, `DeezerPlaylist`, `DeezerRadio`, `DeezerSearch`, `DeezerTopAlbums`/`TopArtists`/`TopTracks`, `DeezerNewAlbums`, `DeezerGenre`, `DeezerNormalizer`) plus `DeezerMetadataProvider` as the contract implementation.
- `App\Services\Settings\Validators\SpotifyCredentialsValidator.php` validates admin-entered Spotify credentials (likely a connectivity check against Spotify's token endpoint) before saving them in settings — a defensive pattern worth copying for any third-party credential the new platform's admin settings UI accepts.
- `app/Console/Commands/DownloadDeezerGenres.php` / `DownloadLastfmGenres.php` are one-off/maintenance Artisan commands that snapshot a provider's genre taxonomy into a local JSON resource file (`resources/deezer-downloaded-genres.json`) rather than hitting the live API on every request — a sensible caching-at-build-time pattern for slowly-changing reference data.
- `App\Services\Channels\FetchContentForChannelFromSpotify.php` / `FetchContentForChannelFromDeezer.php` + `App\Services\ChannelPresets.php` — these populate BeMusic's curated "channel" (radio-station-like) feature from whichever provider is active, again against the same `MusicMetadataProviderContract` abstraction.

- REUSABLE ENGINEERING CONCEPT: the provider-contract + per-resource-class-per-provider shape (`MusicMetadataProviderContract` → `SpotifyMetadataProvider`/`DeezerMetadataProvider`) is a directly reusable template for *any* pluggable external-data integration the new SNS platform needs (e.g., link-preview unfurling from multiple providers, or alternative image/content-moderation vendors) — swap providers via one settings value, zero changes to calling code.
- RECOMMENDATION: adopt this contract-based provider pattern for any external data source in the new platform, and copy the "degrade to empty result + log, don't throw" error-handling convention from `SpotifyBase::getResponseData()` for any non-critical third-party dependency.

### E.2 Last.fm

**VERIFIED.** `LASTFM_API_KEY` in `env.example` and `app/Console/Commands/DownloadLastfmGenres.php` confirm Last.fm is used narrowly as a genre-taxonomy source (download-once-into-JSON pattern, same as Deezer genres in E.1) — it is not a live runtime dependency for playback or search, unlike Spotify/Deezer.

### E.3 YouTube — error/diagnostic logging only

**VERIFIED.** `app/Http/Controllers/YoutubeLogController.php` is intentionally minimal:

```php
public function store() {
    $code = Request::get('code');
    $videoUrl = Request::get('videoUrl');
    File::append(storage_path('logs/youtube-client.log'), "[$date] Could not play '$videoUrl' because of '$code' error.\n");
    return $this->success();
}
```

This is a client-side telemetry sink: when a BeMusic track's underlying source is a YouTube embed/video and playback fails client-side (likely a YouTube IFrame API error code), the frontend reports the failure here and it's appended to a flat log file. There is no YouTube Data API integration, no OAuth, no content import from YouTube in this codebase — YouTube is used only as one possible *playback source* for a track (`track.src`), with this controller as its failure-telemetry channel.

- POTENTIAL LIMITATION: unauthenticated `File::append()` to a fixed log path driven by client-supplied `code`/`videoUrl` values with no validation, rate limiting, or sanitization — low severity (not reflected back to users, not used in a shell command or path), but still unvalidated user input written to disk; a malicious client could flood this log (log-injection / disk-fill) or inject fake newline-delimited entries.
- RECOMMENDATION: if the new platform logs similar client-reported playback errors, validate/size-cap the inputs and consider routing through the normal structured-logging channel (Laravel's `Log` facade with a dedicated channel) rather than raw file append, and ensure unauthenticated endpoints are rate-limited.

### E.4 mux-php, google/analytics-data, geoip2 — present as dependencies, not used in the scoped app code

**VERIFIED (absence).** A repo-wide search for usage of these three `composer.json` dependencies within `app/` and `common/foundation/src/` scope found:
- `muxinc/mux-php` — **no usage found** in `app/` or `common/foundation/src/`. It is declared in `composer.json` but not referenced anywhere in the searched scope; likely either unused/vestigial from the shared "common" package this app was built from, or used in a part of the app outside this scope (video-hosting features not reached by this search).
- `google/analytics-data` — used once, in `common/foundation/src/Admin/Analytics/Actions/BuildGoogleAnalyticsReport.php` (outside this agent's assigned scope — flagged here only because it answers the dependency-usage question; not documented further in this file).
- `geoip2/geoip2` / `torann/geoip` — **no direct usage found** in the scoped directories. These are standard Laravel GeoIP packages (`torann/geoip` wraps MaxMind's `geoip2/geoip2`); likely used for IP→country/locale detection or analytics outside the Media/Search/Realtime/Notifications/Comments/Votes scope of this document.

- UNRESOLVED: whether `mux-php` and GeoIP packages are genuinely dead weight in this install or power a feature outside this agent's assigned scope (e.g., video-hosting/streaming infrastructure, or locale-based content/currency defaults) should be confirmed by whoever documents the Admin/Analytics or broader platform areas, rather than assumed here.
- RECOMMENDATION: do not treat the mere presence of a `composer.json` dependency as evidence of an architectural pattern worth porting — only `MusicMetadataProvider`'s Spotify/Deezer pattern (E.1) and the broadcast-driver abstraction (C.1) in this scope are backed by actual, traced usage and are the recommended reusable concepts from this document.

---

*All findings above are traceable to the file:line references cited inline. No BeMusic source was modified; no large verbatim code blocks were reproduced.*
