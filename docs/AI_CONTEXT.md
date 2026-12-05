# AI_CONTEXT.md — Airline Booking & Management System (master context)

Read this file at the start of every session. It is the adapted version of the
user's Implementation Prompt Pack (5 Dec 2026). The original pack text is the
source of truth for full detail; this file records the environment, the
decisions taken, and every place the spec deviates from the pack.

## 1. Project summary

Two frontends sharing one Laravel API:

- **Customer website**: search flights, compare fare families, book, pay,
  manage booking, check in, boarding pass.
- **Admin portal**: staff manage master data, fleet, schedules, flights,
  inventory, fares, bookings, tickets, payments, refunds, check-in,
  ancillaries, content, users, reports.

Business model: own airline, own inventory — a mini PSS (reservations,
inventory, fares, ticketing records, departure control). Not a GDS reseller.
Primary market: South Sudan (hub JUB / Juba), USD + SSP, mobile-first for
mid-range Android on unreliable networks.

**Brand: SkyGo.** Tokens: navy primary, gold accent (premium), white booking
surfaces, light-grey app backgrounds; light + dark themes (admin dark-ready,
customer light first). Replace any placeholder branding; never use real
airline names/logos.

## 2. Environment (verified 2026-12-05)

| Item | Value |
|---|---|
| Machine | Windows, XAMPP at `C:\xampp` (Apache + MariaDB + PHP) |
| Workspace | `C:\xampp\htdocs\flight` (was empty — greenfield monorepo) |
| PHP | 8.3.36 (CLI on PATH and `C:\xampp\php\php.exe`) |
| Composer | 2.9.2 |
| Node / pnpm | 24.11.1 / 9.15.9 |
| Git | 2.55.0.windows.3 |
| Database | **MariaDB 10.4.32** (`C:\xampp\mysql\bin\mysql.exe`) — DECIDED |
| Redis | none — DECIDED: database queue for dev, Memurai/Redis in prod |
| Docker | not installed — dev runs natively; Dockerfiles still authored |

## 3. Stack (decided — do not substitute)

| Layer | Choice |
|---|---|
| Backend | Laravel 13, PHP 8.3+, modular monolith |
| API | REST JSON `/api/v1`, error envelope `{error:{code,message,details}}`, OpenAPI via `dedoc/scramble` |
| Database | **MariaDB 10.4.32** (InnoDB). See §6 for the mandatory adaptations |
| Queue / cache | **database driver** + `queue:work` in dev; `schedule:work` for the scheduler. Horizon config ships but activates only with Redis in prod |
| Real-time | Laravel Reverb, single node (no Redis needed single-node) |
| Auth | Sanctum SPA cookies (both frontends) + Fortify TOTP 2FA for staff |
| RBAC | `spatie/laravel-permission` |
| Customer site | Next.js 16, React 19, TS strict |
| Admin | Vite + React + TS, shadcn/ui + Tailwind, TanStack Query/Table, RHF + Zod |
| Monorepo | pnpm workspaces + Turborepo |
| API client | generated via `openapi-typescript` + `openapi-fetch` in `packages/api-client` |
| Storage | local disk in dev (S3-compatible + presigned URLs in prod) |
| PDFs | server-side (dompdf or headless browser — pick at Phase 9, justify) |
| Quality | Pest, Larastan ≥8, Pint, ESLint, Prettier, Vitest, Playwright |

Dev run commands (once Phase 0 lands): `php artisan serve` (api),
`php artisan queue:work`, `php artisan schedule:work`,
`php artisan reverb:start`, `pnpm dev` (web), `pnpm dev` (admin).

## 4. Repository layout

```
/
├─ apps/
│  ├─ api/            # Laravel 13 modular monolith
│  ├─ web/            # Next.js 16 customer site
│  └─ admin/          # Vite React TS admin SPA
├─ packages/
│  ├─ ui/             # design tokens + shared components (DataTable, SeatMap, ...)
│  ├─ api-client/     # generated TS client + hooks
│  └─ config/         # eslint, tsconfig, tailwind presets
├─ docker/            # Dockerfiles, nginx, compose (production / later)
├─ docs/              # this file, PLAN.md, ADRs, runbooks, perf logs
└─ .github/workflows/
```

Laravel modules under `apps/api/app/Domain/<Module>` (Models, Actions, DTOs,
Events, Policies, Rules); HTTP under `app/Http/Controllers/Api/V1/<Module>`.
Modules: Identity, MasterData, Fleet, Network, Inventory, Pricing, Booking,
Payments, Ticketing, Servicing, Operations, Content, Reporting,
Notifications, Audit.

## 5. Non-negotiable rules (from pack A4 — unchanged)

1. Correctness before speed for inventory, bookings, payments.
2. No double-selling: inventory/seats change only by atomic conditional SQL
   inside transactions. Never read-check-write.
3. Money = integer minor units + ISO currency. No floats. Documented rounding.
4. All instants stored UTC; each airport stores IANA timezone; schedules
   authored in local time, converted to UTC at generation.
