# PLAN.md — Master Implementation Plan

Companion to `AI_CONTEXT.md`. Decisions recorded 2026-12-05.

## Decisions taken

| Decision | Choice | Consequence |
|---|---|---|
| Database | MariaDB 10.4.32 (XAMPP) | §6 adaptations in AI_CONTEXT.md are mandatory: claim-then-process expiry, `FOR UPDATE` aircraft locks, generated-column unique keys, FULLTEXT autocomplete |
| Queues/cache | database driver now | `queue:work` + `schedule:work` in dev; Horizon deferred until Redis in prod |
| Scoping | Full multi-company | `companies` + `branches` + `BelongsToCompany`/`BelongsToBranch` traits on every table; context switcher; isolation tests |
| Screenshots | All 8 received → `docs/reference/` | Visual specs recorded in AI_CONTEXT §10 and per-phase notes below |
| Brand | **SkyGo** | Navy primary / gold accent / white surfaces / grey app bg; dark-mode-ready admin |

Open items owed by the user (pack Part E — business decisions): licensed
imagery, real routes/fleet/airports for seeds, payment-provider
contracts (MTN MoMo / Digicash / cards), ticketing arrangement
(TicketNumberAllocator stays behind its interface), regulator requirements,
data-protection/retention policy.

---

## Phase 0 — Foundation, tooling, CI  *(branch `phase-00-foundation`)* ✅ DONE 2026-12-05

Built: Laravel 13.45 API on MariaDB 10.4 (migrated, 5 pest tests green),
Next.js 16.5 + React 19.3 customer site, Vite 8 + React admin SPA (smoke page
hits `/api/v1/health` via dev proxy), packages/ui (SkyGo tokens, DataTable,
MoneyText, DateTimeText, LocaleProvider), packages/api-client (openapi-fetch
wrapper + committed stub schema for CI drift check), packages/config
(tsconfig/eslint/tailwind theme). Quality green: pest 5/5, Larastan level 8,
Pint, eslint 10 typed-lint, tsc across 5 packages (turbo 11/11). Deltas from
pack: Horizon→`suggest`+prod image only (no pcntl on Windows); Pest 4.7.8
(PHP 8.3 caps Pest 5.x); eslint 10 kept despite peer warnings (works); Vite
template's oxlint swapped for shared ESLint config; TS standardized at 5.9.3
(scaffold had TS 7); laravel/boost 2.11 installed per project CLAUDE.md.
Deferred: docker compose run locally (no Docker); Redis/Horizon activation;
openapi.json export artifact wiring in CI (scramble:export works).

- pnpm workspaces + Turborepo; `apps/api` Laravel 13, `apps/web` Next.js 16,
  `apps/admin` Vite React TS; `packages/ui|api-client|config`.
- API: MariaDB DSN, database queue/cache/session drivers, Reverb (single
  node), Sanctum, Pest, Larastan 8+, Pint, Scramble; `/up` + `/api/v1/health`
  (db, queue, storage checks); `.env.example` fully documented.
- Docker: production multi-stage Dockerfiles for api/web/admin + compose
  authored but not runnable locally (documented).
- GitHub Actions: lint/static/tests (MariaDB service), frontend checks,
  build, `openapi.json` artifact, regenerated-client diff gate.
- `docs/adr/0001` modular monolith; README with one-command native setup
  (`make up` equivalent for Windows: a `dev.ps1`/documented commands).
- Conventions: Action classes, DTOs, enums, base API Resource + error
  envelope, request-id middleware, JSON logs.
- **Gate**: fresh clone → running <10 min; CI green; health reports deps.

## Phase 1 — Identity, tenancy, RBAC, audit  *(`phase-01-identity`)* ✅ DONE 2026-12-05

Quality green: pest 45/45 on real MariaDB (148 assertions), Larastan level 8,
Pint, admin SPA tsc + eslint clean + vite build. Deltas from spec: 6 seeded
roles (super-admin, company-admin, manager, finance, agent, support) covering
the 17-role catalog's union of 65 permissions — finer roles deferred until
modules needing them exist; topbar notifications deferred to Phase 14 (no
notification source yet); DB-role REVOKE N/A — app enforces, MariaDB grants
are deployment-managed. Auth is bearer-token first (Sanctum); Fortify under
`web` middleware keeps its transient session only for the 2FA challenge.
Admin SPA: login + inline 2FA step, invite acceptance page, navy grouped
sidebar with permission-hiding (screenshot 4), company/branch switcher in
topbar, Dashboard KPIs, Users+Invites, Roles permission matrix, Companies &
Branches, Approvals queue, Audit Log viewer — all lists on shared DataTable.

