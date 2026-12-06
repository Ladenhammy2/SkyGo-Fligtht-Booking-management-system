# OWASP-style security review — Phase 15

Date: 2026-12-14 · Scope: `apps/api` (Laravel 12 JSON API), `apps/web`
(Next.js), `apps/admin` (Vite SPA). Method: manual review of authz,
injection, headers, CORS, uploads, crypto, rate limiting, error handling,
dependency audit, PII handling.

## Dependency audit

| Tool | Result |
|---|---|
| `composer audit` | **0 advisories** |
| `pnpm audit --prod` | **1 high** — `zod@3.25.76` (GHSA-mrhx-c7xc-m3w5) → **fixed** to `zod@^4.6.6` (admin recompiled clean; `zodResolver` unused so no resolver API impact) |

## Findings & resolutions

| # | Area | Finding | Resolution |
|---|------|---------|------------|
| 1 | Security headers | None set — no CSP/XFO/nosniff/HSTS | `App\Http\Middleware\SecurityHeaders` appended globally: `default-src 'none'; frame-ancestors 'none'` (JSON API needs no resources), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` off, HSTS when `secure()` |
| 2 | Response caching | Credentialed responses could be stored by intermediaries | `Cache-Control: no-store, private` when request carries bearer/`X-Booking-Token`/`?token=` or resolves a user |
| 3 | CORS | `allowed_origins: ['*']` — any site could read the API from a browser | Env allow-list `SKYGO_CORS_ORIGINS` defaulting to `config/skygo.php` admin+web URLs; no credentials so blast radius stays small but the wildcard is gone |
| 4 | Rate limits | Shared `domain|ip` guest bucket at 60/min; suite needed headroom | `skygo.throttle.public` env knob (`SKYGO_THROTTLE_PUBLIC`) — prod keeps 60/min, dev/e2e run 600/min. Sensitive manage/OTP buckets keep dedicated 5–10/min prefixes so a spammed lookup can't starve OTP |
| 5 | Uploads | Image-only validation (`mimes:jpeg,jpg,png,webp,gif`, ≤8 MB) | **OK** — `MediaService` stores under UUID names on `public` disk; no user-controlled path/extension; SVG excluded (XSS vector); PHP/.htaccess not permitted by `image` rule |
| 6 | PII at rest | `document_no` (passport/ID) stored plaintext on `booking_passengers` + `customer_travellers` | `encrypted` cast on both models; columns widened `varchar(40)→text`; backfill migration re-encrypts existing rows (idempotent `eyJ` prefix check); column is never filtered on so no blind index needed |
| 7 | PII in logs/audit | `AuditWriter::REDACTED` missed `access_token`, `document_no`, `document_expiry` | Added to the global redact list — defence-in-depth for any model enabling `Auditable` later |
| 8 | Injection | All queries via Eloquent/QueryBuilder bindings; `selectRaw` only with literal fragments + bound params (SIGNED casts for unsigned-subtraction) | **OK** — no string-interpolated user input into SQL found |
| 9 | Mass assignment | `#[Fillable]` attributes whitelists on every model; requests validate via `FormRequest` rules | **OK** |
| 10 | AuthN/Z | Sanctum bearer + booking `access_token` (hash_equals), `permission:` middleware on admin, `BelongsTo*` global scopes for tenancy, OTP step-up on manage mutations | **OK** — `AuthorizeToken` compares with `hash_equals` |
| 11 | Error envelope | Consistent `{error:{code,message,details}}`; 429/403/404/422/503 mapped; stack traces only under `app.debug` | **OK** |
| 12 | Sessions/CSRF | Bearer-token API; `statefulApi()` for SPA cookie auth limited to env'd domains; `api/*` exempt from CSRF (bearer, not cookie, is the auth) | **OK** |

## Residual / accepted risk

- `mail` log channel writes full notification bodies (OTP codes, passenger
  names) into `storage/logs/laravel.log` in dev — that is the `log` mailer
  doing its job; production uses a real transport (`MAIL_MAILER`).
- `p95`/error-rate alerting is proxied by `job_failures` (failed_jobs/h)
  until Sentry APM ships real latency buckets — flagged in the alert
  runbook.
- `throttle:60,1` is a shared guest bucket — one abusive client can starve
  other guests on the same IP (NAT). Mitigate at the edge (WAF/CDN) for
  production; documented in `docs/runbooks/rate-limits.md`.
