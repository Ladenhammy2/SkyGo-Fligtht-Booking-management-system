# SkyGo — Airline Booking & Management Platform

Monorepo: Laravel 13 API + Next.js 16 customer site + Vite/React admin SPA.

## Layout

| Path | What |
|---|---|
| `apps/api` | Laravel 13 modular monolith (`app/Domain/<Module>`) |
| `apps/web` | Next.js 16 customer website (App Router, TS strict) |
| `apps/admin` | React + TypeScript admin SPA (Vite, shadcn/ui, TanStack) |
| `packages/ui` | Design tokens + shared components (DataTable, SeatMap, …) |
| `packages/api-client` | Generated TS client from `openapi.json` + typed hooks |
| `packages/config` | eslint / tsconfig / tailwind presets |
| `docker/` | Production Dockerfiles + compose (requires Docker) |
| `docs/` | `AI_CONTEXT.md`, `PLAN.md`, ADRs, runbooks, perf logs, reference screenshots |

## Prerequisites (native dev on Windows/XAMPP)

- PHP 8.3+ with `pdo_mysql`, `mbstring`, `openssl`, `curl`, `gd`, `zip`, `bcmath`
- Composer 2.x
- Node 20+ and pnpm 9+
- MariaDB/MySQL running (XAMPP control panel → MySQL Start) with a `flight`
  database: `mysql -u root -e "CREATE DATABASE flight CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"`

## Setup (fresh clone → running)

```bash
composer install --working-dir=apps/api
cp apps/api/.env.example apps/api/.env   # fill DB creds
php apps/api/artisan key:generate
php apps/api/artisan migrate --seed
pnpm install
pnpm --filter @skygo/api-client run generate   # after API serves openapi.json
```

## Run (auto-start — XAMPP)

The stack self-starts at Windows logon — no manual servers needed:

- `skygo-up.bat` (repo root) starts whatever is missing: MariaDB, Apache,
  `schedule:work` (runs the every-minute jobs AND drains the queue via
  `queue:work --stop-when-empty`, same pattern as the pay project), Reverb,
  and `next dev` on :3000. Idempotent — safe to re-run after a crash.
- `start-skygo.vbs` in the user Startup folder invokes the bat with no
  console window at every logon.

Then browse `http://localhost/flight` (web), `http://localhost/flight/admin`
(admin SPA — rebuild `apps/admin` to refresh it), `http://localhost/flight/api`.

Manual alternative (each in its own terminal):

```bash
php apps/api/artisan serve            # API      → http://localhost:8000
php apps/api/artisan queue:work       # jobs (optional — scheduler drains too)
php apps/api/artisan schedule:work    # scheduler (hold expiry + queue drain)
php apps/api/artisan reverb:start     # websockets → ws://localhost:8080
pnpm --filter @skygo/web dev          # customer site → http://localhost:3000
pnpm --filter @skygo/admin dev        # admin       → http://localhost:5173
```

## Verify

```bash
pnpm turbo run lint typecheck test    # frontends + packages
composer --working-dir=apps/api test  # pest + larastan + pint --test
curl http://localhost:8000/api/v1/health
```

## Conventions (summary — full rules in `docs/AI_CONTEXT.md`)

- Money = integer minor units + ISO currency code; render via `MoneyText`.
- Instants stored UTC; display via `DateTimeText` (settings-driven format).
- Inventory/seats change only via atomic conditional SQL in transactions.
- Bookings have three state machines: reservation / payment / ticketing.
- Every scoped table carries `company_id` (and `branch_id` where
  branch-operational) via `BelongsToCompany`/`BelongsToBranch` traits.
- Every admin list uses the shared `DataTable`; no hand-rolled tables.
- `Idempotency-Key` on booking/payment creation; webhook-confirmed payments only.

### Apache layout (XAMPP)

Everything is served from `http://localhost/flight` via
`apache/conf/extra/httpd-flight.conf` (Include'd from `httpd.conf`):

| App | URL | Served by |
|---|---|---|
| Web (public site) | `http://localhost/flight` | Apache → proxy → `next dev` on :3000 (`basePath: /flight`) |
| API | `http://localhost/flight/api/v1` | Apache/PHP → `apps/api/public` via rewrite → `/flight/index.php` |
| Admin | `http://localhost/flight/admin` | Apache → `apps/admin/dist` (run `npm run build` in `apps/admin`) |

Dev servers (`:8000`, `:3000`, `:5173`) still work directly; only the web
needs node under Apache — HMR websockets are proxied too.