- `companies`, `branches`, `settings` (currency, precision, tz, date format)
  seeded first — they gate everything else.
- users (`type`, `company_id`, `branch_id`, status, locale); staff invite
  flow; Fortify TOTP 2FA + recovery codes; session list/revoke; lockout.
- `BelongsToCompany`/`BelongsToBranch` traits + context middleware +
  company/branch switcher.
- spatie roles/permissions seeded per pack B8 (17 roles);
  `ApprovalRequest` maker-checker framework (requester ≠ approver).
- Append-only `audit_logs` + observer trait; DB role REVOKE update/delete.
- Admin SPA: login+2FA, shell per screenshot 4 (collapsible grouped sidebar
  with permission-based hiding, top bar: global search, notifications,
  company/branch switcher, profile), users/roles pages, audit viewer.
- **Gate**: auth/lockout/2FA/permission tests; route-coverage test (every
  route authorized or explicitly public); audit + cross-company isolation.

## Phase 2 — Master data & destinations  *(`phase-02-masterdata`)* ✅ DONE 2026-12-05

Shipped: 8 global reference tables (`TracksCompany` provenance, no read
scope) — countries/currencies/exchange_rates(effective-dated)/cities/
airports(IATA/ICAO/IANA-tz, FULLTEXT+prefix autocomplete)/airlines/
destinations(slug/hero/SEO/published)/media_files(GD sm-md-lg variants,
`public` disk, presigned-ready `MediaService`). `airports:import` CSV
command (72 Africa+hubs airports) + seeders (52 countries, 20 currencies
incl. SSP, USD-quoted rates, 15 airlines, 12 published destinations).
`GET /settings/display` feeds `LocaleProvider` → all `MoneyText`/
`DateTimeText` honour company currency/precision/timezone/date_format.
Public: `/airports/autocomplete` + `/destinations` (published-only).
Admin: config-driven `CrudPage` (RHF+Zod, shared `DataTable`, drawer
forms, `SearchSelect` FK pickers, `MediaField` upload+preview) — 7
screens under Master Data nav. Gates: 60/61 Pest (1 Windows-skipped
perf), phpstan 0, scramble → regenerated `schema.ts` (4876 lines, real
typed client now replaces the Phase-0 stub).

- countries, currencies, exchange_rates (effective-dated), cities, airports
  (IATA/ICAO/IANA-tz validated, terminals/gates), destinations (slug, hero,
  SEO, published), airlines. Reference tables global (nullable company_id).
- Import seeders + CSV import command; Africa + hubs airport list.
- Image upload: presigned/local driver, validation, responsive variants.
- Autocomplete endpoint (§6), target <100 ms.
- Admin screens — all on shared `DataTable`; forms via RHF+Zod;
  `MoneyText`/`DateTimeText` everywhere.
- **Gate**: validation/uniqueness/auth tests; published-only public API;
  OpenAPI + regenerated client used by screens.

## Phase 3 — Fleet & seat maps  *(`phase-03-fleet`)* ✅ DONE

- aircraft_types, aircraft (unique registration, status), cabin configs,
  seat_map_templates + seat_map_seats (flags per pack).
- Seat map designer: grid editor, cabins, flags, clone, preview, validation
  (dup seats, exit rows, cabin totals).
- Aircraft detail per `docs/reference/06-aircraft-fleet-B13.6.png`: reg-
  prominent header + type code + operator + base-airport chip; tiles Flight
  hours / Flight cycles / Seat Config (cabin-colour-coded counts); tabs
  Logbook / **Aircraft Layout** (fuselage outline, colour-coded cabins +
  legend + Reconfigure) / Service & Maintenance (status+notes only) /
  Capability & Statistics. Skip "Hire" and reconfiguration-countdown — game
  mechanics. Template versioning; Reconfigure = new template version,
  affects only unsold future flights; booked flights → Phase 12 disruption
  + maker-checker.
- Seed narrow-body + regional-jet templates (marked illustrative).
- **Gate**: designer validation tests; template-in-use protected; shared
  `SeatMap` component renders identically designer ↔ customer view.

## Phase 4 — Routes, schedules, flights  *(`phase-04-network`)* ✅ DONE

- routes, schedules (days-of-week, validity, arr_day_offset); generation
  command/admin action: local→UTC via airport tz; idempotent horizon job
  (330d); never duplicates or clobbers manual edits.
