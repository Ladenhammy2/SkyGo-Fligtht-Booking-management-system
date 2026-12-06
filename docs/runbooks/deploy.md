# Runbook — deploy + rollback + expand/contract

## Zero-downtime sequence

`ops/scripts/deploy.sh <release-tag>` implements it; the contract:

1. **Pre-check** — pending jobs count, tag exists, on-call acknowledged.
2. **`FEATURE_READ_ONLY=true`** — every mutating API verb 503s except
   auth + provider webhooks (`EnsureWritable`). Reads stay live; the site
   shows a maintenance note instead of half-writes.
3. **`php artisan down`** (optional for the API; keep for the brief lock
   around the flip if zero failed writes are required).
4. **Checkout tag + `composer install --no-dev` + `migrate --force`.**
   Migrations MUST be expand-only (see below) so the *previous* release
   could still serve against the new schema if needed.
5. **Caches** — `config:cache`, `route:cache`, `event:cache`;
   `queue:restart` so workers reload code on the next loop.
6. **`php artisan up` + smoke** — `/up` then a real API call.
7. **`FEATURE_READ_ONLY=false`** + announce (Sentry release marker via
   `SENTRY_RELEASE`).

## Expand/contract migration rules

| Do (expand) | Don't (contract — needs a follow-up release) |
|---|---|
| New table | Drop table/column still read by old code |
| New nullable column, or with `->default()` | `NOT NULL` without default |
| New index | Rename column (`change()` on name) |
| Widen column (`varchar(40)→text`) | Narrow column, change type |
| Backfill via `chunkById` in the migration | Rewrite whole tables |

Contract changes ship in **release N+1** after code stops touching the old
shape (the document_no encryption shipped widen+re-encrypt in one
migration only because the column is read-whole — the safe multi-step is
documented in the migration header).

## Rollback

`git checkout <prev-tag> && php artisan migrate:rollback` (only if the
deploy's migrations have a working `down()` — test in staging). Queue
workers re-restart (`queue:restart`). If `migrate:rollback` is unsafe,
keep the new schema (it is backward-compatible by rule) and roll back
only the code.

## First deploy checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` real
- [ ] `SENTRY_LARAVEL_DSN`, `SENTRY_ENVIRONMENT=production`, `SENTRY_RELEASE=<tag>`
- [ ] `SKYGO_CORS_ORIGINS` = real admin+web origins
- [ ] `SKYGO_THROTTLE_PUBLIC=60,1` (leave default)
- [ ] `PAYMENTS_ENABLED` excludes `fake`
- [ ] `QUEUE_CONNECTION` + worker under supervisor/systemd
- [ ] `schedule:run` cron `* * * * *` (holds sweep, metrics refresh, alerts)
- [ ] `backup.sh` cron + offsite copy; restore drill scheduled monthly
- [ ] `BROADCAST_CONNECTION=reverb` + `reverb:start` supervised
