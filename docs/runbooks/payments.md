# Runbook — payments incident guide

## Symptoms → causes

| Symptom | Likely cause | Check |
|---|---|---|
| Bookings stuck `unpaid` | Provider down / webhook never arrived | `payment_events` unprocessed count; `webhook_lag` alert |
| `payment_failure_spike` alert | Provider outage or credential expiry | `payments.failure_reason` distribution last hour |
| `queue_lag`/`queue_backlog` | Worker dead or poisoned job | `failed_jobs` newest `exception` column |
| Double-charge reports | Retry without idempotency hit provider twice | `payments.idempotency_key` — should be unique per attempt |
| Refund not landing | Provider refund rail slow | `payments.refunded_minor` vs approved amount |

## Rules

- **Never** replay a `payment_events` row with `signature_ok=false`.
- `ProcessPaymentEvent` is idempotent by `(provider, event_id)` — safe to
  `queue:retry` a failed one; do not hand-edit `payments.status`.
- A booking's money truth is the **ledger** (`ledger_entries` per
  `journal_id`) — reconciliation report cross-checks
  `SUM(CAST(debit AS SIGNED) - CAST(credit AS SIGNED))` vs
  `payments.status IN (succeeded, partially_refunded)` net `refunded_minor`.
  If they disagree, the ledger wins and the report flags it.

## Fake rail (dev only)

`POST /payments/{ref}/simulate` drives the dev provider — never enabled in
prod (`PAYMENTS_ENABLED` excludes `fake`).