- Conflicts: aircraft overlap+turnaround (per §6 lock), location continuity,
  gate/terminal warnings, flight-number overlaps — surfaced pre-publish.
- Schedule change preview → audited apply; booked flights route to Phase 12
  disruption rules.
- Flight admin: list/detail/status history, assign/swap aircraft
  (maker-checker if bookings), publish → copies seat map → `flight_seats`
  + `flight_inventory` rows.
- Public timetable endpoint+data; admin schedule calendar.
- **Gate**: multi-tz UTC tests, overnight arrivals, idempotent generation,
  each conflict type, publish prerequisites.

## Phase 5 — Inventory, holds, concurrency ⚠️ HARD GATE  *(`phase-05-inventory`)* ✅ DONE

- booking_classes per cabin; per-flight allocations (bulk from template);
  seat blocking; audited `authorized` adjustments (overbooking off default).
- `InventoryService` Actions: ReserveInventory, ReserveSeat, ReleaseHold,
  ConfirmHold, ExpireHolds — atomic conditional UPDATEs only.
- Holds: TTL config; claim-then-process ExpireHolds (§6), idempotent,
  multi-worker safe; Redis-countdown mirror deferred (DB TTL column now).
- Late-payment hook: re-acquire atomically, else
  `payment_received_unfulfilled` → admin queue.
- Availability read model for search (cached seconds; never decides).
- Reverb seat-availability broadcasts (private channel per flight).
- Shared `SeatMap` per `docs/reference/07-seat-map-B13.7.png`: row numbers
  top+bottom, letters on sides, cabin section labels, bulkheads, exit
  markers, lav/galley blocks, aisle gaps; icon+label seat types (never
  colour alone); legend w/ per-type prices; right panel = passenger card,
  seat change (old→new + type), price, Save selection + passenger switcher;
  pan/pinch-zoom + section tabs + 44px targets on mobile; list-view a11y
  alternative; ineligible-seat reasons; "just taken" retry w/ nearest
  alternative; "skip seat selection" escape where fare allows.
- **Gate**: ≥50 parallel attempts on last-N inventory and same-seat → exact
  winners, no negatives, no double-holder; parallel expiry workers;
  hold→confirm / hold→expire / double-confirm no-op; k6 script + results in
  `docs/perf/phase5.md`. **Run pack prompt D2 after this phase.**

## Phase 6 — Fares, taxes, pricing  *(`phase-06-pricing`)* ✅ DONE

- fare_families (validated rule JSON), fares per route/validity/currency/
  pax-type + `trip_type` (one-way & round-trip pairs), tax_rules,
  discounts, promo_codes, exchange_rates, ancillary price lists.
- `PricingService::quote()` → persisted immutable `PriceQuote` w/ expiry;
  deterministic; explicit rounding rule (line-level, tested).
- Admin: fare family editor w/ live customer-grid preview; fare calendar
  bulk editor; tax rules; promos — all maker-checker.
- Public price-calendar + price-matrix endpoints (feeds shot 2 Matrix view).
- **Gate**: ≥30 scenario table-driven tests; quote immutability.

## Phase 7 — Customer website public side  *(`phase-07-web`)* ✅ DONE

- Search API: one-way/return direct flights; offers grouped by fare family;
  pax rules enforced; <500 ms p95 seeded; short-TTL cache (never decisive).
  → `GET /api/v1/search` (`SearchService`, 15 s result cache, pax rules in
  `SearchRequest`); `SearchTest` 5/5.
- Next.js pages (SkyGo tokens — navy/gold): **Home per screenshot 1** (hero + floating search card —
  tabs = Flights/Manage/Check-in/Status; From/To w/ swap; dates default
  future; travellers+cabin; trust strip; destination cards; offers);
  **Results per screenshot 2** (edit-selections bar, filter panel w/ counts
  + Reset All, expandable legs, sort, Matrix/price-calendar, outbound→
  inbound selection w/ running total, mobile cards); destinations (ISR/SEO/
  sitemap/structured data); timetable; route map; offers; CMS-driven info
  pages; flight status.
- `packages/ui` design system: tokens (navy/gold, light+dark), search
  widget, FlightCard, FareGrid, PriceSummary, calendar, skeletons, errors.
  → shipped as `apps/web` shared components on the same token set;
  extraction into `@skygo/ui` deferred to Phase 8 checkout work.
