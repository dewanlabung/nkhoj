---
name: deployment-devops
description: Use when configuring deployment, Docker/infrastructure, migrations, or the update/release process for the independent SNS platform — grounded in a verified review of Sngine v5.1's Docker reference stack and its genuinely mature self-update/migration system.
---

# Deployment & DevOps

## Purpose

Configure deployment, infrastructure, and release processes that are secure by default and avoid the specific infrastructure gaps verified in Sngine v5.1's reference stack, while reusing the genuinely good ideas in its self-update design.

## When to activate

- Writing or reviewing Docker/Compose/CI configuration.
- Planning a migration/release process.
- Reviewing Nginx/webserver config for a new deployment.
- Planning horizontal scaling for realtime/queue workers.

## Architectural principles (verified from Sngine)

1. **Never hardcode default credentials, even in a reference/dev stack.** Sngine's Docker reference stack (Nginx + PHP-FPM 8.5 + MySQL 8 + Redis + phpMyAdmin) uses hard-coded `root`/`root` MySQL credentials (`sns-docs/deployment/docker-setup.md`). Even a local dev-only Compose file should generate/require real secrets via `.env`, not ship a hardcoded default that could be copy-pasted into a real deployment.
2. **Don't co-locate unrelated long-running processes in one container.** Sngine's reference stack runs the Node.js realtime socket server inside the same container as PHP-FPM — this couples their lifecycles, scaling, and failure domains for no architectural reason. Give the realtime server (Reverb, per `messaging-notifications` skill) its own container/process, scaled independently.
3. **Reproduce the webserver-layer security posture — it's good.** Sngine's Nginx config is deliberately hardened: double-extension upload blocking, a full deny on `uploads|backups|cache` paths, and a static-only allowlist for the plugins directory. Any deployment of this platform should have the equivalent: uploaded/user-generated content served from a path that can never execute PHP, explicit deny rules on backup/cache directories, and no plugin/package directory servable as executable code.
4. **Use real migrations, not a signed-manifest/update-folder system.** Sngine's self-update system (`includes/functions-updates.php`) is genuinely well-engineered — RSA-SHA256-signed update manifests, a resumable multi-step staged pipeline (download→stage→verify→backup→swap→after→finish) that survives PHP timeouts via a cursor, idempotent `ALTER TABLE` via live schema introspection, and crash-safe maintenance mode that auto-expires after 15 minutes unless explicitly held. None of that machinery is needed for an in-house Laravel app — **Laravel's own versioned, rollback-capable migrations replace it entirely** — but the *qualities* it optimizes for (resumability, idempotency, crash-safety, a bounded maintenance window) are worth preserving as explicit release-process requirements even without the signed-manifest mechanism.
5. **Cron belongs in the platform the same way Sngine does it well.** Sngine's cron is a mature subsystem: externally-hit but hash-authenticated, uses a MySQL `GET_LOCK` mutex, self-throttles daily/hourly blocks. Laravel's `schedule:run` via real system cron + queued jobs gets the same properties (no overlapping runs, scheduled cadence) with less custom code — use it, don't reinvent the hash-auth-endpoint pattern.

## Implementation guidelines

- `.env`-driven secrets everywhere, including in local Docker Compose files; never a hardcoded credential in version control.
- Separate containers/processes for: web (PHP-FPM/Nginx or Octane), queue workers, the scheduler, and the Reverb realtime server — each independently scalable and restartable.
- Nginx (or equivalent) config denies execution and direct access to storage/backup/cache paths by default; this is a day-one requirement, not a hardening pass added later.
- CI runs the full test suite + a migration-rollback check + static analysis before any deploy.

## Database considerations

- Migrations run as part of the deploy pipeline with a maintenance-window policy (even if brief) for any migration that isn't purely additive — matching the "bounded maintenance window" quality worth preserving from Sngine's update system.
- Backups before any destructive migration, verified restorable (not just taken) — Sngine's update system tests its backup/restore path; this platform's release process should too.

## Security requirements

- No default/hardcoded credentials anywhere, dev or prod.
- Uploaded/user content served from a non-executable path, with the Nginx-level deny rules described above.
- Secrets (API keys for payment/AI/storage providers) via environment variables or a secrets manager, never committed.

## Common failure patterns to avoid

- A reference Docker Compose file with real-looking default credentials that get carried into an actual deployment unchanged.
- Co-locating a stateful long-running process (realtime server) with the stateless web tier.
- Treating "we have migrations" as sufficient without also having a rollback test and a backup/restore verification step.

## Debugging procedures

- Deployment-time failure → check migration rollback path first, then container/process boundaries for anything that should be independently restartable but isn't.
- Realtime server not scaling → check it isn't still co-located with another process or running as a single uncontainerized daemon.

## Testing requirements

- CI gate: migration-rollback check, full test suite, static analysis, and a check that no secret/credential is hardcoded in any committed config file.

## Documentation requirements

- Document the deploy/release process and the maintenance-window policy in `sns-docs/deployment/`.

## Cross-system update (BeMusic, 2026-12-29)

Laravel BeMusic's maintenance/upgrade posture (`sns-docs/research/bemusic/19-upgrade-and-maintenance-guide.md`) adds a concrete, independent finding worth guarding against via CI, not just at release time:

6. **Static-analysis/linting tooling configuration drifts out of sync with the actual stack it's meant to check.** BeMusic's `rector.php` targets PHP 8.0/Laravel 9.0 rule sets (and only scans part of the codebase) while the app actually runs PHP 8.2+/Laravel 12 — a two-to-three-version gap between what the tooling checks for and what's actually shipped. This is a maintenance-drift signal, not a bug in the app itself: a recurring CI check (or a scheduled dependency/tooling-config audit) should confirm lint/static-analysis/Rector rule-set versions track the actual `composer.json` constraints, so this platform's own tooling doesn't quietly fall multiple major versions behind its own stack the way BeMusic's did.
7. **Composer version-constraint discipline is otherwise a reasonable reference.** BeMusic's constraints are mostly sensible caret ranges with few exact pins, and most migrations missing a `down()` method were genuinely hard-to-reverse data migrations rather than careless omissions — a reasonable bar to match (not exceed) for this platform's own migration discipline.

## References

- `sns-docs/deployment/docker-setup.md` — the Docker reference stack findings.
- `sns-docs/deployment/update-migration-system.md` — the self-update system's engineering qualities worth preserving.
- `sns-docs/architecture/overview.md` — the Nginx-layer security posture worth reproducing.
- `sns-docs/research/bemusic/19-upgrade-and-maintenance-guide.md` — BeMusic's independently verified upgrade/maintenance findings.
- `sns-docs/architecture/cross-system-analysis/09-reusable-patterns.md` — the direct comparison this update summarizes.
