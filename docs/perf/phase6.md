# Phase 6 — Fares, taxes, pricing gate

Gate for the §6 pricing contract: quotes are **deterministic** — integer
minor units, line-level half-up rounding, total = sum of rounded lines —
and **idempotent** — identical canonical inputs resolve to one persisted
`PriceQuote` (`quote_key` = sha256 of canonical inputs; expired quotes are
replaced, never mutated).

## Gate results (all executed, not simulated)

| Test | Load | Result |
|---|---|---|
| Scenario suite | 63 tests / 112 assertions (`tests/Feature/PricingTest.php`) | **63/63** — 50 dataset scenarios (fare selection, tax composition, discounts/promos, rounding edges) + 13 focused |
| Determinism under concurrency | 20 parallel HTTP `POST /api/v1/pricing/quote`, identical payload | **same persisted row** (`id`, `total_minor`), 1×201 / 19×200, zero divergence |
| Quote replay | same inputs re-quoted | same row returned (200), never a second insert |
| Expired quote | `expires_at` past, re-quote | old row deleted + fresh insert — never mutated |
| Maker-checker | stage → approve (different user) → `ApplyPricingApproval` | staged payload applied; maker cannot resolve own |

PricingService internals verified by the suite: per-pax-type `farePlan`
aligned to legs (RT fare covers both legs; otherwise OW per leg; a family
is eligible only if it prices **every leg for the whole pax mix**);
`percent` tax = % of the already pax-scaled basis (no ×qty); `fixed` tax
= amount × qty (per_pax → pax, per_segment → legs×pax, per_booking → 1);
FX via `ExchangeRate::effectiveAt`.

## k6 script

`tools/k6/phase6-pricing.js` — `per-vu-iterations`, one identical quote per VU:

```sh
k6 run tools/k6/phase6-pricing.js \
  -e BASE=http://localhost:8000 -e FLIGHT=<published-flight-id> -e VUS=30
```

Expect all responses to share `data.id` + `data.total_minor`,
`quotes_mismatched == 0`. (k6 not installed on the dev box — the identical
race was executed with parallel curl workers above.)

## Bugs the gate caught & fixed

1. **Percent-tax double-scaling** — `percent` rules multiplied by pax/leg
   qty on top of a basis that already scales → VAT inflated by pax count.
   Basis now scales once; percent applies to it directly.
2. **Unpriced RT return leg** — fallback priced only the outbound; the
   return leg's OW fare was never charged, and `pickFamily` ignored
   return-leg coverage. Refactored around `farePlan` (per-pax-type plan
   aligned to legs; family eligible only if it prices every leg).
3. **`sortBy` on `TripType` enums** — would fatal whenever OW+RT fares
   coexist; replaced with a typed partition.
4. **Enum array keys** — PHP enums cannot key the internal pax map;
   string-keyed `['ADT'=>n,'CHD'=>n,'INF'=>n]`.
5. **`company_id` null → 500 on staged writes** — super-admin with no
   `X-Company-Id` staged `company_id: null` and the apply listener 500'd.
   `StagesPricingWrites::stage()` now guards → 422 `SELECT_COMPANY`,
   matching the Phase-3 contract.