- CI: Lighthouse budgets (state numbers), axe checks, `next/image`,
  no layout shift in widget. → deferred; Playwright gate covers the flow.
- **Gate**: Playwright search→fare-select on desktop+mobile; sold-out/
  unpublished/departed flights hidden.
  → `e2e/search.spec.ts` 8/8 (desktop Chrome + mobile-emulated Chrome via
  system `channel: chrome`).

## Phase 8 — Booking engine  *(`phase-08-booking`)* ✅ DONE

- Endpoints: quote→draft (idempotent), pax+contacts, hold create (§6),
  seat select (free/paid per fare rules → reprice), review, hold restart.
  → 13 routes (`BookingController` + `AdminBookingController`); draft create
  idempotent on `reference`; guest auth = pnr + `access_token`
  (`?token=`/`X-Booking-Token`); token-gated `seat-map` + `extras` reads
  added for the checkout UI.
- PNR: crypto-random, unambiguous alphabet, unique+retry.
  → `PnrAllocator` (30-char alphabet, 6 chars, per-company unique index;
  insert-race losers redraw via `isPnrCollision`).
- 3 state machines + history + events (BookingHeld/Expired/...).
  → `BookingStatus`/`HoldStatus`/`PaymentStatus` transitions recorded in
  `booking_status_events` w/ actor; `bookings:expire-due` every minute.
- Customer per screenshot 3: stepper Review→Travellers→Extras/Seats→Payment
  →Confirmation; persistent itinerary+price summary; guest checkout +
  optional sign-in modal; essentials-only pax form; visible countdown;
  reload recovery; **no pre-selected paid add-ons**.
  → `/book` orchestrator + seat-picker grid (seat-map API, taken dimmed,
  exit rows), countdown off `hold_seconds_left`, localStorage resume,
  expired-flash + restart; extras ship qty-0.
- Admin: create-on-behalf (branch-scoped), booking search (PNR/name/email/
  phone/flight), detail w/ 3-status timeline + per-state actions.
  → `AdminBookingController` index/show/store(branch via
  `CompanyContext`)/cancel under `permission:bookings.*`.
- Expiry auto-releases; notifications queued.
  → expiry releases holds + marks `expired`; notification outbox lands
  with Phase 9.
