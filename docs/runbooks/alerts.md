# Alert catalog — `ops:check-alerts` sweep

Runs every 15 min (scheduled in `routes/console.php`). Each check raises a
deduped `alerts` row (kind + fingerprint unique while open) → admin
`ops/alerts` feed → `AlertRaised` broadcast on `private-ops.{companyId}`.

| Kind | Severity | Trigger | First response |
|---|---|---|---|
| `payment_failure_spike` | **critical** | ≥`payfail_min_failed` fails AND fail-rate ≥ `payfail_rate` in `payfail_window_min` | Check provider status page + `payments.failure_reason` mix. If provider-side: comms template + expected-recovery note. If our side: `storage/logs/laravel.log` + recent deploys. |
| `queue_backlog` | warn | `jobs` depth ≥ `queue_backlog` (100) | Is `queue:work` running? `jobs` by queue name; a poisoned job loops — look at `attempts`. |
| `queue_lag` | warn | oldest unreserved job age ≥ `queue_lag_seconds` (300 s) | Worker stalled or OOM-restarting — check process + `failed_jobs` newest rows. |
| `hold_expiry_backlog` | warn | expired-active holds ≥ `hold_expiry_backlog` (20) | `holds:sweep` schedule drift — run it manually, check for lock contention on `flight_inventory`. |
| `no_aircraft` | warn | published flight within `no_aircraft_days` with `aircraft_id NULL` | Assign tail in ops board; escalate to crew scheduling if none free. |
| `webhook_lag` | warn | `payment_events` unprocessed > `webhook_lag_minutes` (5) | Same as queue_lag but provider-facing: payments may show pending while provider settled. Inspect `process_error`. |
| `job_failures` | warn | `failed_jobs` in last hour ≥ `job_failures_per_hour` (5) | Read newest `failed_jobs.exception`; mass failures usually = bad deploy or dead dependency. **Proxy for error-rate until Sentry APM ships p95.** |
| `disk_space` | **critical** | free bytes < `disk_free_bytes` (2 GB) | Rotate `storage/logs`, `backups/`; then volume resize. A full disk corrupts sessions/queue/cache first. |

## Ack flow

`alerts` rows ack via `POST /admin/ops/alerts/{id}/ack` (conditional flip —
two staff can't both ack). Detail JSON carries the measured values
(`depth`, `lag_seconds`, `free_bytes`…) so the responder sees numbers
without re-querying.

## Tuning

All thresholds are env knobs in `config/operations.php` (`OPS_*`). Raising
`queue_backlog`/`hold_expiry_backlog` silences noise at the cost of slower
detection — prefer fixing the worker/expiry cause.
