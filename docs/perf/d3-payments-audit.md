# D3 — Payments integrity audit (run after Phase 9)

Pack prompt D3: audit the money paths for idempotency, authenticity,
exactly-once settlement and financial invariants. Method: reviewed
initiation, webhook pipeline, settlement, ticketing, ledger and refund
paths; verified invariants on live data; proved each finding with Pest
gate tests + live API runs.

## Verified clean (no change needed)

- `handleWebhook` — signature verify → raw store → unique
  `(provider, event_id)` → 200 fast → queued `ProcessPaymentEvent`;
  duplicate delivery caught at the unique constraint → still 200.
- `processEvent` — claim-then-process (`received→processing` conditional
  UPDATE); payload processing re-queries provider status — the webhook
  body is never trusted for the decision.
- `markPaid` — conditional UPDATE `initiated|pending→succeeded` is the
  single-winner gate; all side-effects after it are internally
  idempotent (`tickets_pax_unique`, journal-per-payment,
  `documents_kind_unique`, outbox rows).
- `markFailed` — same pattern; failure-reason stored; `repeat_failures`
  fraud rule counts only `failed` rows.
- Out-of-order events — a `failed` before `succeeded` (or vice versa)
  converges: terminal states are monotonic, losers short-circuit on
  `won === 0`.
- Refund — conditional `succeeded→refunded` UPDATE; reversal journal
  posts only after the flip lands.
- Offline capture — branch-attributed; over-threshold staged through
  `ApprovalService` maker-checker; `captureApprovedOffline` converges
  (returns the existing succeeded payment on double-approve).
- Ledger — separate `debit_minor`/`credit_minor` unsigned columns;
  chart of accounts created per company on first use.

## Findings & fixes

| # | Path | Issue found | Fix |
|---|---|---|---|
| 1 | `PaymentService::initiate` | check-then-insert against `payments_idem_unique` → concurrent retries with the same key → 1062 → 500 to customer (same class as Phase 8 `quote_key`) | losers-read: catch 1062 → re-fetch the winner's row by key → return its initiation result |
| 2 | `queue:work` (ops) | long-running worker held a stale `Booking` class → `GenerateDocumentsJob` died with `RelationNotFound [tickets]` — paid bookings had 0 documents | operational: `queue:restart` on code deploy; documented in runbook note below |
| 3 | `/pay/sim` polling (UX) | status poll at 800 ms ≈ 75 req/min vs `throttle:60,1` on `/payments/*` → real users would self-429 mid-payment | poll interval 800 ms → 2500 ms (~24 req/min) |
| 4 | `/book` return path | simulator "Back to your booking" linked bare `/book` → no `selKey` → "Nothing to book" dead end — paid customers couldn't see confirmation | `/book?pnr&token` return path — `ReturnView` re-fetches the booking authoritatively (return URL itself never trusted) + `ConfirmationStep` polls `getDocuments` until async PDFs land (bounded 15 × 2 s) |

## Live invariant checks (dev DB, post-smoke)

| Check | Result |
|---|---|
| Σ debit ≠ Σ credit per journal | **0 unbalanced journals** |
| entries with both sides set | 0 |
| `succeeded` payments lacking a journal | **0** |
| webhook payloads matching `[0-9]{13,19}` | **0** (PAN-free) |
| `storage/logs` PAN-pattern scan | **0** |

## Gate coverage already in the suite

PaymentsTest 12/12 — signed-webhook settle → confirmed + ticketed +
ledger-posted · duplicate-webhook idempotent · out-of-order · late
payment via §6 hook · bad-signature rejection · offline under/over
threshold (approval staged + converged) · crash-mid-issuance
convergence · exactly-one-ticket-per-pax retry · PAN-scan ·
reconciliation matched/mismatch · fraud queue.

E2E `payments.spec.ts` 4/4 (desktop+mobile) — full checkout → fake-rail
hosted page → signed webhook settle → untrusted return → "You're
booked" + issued PDFs; decline path leaves booking unpaid.

## Ops note (runbook)

Any deploy that changes model relations/jobs MUST `php artisan
queue:restart` — `queue:work` holds old class maps; stale workers fail
new jobs silently into `failed_jobs`.
