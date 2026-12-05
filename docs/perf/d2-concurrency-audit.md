# D2 — Concurrency audit (run after Phase 5, landed in Phase 6)

Pack prompt D2: audit every mutation path for atomicity, idempotency and
isolation. Method: reviewed all conditional-UPDATE / transaction /
lock paths across Phases 0–6, then proved each fix with real
multi-process races (`tests/Support/inv_worker.php` — InnoDB decides,
never app code).

## Verified clean (no change needed)

- `ReserveInventory` / `ReserveSeat` / `ReleaseHoldInventory` /
  `ConfirmHoldInventory` — single conditional UPDATEs.
- `ExpireHolds` — claim-then-process (`releasing` + `claimed_by`), stale
  claims reclaimable; final status write is claim-scoped.
- `InventoryService::createHold` / `releaseHold` / `confirmHold` —
  transactional, conditional status flips, 1062-caught idempotency ref.
- `ScheduleService::generate` — per-flight 1062 catch (unique
  `flights_company_flightno_date_unique`); concurrent runs idempotent.
- `StaffInvite` accept — `lockForUpdate` on the invite row.
- `price_quotes` — unique `(company_id, quote_key)`; live 20-way race →
  one persisted row (phase6.md).

## Findings & fixes

| # | Path | Race found | Fix |
|---|---|---|---|
| 1 | `ApprovalService::approve/reject/cancel` | read-check-write on `status` → two resolvers both win → `ApprovalApproved` fired twice → staged payload applied twice | `claimResolution()` — conditional `UPDATE … WHERE status='pending'`; 0 rows → "already resolved". Event only fires after the claim |
| 2 | `FlightController::updateStatus` | read-check-write → lost update + phantom `flight_status_events` | conditional `UPDATE … WHERE status=:from`; 0 rows → 422 "changed concurrently" |
| 3 | `FlightPublisher::publish` | conflict check ran *before* the tx; only the flight row locked → (a) second publish → unique-violation 500; (b) two publishes on one aircraft → overlap persists | checks moved inside tx: lock flight → re-check `published_at` → lock aircraft row (§6) → run ConflictDetector under the locks |
| 4 | `InventoryService::onPaymentReceived` | (a) `return false` inside `DB::transaction` **committed** partial reserves; (b) status flip was last + unchecked → concurrent payment-received → `sold` inflated 2×; (c) seats never re-occupied → freed seat re-sold; (d) `releasing` → false → "queued" response but nothing queued | rewritten: claim `expired/released→confirmed` FIRST inside one tx (losers throw `ConcurrentFulfilmentWon`); lines reserve+confirm and seats `available→occupied` inside the same tx — any shortfall throws → full rollback incl. claim → `resolveOrQueue` writes the `payment_received_unfulfilled` row for every non-confirmed outcome |
| 5 | `InventoryService::adjustAuthorized` | cabin-cap `SUM(authorized)` read-check-write → parallel +deltas both pass → Σ authorized > physical seats | flight row `lockForUpdate` inside tx before the sum check; inventory row refreshed under the lock |

## Proof (executed, not simulated)

| Race | Result |
|---|---|
| 10 OS processes `approve` same request | **1 resolved / 9 clean 422**, exactly 1 `approval.approved` audit row |
| 2 processes `onPaymentReceived` same expired hold | both fulfilled=true, `sold` counted **once** |
| 2 processes `publish` same flight | **1 published / 1 clean 422**, seat copy not doubled |
| 2 processes `adjust` +2 on 4-seat cabin | **1 accepted / 1 rejected** — Σ authorized = 4, never 6 |

Gates: `InventoryTest` 11/11 · `FlightTest`+`PricingTest` unaffected ·
PHPStan 0 · Pint clean.

## Notes / deferred

- `FlightController::update` (aircraft assign) keeps *advisory* conflicts
  pre-publish by design (planner workflow) — publish is the enforcement
  point and is now fully serialized.
- `payment_received_unfulfilled` for a `releasing`-window hold now queues
  a real row (previously a silent "queued" response).
