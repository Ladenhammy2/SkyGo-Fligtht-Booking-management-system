# Phase 5 — Inventory & holds concurrency gate

Hard gate for the §6 MariaDB 10.4 concurrency contract: all mutations are
single conditional `UPDATE`s; InnoDB row locks — never application code —
decide winners.

## Gate results (all executed, not simulated)

| Test | Load | Result |
|---|---|---|
| Last-1 class inventory | 50 real OS processes racing `ReserveInventory` | **1 winner**, `held=1`, `available=0`, no negatives |
| Same seat | 50 processes racing `ReserveSeat` | **1 holder**, seat `held` |
| Expiry workers | 3 parallel `ExpireHolds` workers × 20 expired holds | each hold released **exactly once**, `held` → 0 |
| HTTP race | 50 parallel `POST /admin/flights/{id}/holds` on `authorized=1` | **1×201 / 49×422**, `held=1 sold=0` |
| Hold lifecycle | confirm → double-confirm | second confirm is a no-op (`sold` unchanged) |
| Idempotent create | same `reference` retried | same hold returned, `held` incremented once |
| Late payment | expired hold + payment-received | re-acquires atomically or → `payment_exceptions` queue (202) |

Harness: `tests/Feature/InventoryTest.php` spawns real PHP processes via
`tests/Support/inv_worker.php` (committed fixtures outside the test
transaction — InnoDB sees true contention). HTTP race reproduced against
`php artisan serve` with 50 concurrent `curl` workers.

## k6 script

`tools/k6/phase5-inventory.js` — `per-vu-iterations`, one hold attempt per VU:

```sh
k6 run tools/k6/phase5-inventory.js \
  -e BASE=http://localhost:8000 -e TOKEN=<pat> -e COMPANY=1 \
  -e FLIGHT=<id> -e INVENTORY=<flight_inventory-id> -e VUS=50
```

Expect `holds_won == authorized`, `holds_lost == VUS - authorized`, zero
5xx. (k6 not installed on the dev box — the identical race was executed
with parallel curl workers above; keep the script for CI.)

## Failure found & fixed during the gate

Under burst, every *loser* returned **500** (`__PHP_Incomplete_Class` on
`Illuminate\Database\Eloquent\Collection` at `Setting.php:46`) instead of
a clean 422. Root cause: `config/cache.php` hardening
(`serializable_classes => false`) forbids unserializing objects, while
`Setting::get` cached an Eloquent `Collection` — every cache *hit* was
poisoned; only the request that populated the cache survived.

Fix: `Setting::get` now caches a plain `company_id ⇒ value` scalar map —
the hardened serializer stays on. Re-ran the burst cold: 30/30 clean
responses, zero 5xx.