- **Gate**: every transition tested; idempotent create; pax-rule violations;
  parallel PNR uniqueness; E2E to review + countdown + reload.
  → `BookingTest` 22/22 incl. 8-process PNR/quote race; `checkout.spec.ts`
  4/4 (full flow + reload-resume, desktop+mobile system Chrome).
  Also fixed: `bookings.price_quote_id` → `nullOnDelete` (expired-quote
  purge 500'd on referenced rows); `PricingService::quote` quote_key
  losers-read fallback (real 1062 under parallel create).

## Phase 9 — Payments, ticketing, documents, notifications  *(`phase-09-payments`)*

- `PaymentProvider` iface + registry; OfflinePayment (staff receipt entry,
  maker-checker over threshold, branch-attributed), Fake provider; MoMo +
  hosted-card scaffolds marked "verify vs provider docs".
- Initiation (idempotent), webhook: signature verify → raw store →
  unique (provider,event_id) → 200 fast → queued process → provider
  status-query confirm → paid. Duplicate/out-of-order harmless; late payment
  per §6 hook.
- On paid: hold consumed, confirmed, tickets issued per pax via
  `TicketNumberAllocator` (internal refs; IATA numbers deferred to
  arrangement), coupons per segment, async PDFs (itinerary+e-ticket),
  email/SMS queued.
- Notifications: Mailpit/mailto:disk + `SmsGateway` iface (fake + stub);
  admin templates; notification log; outbox pattern.
- Finance: ledger (double-entry) on every movement; daily reconciliation
  job + mismatch page; fraud-review queue.
- Customer: method select by currency/country, return-URL polling not
  trusting, confirmation + receipts.
- **Gate**: signature/dup/out-of-order/late-payment tests; crash-mid-
  issuance convergence; exactly-one-ticket-per-pax retry; PAN-scan test on
  logs/responses. **Run pack prompt D3 after.**
  ✅ DONE — `PaymentProvider` + `PaymentRegistry` (offline, fake+sim,
  momo/hosted-card scaffolds); webhook: verify→raw store→unique
  `(provider,event_id)`→200-fast→queued process→provider status-query
  confirm; `markPaid` conditional-flip gate → §6 `onPaymentReceived`
  (holds consumed/confirmed) → `TicketNumberAllocator` + coupons per
  segment → async PDFs (dompdf) → notification outbox (`NotificationLog`,
  Mailpit/`SmsGateway` iface+fake, admin templates page) → ledger
  double-entry (`postPaymentReceived`/`postRefund`) → daily
  `reconciliation:run` + mismatch page + fraud queue; offline captures
  maker-checker over `payments.offline_threshold_minor` (branch-stamped).
  `PaymentsTest` 12/12 (sig/dup/out-of-order/late/crash-convergence/
  one-ticket-per-pax/PAN-scan/recon/fraud); e2e `payments.spec.ts` 4/4.
  Admin: Payments / Reconciliation / Fraud queue / Notification templates
  pages. D3 audit landed (`docs/perf/d3-payments-audit.md`): fixed
  `initiate` check-then-insert race (losers-read), sim-poll throttle
  self-429 (800ms→2.5s), `/book?pnr&token` return view + async-doc poll.

## Phase 10 — Manage booking, changes, refunds  *(`phase-10-servicing`)*

- PNR+surname access (rate-limited, uniform errors, optional email OTP) +
  account "My trips".
- Actions per fare snapshot: itinerary/documents, contacts, seats,
  ancillaries, **flight change** (reprice diff+fee+tax; hold new inventory
  before releasing old — one transaction), cancel, refund request, name
  correction (staff), special assistance.
- Refund engine: rules + 24h window; maker-checker over threshold; provider
  or manual refund; voucher option; `partially_refunded`/`refunded`; ledger.
- Admin tools: modify/cancel/reissue/void/resend/notes/timeline.
- **Gate**: per-family rules, fee rounding, concurrent-change races,
  enumeration resistance, cross-customer authz; E2E book→change→refund w/
  inventory+ledger verified.

DONE 2026-12-06. `ManageAccessService` (PNR+surname, uniform 404s,
OTP→60min manage_token for money actions) + `ServicingService`
(contacts/assistance/seats/ancillaries + atomic flight change: conditional
claim on `booking_segments` → hold+confirm new inventory → release old →
retotal → collect diff or `RefundService`) + `RefundService` (fare-rules +
24h void, maker-checker over `payments.refunds.approval_threshold_minor`,
provider/manual/voucher rails, ledger reversal, `partially_refunded`).
`/me/bookings`, admin list+detail (timeline/notes/rename/void/refund/
resend/cancel), customer `/manage` full flow, tickets voided on cancel.
`ServicingTest` 20/20, e2e `manage.spec.ts` 2/2. Hardened en route:
guest-throttle keys are `domain|ip` (shared across unprefixed routes) →
dedicated `manage-lookup`/`manage-otp`/`manage-verify` buckets; manage
mutations `loadMissing` itinerary relations (client crash); search cache
kept object-free (`flight_date` `toDateString`).

## Phase 11 — Ancillaries  *(`phase-11-ancillaries`)*

- Products: extra baggage, paid seats, meals, priority boarding, lounge,
  sports equipment, special assistance (non-priced); per route/family/
  segment pricing, windows, limits.
- Sold in booking flow, Manage Booking, check-in → EMD-style documents w/
  own status/refund rules.
- Admin catalogue + revenue reporting; customer UI w/ per-pax/segment
  pricing + running total.
- **Gate**: limits, per-segment pricing, refund/void, fare-rule interplay,
  doc generation.

DONE 2026-12-11. `AncillaryService`: scoped catalogue (`pax_segment`/
`segment`/`passenger`/`booking`), per-route+family price resolution
(route+family > family > route > network; family row at $0 = included),
sell windows vs `dep_at_utc`, per-scope limits counting pending+existing
rows. `BookingAncillary` lines `pending`→`issued`→`voided`/`refunded`;
settle allocates `EMD-{co}-{seq}` via `TicketNumberAllocator::nextEmd` and
emits the `emd` PDF document kind. Manage/customer: extras catalogue w/
per-pax/segment pickers + running total, per-line void/refund (OTP-gated).
Admin: catalogue form (scope/limits/windows/priced/refundable/void_hours,
route+family price rows) + `/pricing/ancillary-revenue` report
(gross/refunded/voided/net per product). Cancel settles lines per product
refundability; `ApplyPricingApproval` now syncs `ancillary_prices` children
(previously dropped on approval upsert). `AncillariesTest` 23/23, e2e
`ancillaries.spec.ts` 2/2 (manage→OTP→buy→sim pay→EMD→void).

## Phase 12 — Operations & disruptions  *(`phase-12-operations`)*

- Flight status mgmt + history/reasons; terminal/gate; alerts.
- Disruption workflow: threshold delay/cancel → affected bookings → notify
  → self-service rebook (atomic inventory hold) or refund/voucher → staff
  queue for non-responders (KQ-style self-rebooking page).
- Reverb: admin live board, public status, seat maps; channel authz.
- Alerts: payment-failure spike, queue backlog, mass hold expiry, flights
  w/o aircraft within N days.
- **Operations board per screenshot 5**: dense table, 24h/48h/7d toggle,
  filters, column chooser, row actions, readiness icons (aircraft, check-in
  open, boarding, docs). No flight-plan/fuel/ETOPS/crew.
- **Gate**: cancellation→every pax ends rebooked/refunded/pending, no
  inventory leak, idempotent notifications; channel authz tests.

DONE 2026-12-13. `OperationsService::setStatus` — atomic conditional flips
(`where status=from`) + `flight_status_events` history, est_dep/arr stamps,
terminal/gate fields; every path (admin `/status`, ops board row action)
funnels through it. `DisruptionService` — delay ≥ threshold (default 120m)
or cancel opens a case, sweeps confirmed bookings to `disruption_bookings`
(`pending`→`notified`→`rebooked`/`refunded`/`expired`), deduped outbox
notices (`disruption_delay|cancel|rebooked|refunded` templates), same-route
±3d published options fitting pax on the booking class, involuntary rebook
(atomic row claim + inventory swap, fare kept), refund paying full paid
balance via provider/voucher rails, `nonResponders` staff queue; case
auto-resolves when every row resolves. `AlertService` + `ops:check-alerts`
(scheduled 15m) — payment-failure spike, queue backlog, mass hold expiry,
no-aircraft-within-7d; deduped `alerts` rows by fingerprint, ack via
conditional flip. Broadcasts `FlightStatusChanged`/`DisruptionUpdated`/
`AlertRaised` on `private-ops.{companyId}` + public `status`; Reverb/Echo
on admin board (bearer `broadcasting/auth` route, `X-Company-Id`-aware
`OpsChannel`), pusher-js live refresh on public `/status`. Admin: ops
board (window toggle, route/flight/status filters, load/pax/tix columns,
readiness icons, inline status editor + expanded detail row), disruptions
console (per-row options preview, staff rebook/refund, re-notify), alerts
feed w/ ack — all under `opsboard.view`/`disruptions.manage`. Manage:
disruption banner w/ option cards, OTP-gated free rebook + provider/
voucher refund; timetable emits est fields + shows cancelled rows.
`OperationsTest` 21/21 (trigger/escalation/idempotent notify, atomic swap
+ no leak, race worker, both refund rails, staff queue, alert dedupe,
channel authz incl. context isolation, OTP-gated manage flow); e2e
`disruption.spec.ts` 4/4 (book→cancel→banner→OTP→rebook / voucher).

## Phase 13 — Check-in & boarding  *(`phase-13-checkin`)*

- Per `docs/reference/08-checkin-dcs-B13.8.png` + B13.8: unified check-in
  core serving staff admin (flight header + "Check-in in progress" state
  chip; pax table name/surname/ADR-CHD type/status/bags/Assign; Complete
  action closes check-in), mobile (flight card, boarding pass + QR, Add to
  Wallet — deferred until dev accounts), kiosk (later), counter checklist
  (ID verified / bag added / pass issued); seat panel = auto-assign
  indicator + mini grid + manual override w/ reason (audited) + Apply;
  summary footer checked-in / to-process / passes-issued / ready-to-board.
  Add infant-linked-to-adult, docs-incomplete, offload/no-show states.
  Boarding pass = PDF+image, BCBP payload builder separate from rendering
  (unit-tested vs published examples, symbology choice documented); gate
  scanner validates against DB, never trusts the barcode. Gate PWA: camera
  scan, offline-tolerant queue, dup-scan states. Manifests PDF/CSV; closure
  reconciliation boarded vs checked-in; API/PNR export hook (iface only).
- **Gate**: window, dup check-in, invalid ticket, seat conflicts, dup scan,
  closure reconciliation; E2E mobile check-in → gate scan → manifest.

DONE 2026-12-13. `flight_checkins` (per-flight desk session, race-safe
open) + `pax_checkins` (status checked_in/docs_incomplete/boarded/
offloaded/no_show, seat, INF `linked_adult_id`, checklist flags, override
audit) + `boarding_passes` (pass_no `BP`+id, `bcbp` payload, void) +
`boarding_scans` (result + `client_event_id` dedup, raw-code journal).
`CheckinService` — window guard (`config/checkin.php` open 24h/close 60m),
ticket+coupon guard, per-pax seat claim (available→occupied atomic, or
booking-held seat via `hold_seats` pivot DELETE as claim token — seats are
`occupied` post-confirm, not `held`), auto-assign prefers own holds, INF
seat-less on adult, offload frees seat + voids pass (no-show keeps), seat
override audited + BCBP regen, `complete()` conditional close + recon.
`BcbpBuilder` — Reso 792 M-type payload, spec-exact unit test (carrier
from `route.airline`, Julian dep date, cabin/seat/seq); PDF417 is the
printed symbology — dev renders QR of the same payload (doc'd). `GateScanService`
— pass found by pass_no/BCBP then ALL authority from DB: invalid/voided,
wrong-flight, dup-board, conditional checked_in→boarded flip + coupon
flown; replays idempotent via unique (pass, client_event_id). `ManifestService`
rows+csv+pdf + recon. `CheckinUpdated` on `private-ops.{companyId}`.
Admin `ops/checkin` (flight picker, pax desk, seat mini-grid w/ override,
checklist, recon footer, manifest PDF/CSV) + `ops/gate` (scanner input,
result feed, offline queue w/ batch flush) under `checkin.desk|gate` +
`manifests.view`. Manage `/checkin` segment cards: eligibility window,
seat mini-grid, doc capture, pass cards w/ QR svg + PDF link —
token-gated like the rest of `/manage`. `PnrExporter` iface bound to
`NullPnrExporter`. `CheckinTest` 26/26 (window/dup/invalid-ticket, seat
conflict + real-process race via `cksetup`/`ckcheckin` workers, held-seat
consumption, INF link, docs gate, offload/no-show, override audit,
spec-exact BCBP, scan matrix + offline replay, close + recon, manifest,
perm + token gates); e2e `checkin.spec.ts` 4/4 (book→manage→seat pick→
BCBP QR pass→gate boards / auto-assign). `Card` gained `className`.

## Phase 14 — Reports, dashboard, CMS, settings  *(`phase-14-admin-complete`)*

- Dashboard KPIs (bookings, revenue, load factor, departures, delays,
  pending/failed payments, top routes) from aggregate tables refreshed by
  jobs.
- Reports w/ CSV/XLSX: sales, bookings, flight & route performance, load
  factor, ancillary revenue, refunds, payment success, reconciliation,
  audit — all branch/company-scoped.
- CMS: banners, offers, FAQs, policy pages, destination scheduling, media
  library, revision history + publish.
- System settings incl. locale defaults; customer account completion
  (profile, saved travellers, trips, notifications, privacy requests).
- **Gate**: reports reconcile to ledger; dashboards <500 ms; CMS publishes
  w/o redeploy + cache invalidation.

DONE 2026-12-14. `dashboard_snapshots` fact table + `MetricsService::snapshot`
(bookings, revenue, pax, departures, delayed_deps, avg_delay, load factor
from `flight_inventory`, payment pending/failed, top routes) refreshed by
`metrics:refresh` (hourly schedule); `DashboardService::kpis` reads
snapshots only (today's row cache-remembered 5 min as array — model
serialization was unreliable under `file` cache). `ReportService` — all 10
reports (sales, bookings, flight & route performance, load factor,
ancillary, refunds, payment success, reconciliation, audit) +
`XlsxWriter` (minimal OOXML, shared strings — Excel/Sheets-valid); CSV +
XLSX exports behind `reports.export` (view behind `reports.view`).
Reconciliation reconciles `payments` (succeeded + partially_refunded net
of refunded_minor) to `ledger_entries` cash accounts (SIGNED casts —
unsigned BIGINT subtraction underflows MariaDB). CMS —
`cms_contents`/`cms_content_revisions` + `CmsService` (draft/published/
archived, publish_at/unpublish_at windows, `live()` scope, version-bumped
cache keys so any publish/unpublish/revert busts under any store);
admin CRUD + publish/unpublish/revert routes; public `/cms/{type}` +
`/cms/pages/{slug}`. `Destination.visible_from/until` scheduling + `live()`
on the public endpoint. `settings` table + admin get/put (locale defaults
seeded from `config/skygo.php`). Customer account — `/me/*` (profile,
notification prefs, saved-travellers CRUD, trips, privacy requests;
export returns the payload inline, erasure queues). Admin: dashboard KPI
band, `finance/reports` (dynamic columns + CSV/XLSX), `cms` (type tabs,
edit drawer, publish lifecycle, revision revert), `settings`,
destination scheduling fields in the shared CrudPage. Web: `cms-banner`
+ `faq-section` homepage wiring, `/offers` live offers over statics,
`/info/[slug]` CMS-first fallback, `/account` (Fortify token flow in
`localStorage`, tabs: trips/travellers/profile/prefs/privacy) — `send()`
unwraps the `data` envelope (sendRaw trap). E2E fixture pollution fixes:
`e2e_inventory_setup.php` + playwright `globalSetup` tops up `authorized`
on future flights; `skygo.throttle.public` env knob (guest buckets are
domain|ip shared — the suite's settle-polling exceeded 60/min).
`ReportingTest` 15, `CmsTest` 11, `CustomerAccountTest` 7 — all green;
`cms-account.spec.ts` 5/5 incl. full-suite 38/38 (queue worker +
reverb required for settle/broadcast).

## Phase 15 — Hardening & go-live  *(`phase-15-hardening`)*

- OWASP-style review, dep audit, CSP/headers, CORS/rate-limit/upload/
  encryption reviews, PII redaction, PCI scope statement + SAQ type.
- k6 load tests (search, booking create); EXPLAIN review; queue throughput;
  MariaDB index tuning.
- Backups + rehearsed restore; zero-downtime deploy; expand/contract
  migrations; feature flags.
- Sentry releases, alerts (payment failures, webhook/hold/queue lag, error
  rate, p95, disk); runbooks in `docs/runbooks`; full regression + UAT script.
- **Gate**: zero crit/high open; restore drill timed; alerts tested; sign-off.

DONE 2026-12-15. `SecurityHeaders` (CSP, X-Content-Type-Options, frame-ancestors
deny, Referrer-Policy, Permissions-Policy, `no-store` on credentialed
responses) appended to the api group; CORS allow-list via `SKYGO_CORS_ORIGINS`;
`skygo.throttle.public` env knob (guest buckets are `domain|ip` shared).
Dep audit — composer clean; zod 3.25.76 → 4.x (GHSA-mrhx-c7xc-m3w5).
PII — `document_no` `encrypted` cast on `CustomerTraveller` +
`BookingPassenger` (columns widened to `text`, existing rows re-encrypted
inside the same migration) + `AuditWriter` redact list. Feature flags —
`config/features.php` + `Feature::enabled` + `feature:` middleware on
public CMS, self-service check-in and disruption surfaces;
`EnsureWritable` read-only kill-switch on writes (auth/2FA/passkey/
webhook routes exempt). Indexes — `(company_id, created_at)` on
`bookings`/`payments` and `(company_id, dep_at_utc)` on `flights` after
EXPLAIN review (all other hot tables already covered). Alerts —
`AlertService::sweep` gained `queue_lag`, `webhook_lag`, `job_failures`,
`disk_space` checks behind `config/operations.php` thresholds; live sweep
raises real alerts. Sentry — `sentry/sentry-laravel` 4.31 + env vars
(disabled until a real DSN is set). Ops — `ops/k6/{search,booking}.js`,
`ops/scripts/{backup,restore,deploy}.sh`; restore drill loaded
`flight_restore_check` — 89 tables / 299 bookings verified in ~6s. Docs —
`docs/security/{owasp-review,pci-scope}.md` (SAQ-A, hosted card capture),
`docs/runbooks/{alerts,deploy,rate-limits,backup-restore,payments}.md`,
`docs/ops/perf-review.md`, `docs/uat.md` sign-off script. `HardeningTest`
8/8; Pest 327 — 2 known real-process timing flakes green in isolation,
1 Windows-skip; Playwright 38/38 under the hardened middleware stack.

## Between phases

Run pack Part D prompts: D1 after every phase; **D2 after Phase 5**;
**D3 after Phase 9**; D4 before Phase 15; D5 after Phases 7 & 9; D7 after
Phases 7, 9, 14.

## Post-MVP (do not build earlier)

Multi-city/connections, loyalty, agent/corporate portals, group bookings,
dynamic pricing, NDC/GDS, dedicated search engine, native apps, crew/
maintenance/cargo systems, regulatory reporting integrations.