5. Three independent booking state machines: `reservation_status`,
   `payment_status`, `ticketing_status`. Transitions only via Action classes
   that validate state, write history, fire events.
6. `Idempotency-Key` required on booking/payment creation; webhooks idempotent
   by provider event id.
7. Payment confirmed only by verified webhook or server-to-server status
   query — never the browser.
8. Bookings store immutable snapshots of quote, fare rules, tax lines.
9. Append-only audit of every admin write (actor, before/after, IP, UA).
10. Never store card/CVV. Hosted fields/redirects only. Passport/ID encrypted
    at rest. PII redacted from logs. Rate-limit search, PNR lookup, login.
11. Authorization on every endpoint via Policies. Customers see only their
    data. Manage Booking = PNR + surname, rate-limited, uniform errors.
12. No phase completes without tests for its business rules — and the Phase 5
    concurrency suite is a hard gate.
13. Small reviewable changes: migration + factory + seeder + policy +
    resource + form request + test ship together.
14. WCAG 2.2 AA and mobile performance budgets are acceptance criteria.

## 6. MariaDB 10.4 adaptations (REQUIRED — replaces Postgres-only spec parts)

MariaDB 10.4.32 lacks `SKIP LOCKED`, exclusion constraints, partial indexes
and `pg_trgm`. The rules above still hold; implement them this way:

- **Inventory reserve** (unchanged, works): single conditional UPDATE —
  `UPDATE flight_inventory SET held=held+:n, version=version+1 WHERE
  flight_id=:f AND booking_class=:c AND authorized-sold-held>=:n`.
  InnoDB row locks serialize; affected=0 → sold out. Same pattern for
  `flight_seats` (`status='available'` → `'held'`, affected must equal 1).
- **Hold expiry without SKIP LOCKED — claim-then-process**: add
  `claimed_by`/`claimed_at` to `holds`. Worker claims a batch inside a
  transaction: `UPDATE holds SET status='releasing', claimed_by=:w,
  claimed_at=UTC_TIMESTAMP() WHERE status='active' AND expires_at <
  UTC_TIMESTAMP() ORDER BY expires_at LIMIT :n`; then releases inventory
  + seats and marks `expired`. Stale `releasing` rows (claim older than
  timeout) are reclaimable. Idempotent; safe with N parallel workers.
- **Aircraft overlap (replaces GiST exclusion)**: inside one transaction,
  `SELECT * FROM aircraft WHERE id=? FOR UPDATE` to serialize per aircraft,
  then overlap check (including min-turnaround buffer), then insert/update.
  Fallback: `GET_LOCK('aircraft:'||id, 0)`. Covered by concurrency tests.
- **Unique-active-seat-per-passenger** (replaces partial index): virtual
  generated column e.g. `active_seat_key` =
  `IF(status IN ('held','reserved','occupied'), CONCAT(flight_id,'|',
  seat_number), NULL)` + UNIQUE on it (multiple NULLs allowed).
- **Airport autocomplete** (replaces pg_trgm): exact `iata_code` prefix match
  ranked first, then FULLTEXT on (name, city, country). Target <100 ms @10k.
- **CHECK constraints are enforced on 10.4** — keep `sold>=0 AND held>=0 AND
  sold+held<=authorized`, `arrival_at > departure_at`, etc.
- **Timestamps**: `DATETIME(6)`/TIMESTAMP, DB connection timezone `+00:00`,
  app always passes UTC. IANA tz per airport lives in `airports.timezone`.
- **JSON**: MariaDB JSON = LONGTEXT + `JSON_VALID`; snapshots/rule JSON stay.
- If the DB is ever upgraded to MariaDB ≥10.6 or Postgres, the claim pattern
  remains correct; Postgres-only features can then be re-adopted.

## 7. Multi-company scoping (standing rule — full multi-company)

- `companies` (top-level orgs) and `branches` (`company_id` FK — sales
  offices/counters/airport desks).
- **Every** operational/transactional table carries `company_id NOT NULL`;
  branch-operational tables also carry `branch_id` (bookings created at an
  office, payments received at a counter, check-ins at a desk).
- Reference/master data that is genuinely shared (countries, currencies,
  cities, airports, aircraft types) keeps `company_id NULL` = global.
- Traits: `BelongsToCompany` (global scope + auto-fill `company_id` on
  create) and `BelongsToBranch` (same for `branch_id`). Scope resolves from a
  context service: staff session's selected company/branch (top-bar
  switcher, permission `companies.switch`); customers bind to their company.
- Branch-roles (e.g. Check-in Officer at branch X) see only their branch;
  HQ roles see the whole company. Auditors may hold a bypass permission.
- Policies AND global scopes both enforce; isolation tests must prove
  company A cannot read/write company B rows (404, not 403, on direct IDs).
- The customer site resolves its company per host/subdomain or a configured
  default.

