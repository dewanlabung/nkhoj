# Sngine 5.1 — Docker Deployment Topology

## Verified from
- `sngine/docker/docker-compose.yml` (full file, 78 lines)
- `sngine/docker/nginx/conf.d/default.conf` (full file, 332 lines)
- `sngine/docker/php/dockerfile` (full file, 32 lines)
- `sngine/docker/php/custom.ini`, `sngine/docker/php/docker-entrypoint-node.sh` (listed, not fully read)
- `sngine/composer.json`, `sngine/composer.lock` (dependency `php` constraints, e.g. `^8.1`)

## 1. Services (`docker-compose.yml`)

| Service | Image / build | Role |
|---|---|---|
| `nginx` | `nginx:stable` | Reverse proxy + static file server + **the web app's router** (see `request-routing.md`). Mounts the whole repo root (`../.:/var/www/html`), the bundled `nginx/conf.d`, and an external `.my-certs` path for TLS certs. Exposes 80/443. |
| `php` | built from `docker/php/dockerfile` | PHP-FPM application server, **plus the Node.js real-time socket server** (see §3). Mounts the whole repo root read-write. Depends on `mysql` and `redis`. |
| `mysql` | `mysql:8.0` | Primary datastore. Root password hard-coded to `root` in the compose file (`:39`) — **development-only default**, must be overridden via environment/secret for any real deployment. Data persisted to a named volume `sngine_db_data`, declared `external: true` (`:76-77`), meaning the operator must create this volume out-of-band before first run. Exposes 3306 to the host. |
| `phpmyadmin` | `phpmyadmin:latest` | DB admin UI, pointed at the `mysql` service, also using the `root`/`root` credentials. Exposed on host port 8080. Should not be enabled in production. |
| `redis` | `redis:latest` | Cache/queue/session backing store (matches `predis/predis` in `composer.json`). No password set, no persistence volume configured — ephemeral by default. Exposed on host port 6379. |

All services use `restart: always` except their implicit dependency ordering (`depends_on`), which in Compose only
guarantees container **start order**, not "MySQL is actually accepting connections" — the `mysql` service does
define a `healthcheck` (`mysqladmin ping`, `:44-48`) but neither `php` nor `nginx` declare
`condition: service_healthy`, so a cold-start race (PHP trying to connect before MySQL is ready) is possible.

## 2. PHP image (`docker/php/dockerfile`)

- Base image: `php:8.5-fpm` (`:1`) — notably **ahead of** the minimum PHP versions declared by Composer
  dependencies (`composer.lock` shows several packages requiring `php: ^8.1`), meaning 8.5 is the deployment
  team's chosen target, not a floor forced by dependencies; the actual production minimum should be confirmed
  against the full dependency tree before committing to a Laravel app's own `composer.json` floor.
- Installs system packages for image/video handling and compression: `libwebp-dev`, `libxpm-dev`, `zlib1g-dev`,
  `libfreetype6-dev`, `libjpeg-dev`, `libpng-dev`, `libzip-dev`, `unzip`, `libicu-dev`, `libmagickwand-dev`,
  `imagemagick` (`:4-9`).
- Compiles/enables PHP extensions: `gd` (with freetype+jpeg), `zip`, `mysqli`, `pcntl`, `intl`, and `imagick` via
  PECL (`:10-13`). `mysqli` confirms the app talks to MySQL via the mysqli extension (not PDO) — consistent with
  the `$db->query()` / `->num_rows` / `->fetch_assoc()` calls seen throughout `includes/class-user.php` and the
  traits.
- Installs **Node.js 24** inside the same image (`:15-22`) — the PHP container is also the Node container.
- Copies `custom.ini` into `conf.d` (upload limits etc., matching Nginx's `client_max_body_size 8G` in
  `default.conf:14`) and a custom entrypoint script, `docker-entrypoint-node.sh`, which — per the Dockerfile
  comment (`:27`) — "install[s] the NodeJS socket server deps on start if missing, then run[s] PHP-FPM." The
  container's actual `CMD` is `php-fpm` (`:31`), with the Node socket server apparently started as a side-effect
  of the custom `ENTRYPOINT` rather than as its own Compose service.

## 3. Real-time layer

