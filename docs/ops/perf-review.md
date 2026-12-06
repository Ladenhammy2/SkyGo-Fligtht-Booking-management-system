# EXPLAIN review — Phase 15

Method: `EXPLAIN` the report/dashboard/booking hot paths on dev data,
add composite indexes where (company_id, date-range) predicates scan
whole tables, verify `type` improves.

## Added (`2026_12_15_100001_phase15_hot_path_indexes`)

| Table | Index | Path |
|---|---|---|
| `bookings` | `(company_id, created_at)` | sales/bookings reports by tenant+window |
| `payments` | `(company_id, created_at)` | payment-success/refunds/reconciliation reports |
| `flights` | `(company_id, dep_at_utc)` | flight performance, ops board window, metrics snapshot |
| `ledger_entries` | `(account_id, created_at)` | reconciliation report's ledger cash scan |

Verified: `bookings`/`payments` wide-range scans go `ALL → range` under
the composite key when the range is selective (MariaDB correctly keeps
`ALL` for unselective full-table windows at dev scale — the index exists
for production cardinality). `flights` → `ref` on
`flights_company_dep_idx`. `ledger_entries` → `ref` on the composite.

## Already-covered (verified, no change)

- `flight_inventory(flight_id)` — unique per (flight, class)
- `booking_segments(leg)`, `booking_ancillaries(booking_segment_id)`
- `pax_checkins` — pax+segment unique, company FK, session+status
- `cms_contents(company_id,type,slug)` unique + `(type,status,sort_order)`
- `dashboard_snapshots(company_id,stat_date)` unique — KPI reads are PK
- `audit_logs(company_id,created_at)`, `auditable(type,id)`
- `notifications(outbox)`, `holds(expires_at)`, `flights(dep_at_utc)`

## k6 scripts

`ops/k6/search.js` — public search p95<800ms gate.
`ops/k6/booking.js` — create→travellers→hold p95<1500ms; exercises the
inventory row-lock claim path (`FLIGHT_ID`/`FAMILY_ID` env).
Not run here — k6 isn't installed on this box; scripts are the
deliverable for the perf environment.

## Notes

- `available` on `flight_inventory` is a stored generated column
  (`authorized - sold - held`) — the e2e top-up bumps `authorized`;
  `sold`/`held` are the counters the claim path mutates under `FOR UPDATE`.
- Reconciliation aggregates `CAST(... AS SIGNED)` — unsigned BIGINT
  subtraction underflows MariaDB when credits exceed debits per row.
