# Runbook — rate limits, throttling, feature flags

## Throttle map (`routes/api.php`)

| Surface | Limit | Bucket key |
|---|---|---|
| `GET /search`, pricing, `POST /bookings` tree, manage mutations, payment polling | `SKYGO_THROTTLE_PUBLIC` (default `60,1`) | shared `domain\|ip` guest bucket — **all** these routes count together |
| `POST /manage/lookup` | `10/min` | dedicated `manage-lookup` prefix |
| `POST /manage/otp` | `5/min` | dedicated `manage-otp` prefix |
| `POST /manage/verify` | `10/min` | dedicated `manage-verify` prefix |
| `POST /webhooks/{provider}` | `120/min` | shared guest bucket |
| authenticated (`auth:sanctum`) | per-user id, not ip | user id |

## Playbook

- **429 storm from one source**: `grep` nginx/Apache access log for the IP;
  if abusive, block at edge (the app limiter is the last line, not the first).
- **Legit traffic saturating the bucket**: raise `SKYGO_THROTTLE_PUBLIC`
  env (e.g. e2e uses `600,1`); the *sensitive* manage/OTP buckets stay
  tight regardless — don't raise those.
- **429 after deploy**: `config:cache` was rebuilt with a stale
  `skygo.throttle.public` — `php artisan config:clear`.

## Feature flags (`config/features.php`, env `FEATURE_*`)

| Flag | Off means |
|---|---|
| `read_only` | all mutating verbs 503 (deploy freeze) — auth + webhooks exempt |
| `cms` | public `/cms/*` 404 (web falls back to static content) |
| `checkin` | `/manage/{pnr}/checkin*` 404 — self-service check-in off; desk still works via admin |
| `disruption_selfservice` | manage rebook/refund 404 — ops console still works |

`Feature::enabled('x')` is the only read path — a later admin UI can layer
settings-table overrides behind it without touching call sites.