`sockets/` ships both a `node` and a `php` implementation (directory listing only, not read in depth); Nginx
proxies WebSocket traffic for `/socket.io/` to `php:3000` (`default.conf:32-40`, `proxy_pass
http://php:3000`), confirming the Node process runs **inside the same container as PHP-FPM** on port 3000, not as
an independently scaled service. `composer.json` also lists `workerman/phpsocket.io` (`:25`), suggesting a
PHP-based Socket.IO-compatible server is available as an alternative/fallback to the Node implementation — the
Dockerfile/entrypoint choice of "install Node deps on start" suggests Node is the one actually exercised by this
reference compose file. This single-container coupling of web app + realtime server is a scaling constraint worth
re-architecting (see below).

## 4. Nginx routing/security highlights (deployment-relevant, detail in `request-routing.md`)

- Forces HTTP→HTTPS redirect (`default.conf:1-5`).
- `client_max_body_size 8G` (`:14`) — large uploads allowed at the proxy layer; must stay in sync with PHP's
  `upload_max_filesize`/`post_max_size` in `custom.ini` and with any object-storage (S3/GCS) upload limits.
- All `.php` requests are fastcgi-passed to `php:9000` (`:19-24`), the standard PHP-FPM port.
- Denies access to VCS/dotfiles (`.ht`, `.svn`, `.git`, `:26-28`).
- `content/uploads/` is explicitly denylisted for execution of a long list of script/markup extensions and for
  any filename with two extensions (e.g. `evil.php.jpg`, `:43-52`) — a double-extension upload bypass mitigation.
- `content/backups/` and `content/cache/` are fully denied from the web (`:55-62`).
- `content/plugins/` only serves a safelist of static asset extensions, denying everything else including PHP
  execution (`:63-70`).
- Theme `src/` directories (pre-build source, `:71-74`) and dotfile/config-like extensions
  (`.htpasswd/.ini/.log/.sh/.inc/.bak/.tpl`, `:76-78`) and build manifests (`composer.json`, `composer.lock`,
  `package.json`, `package-lock.json`, `vite.config.*`, `:81-84`) are all denied — a reasonably thorough
  "don't leak build/config internals" posture already encoded at the web-server layer.

## What could be improved
- **Hard-coded `root`/`root` MySQL credentials** in the committed `docker-compose.yml` (`:38`, `:61-62`) are a
  real secret-management risk if this file is ever used as-is outside local development; should be parameterized
  via `.env` + Docker secrets before any shared/staging use.
- **No healthcheck-gated startup ordering** between `php`→`mysql`/`redis`, only Compose's best-effort
  `depends_on`, risking cold-start connection failures.
- **PHP-FPM and the Node realtime server share one container/image**, preventing independent scaling (e.g.
  horizontally scaling PHP-FPM workers without also duplicating the realtime server, or vice versa) and
  complicating zero-downtime deploys of one without restarting the other.
- **No separate queue-worker service** is defined despite `predis`/Redis being present — background job
  processing (notifications, AI calls, media transcoding via the `ffmpeg` function module) appears to run
  synchronously within the request or via `cronjob.php`, not via a dedicated worker process.
- `phpmyadmin` exposed by default in the same compose file as the "production-shaped" stack is a bundled
  attack-surface increase that should be opt-in/profile-gated.

## How this maps to a Laravel rewrite
- Keep the same high-level shape (Nginx + PHP-FPM + MySQL + Redis) but split the realtime server into its own
  Compose service/image (e.g. Laravel Reverb, or a dedicated Node/Socket.IO service) so it can be scaled and
  deployed independently of PHP-FPM.
- Add a dedicated `queue-worker` service (`php artisan queue:work`) backed by the same Redis instance, replacing
  ad hoc synchronous processing and `cronjob.php`-driven background work with Laravel's queue + scheduler
  (`php artisan schedule:run` via a cron entry or a `schedule-worker` container).
- Externalize all credentials (`DB_*`, Redis, mail, third-party SDK keys — see `engineering/system-inventory.md`
  for the full list of SDKs needing secrets) into `.env` + container secrets, never into the committed compose
  file.
- Reproduce the Nginx upload-directory execution denylist and double-extension protection verbatim (or stronger)
  for Laravel's `public/storage` symlink and any direct-to-disk upload paths, since this is a proven, necessary
  mitigation independent of the application framework behind it.
- Add explicit `depends_on: condition: service_healthy` (Compose v2+) for `mysql` and `redis` before `php` starts,
  and give `phpmyadmin` (or an Adminer equivalent) its own Compose profile so it's excluded by default from
  non-local environments.