## 8. Shared components & locale defaults (standing rules)

- One shared `DataTable` (TanStack wrapper: filters, sort, pagination,
  column chooser, export, status badges) — **every** admin list uses it.
- Shared components in `packages/ui`, used by both apps: `DataTable`,
  `SeatMap` (canvas/list-view pair), `StatusBadge`, `MoneyText`,
  `DateTimeText`, `PageHeader`, `ConfirmDialog`, `EmptyState`,
  `SearchSelect`, `PriceSummary`, `FlightCard`, `FareGrid`, `Stepper`,
  `Countdown`, `FilterPanel`. No page re-implements these.
- `settings` table: default currency, decimal precision, timezone
  (Africa/Juba), date format. All rendering goes through
  `MoneyText`/`DateTimeText` driven by settings. Storage stays minor-units
  + UTC regardless of display settings.

## 9. Working protocol (pack A5 — unchanged)

For each phase: (1) restate scope + assumptions, max 3 blocking questions;
(2) plan files/migrations/endpoints/screens/tests; (3) implement fully;
(4) write tests + show run commands; (5) re-check acceptance criteria with
evidence; (6) handover: deferred items, risks, next prompt. Commit per phase
on `phase-NN-name` branches. Do not skip ahead; do not expand scope.

## 10. Reference screenshots (B13) — all 8 in `docs/reference/`

Third-party concept designs: layout/interaction reference only. Never copy
branding, imagery, logos or text. No real-airline logos anywhere.

| File | Screen | Key details observed |
|---|---|---|
| 01-homepage-B13.1 | Home | Hero photo + floating search card (tabs, trip-type dropdown, From/To+swap, dates, travellers, Search); airport fields show city+code over airport line; trust strip; destination cards w/ from-price+badge; offers email card |
| 02-search-results-B13.2 | Results | Sticky edit-selections bar; left filters (price slider, dep/arr time ranges, connections w/ counts, duration, airline) + Reset All; result count + Sort + Matrix toggle; expandable rows w/ per-leg detail + Luggage/Fare/More tabs; add-to-cart pattern → replace with fare-family Select |
| 03-checkout-B13.3 | Checkout | Stepper Review→Traveller info→Payment→Confirmation; persistent itinerary+price summary column; upgrade upsell card; accordions; sign-in modal; terms checkbox + Complete Purchase; confirmation w/ ref, download/share/calendar, days-to-go |
| 04-admin-dashboard-B13.4 | Admin shell+dashboard | Grouped collapsible sidebar (Flight▸Add/Edit/Schedule/Cancelled…), top search + bell + profile w/ role, booking cards, payment transactions w/ status chips, calendar + Add Flight, flight-details list w/ status badges |
| 05-flight-management-dispatch-B13.5 | Ops board | Dense table; date + 24h/48h/7d toggle; filter/column-chooser/refresh icons; row "..." menu; readiness icon columns |
| 06-aircraft-fleet-B13.6 | Aircraft detail | Dark card: reg prominent (G-UBLQ) + type code + operator + base-airport chip; tiles Flight hours / Flight cycles / Seat Config (90 = 6 gold + 12 premium + 72 economy); tabs Logbook / **Aircraft Layout** (fuselage outline w/ colour-coded cabins) / Service & Maintenance / Capability & Statistics; Reconfigure button. Skip "Hire" tab + "free reconfigurations" — game mechanics |
| 07-seat-map-B13.7 | SeatMap (customer+designer) | A380 wide-body: row numbers top+bottom, letters down sides, cabin section labels, bulkhead walls, exit markers, lav/galley blocks, aisle gaps; legend w/ per-type USD prices (Regular free, Preferred 48, Extra-legroom 150, Premium-Twin 489, Premium 409); icons for accessible/bassinet/exit/unavailable/previous/accompanying/selected; right panel: pax card + seat change (64K→39A Premium Twin) + price + Save selection. Skip "3D cabin view" teaser |
| 08-checkin-dcs-B13.8 | Check-in DCS | 4 channels around unified core: staff admin (RDU→LAX header + "Check-in in progress" chip, pax table name/surname/type ADT-CHD/status/bags/Assign, Complete), mobile (flight card, QR pass, Add-to-Wallet), kiosk (later), counter checklist (ID verified / bag added / pass issued); auto-assign indicator + manual override w/ mini grid + Apply; footer: 136 checked-in / 0 to process / 136 passes issued / ready-to-board |

## 11. Domain glossary (short)

Airport = IATA/ICAO location + tz. Destination = marketing page. Route = OD
pair. Schedule = recurring plan. Flight = dated instance. Cabin class ≠
booking class (Y/B/M buckets) ≠ fare family (customer product). PNR = 6-char
booking ref. Ticket per pax; coupon per segment; EMD-style doc per ancillary.
ADT ≥12, CHD 2–11, INF <2 (lap, no seat; ≤1 per adult; ≤9 pax default).
Hold = timed inventory/seat reservation.
