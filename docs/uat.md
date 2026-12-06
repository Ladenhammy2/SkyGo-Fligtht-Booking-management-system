# UAT — Phase 15 sign-off script

Audience: release owner + one ops user. Prerequisites: dev servers up
(`php artisan serve` :8000, web :3001, admin :5173, `queue:work`,
`reverb:start`), MariaDB `flight` seeded.

## 1. Security headers (5 min)

```bash
curl -si http://127.0.0.1:8000/api/v1/destinations \
  -H 'Origin: http://localhost:3001' | grep -iE 'x-content|x-frame|content-security|referrer|permissions|access-control'
```

Expect: `nosniff`, `DENY`, `default-src 'none'; frame-ancestors 'none'`,
`strict-origin-when-cross-origin`, `camera=()...`,
`Access-Control-Allow-Origin: http://localhost:3001` (allow-listed) and
**absent** ACAO for `Origin: https://evil.example`.

```bash
curl -si http://127.0.0.1:8000/api/v1/destinations -H 'Authorization: Bearer x' | grep -i cache-control
```
Expect `no-store, private` on a credentialed request.

## 2. Feature flags (3 min)

```bash
cd apps/api && php artisan tinker --execute="config(['features.read_only'=>true]);"
curl -s -X POST http://127.0.0.1:8000/api/v1/bookings -d '{}' -H 'Content-Type: application/json'
```
Expect `503 read-only`. `GET /api/v1/destinations` still 200.
`php artisan tinker --execute="config(['features.read_only'=>false]);"` to reset (dev .env stays false).

## 3. Alert sweep (3 min)

```bash
php artisan ops:check-alerts
php artisan tinker --execute="echo App\Models\Alert::query()->orderByDesc('id')->first()->kind;"
```
Expect `0 alert(s) raised` when healthy, or explainable kinds
(`no_aircraft` on fixture data is normal). Force one: temporarily set
`OPS_DISK_FREE_BYTES` to a huge number → sweep → `disk_space` critical.

## 4. Backup → timed restore (10 min)

```bash
ops/scripts/backup.sh backups
ops/scripts/restore.sh backups/flight_<stamp>.sql.gz   # drill target
```
Expect `restore complete in Ns — 89 tables`. Record N here: **6 s**
(2026-12-06, dev volume). Drop `flight_restore_check` after.

## 5. Reports reconcile (2 min)

Admin → Finance → Reports → Reconciliation — `difference` totals = 0.
Export CSV + XLSX both open correctly.

## 6. Account + privacy (5 min)

`/account` → register → add traveller → Trips → Privacy → "Export my
data" → JSON contains the account email + traveller (document_no arrives
decrypted; it is ciphertext at rest — spot-check
`SELECT document_no FROM booking_passengers LIMIT 1` starts `eyJ`).

## 7. Regression (30 min)

```bash
apps/api: php artisan test            # expect ~319 green
apps/web: npx playwright test         # expect 38 green (worker + reverb up)
apps/api: vendor/bin/phpstan analyse  # 0 errors
apps/api: vendor/bin/pint --test      # clean
apps/admin + apps/web: npm run build  # both green
```

## Sign-off

| Gate | Result | Sign |
|---|---|---|
| Zero crit/high advisories | composer 0, pnpm 0 | |
| Restore drill timed | 6 s, 89 tables | |
| Alerts fire | disk_space forced-verified | |
| Headers + CORS | verified §1 | |
| Flags work | 503 verified §2 | |
| Reports reconcile | diff 0 | |
| Full regression | Pest + Playwright green | |
