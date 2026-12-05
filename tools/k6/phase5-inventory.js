import http from "k6/http";
import { check } from "k6";
import { Counter } from "k6/metrics";

// Phase 5 hard gate — last-N inventory under HTTP concurrency.
//
//   k6 run tools/k6/phase5-inventory.js \
//     -e BASE=http://localhost:8000 \
//     -e TOKEN=<sanctum-pat> \
//     -e COMPANY=1 \
//     -e FLIGHT=<published-flight-id> \
//     -e INVENTORY=<flight_inventory-id> \
//     -e VUS=50
//
// Expect: exactly `authorized` successful holds (201), the rest 422
// SOLD_OUT / INVENTORY_MISMATCH — never oversold. Verify afterwards:
//   SELECT authorized, sold, held FROM flight_inventory WHERE id=<INVENTORY>;
//   sold+held must equal authorized, never exceed it.

const winners = new Counter("holds_won");
const losers = new Counter("holds_lost");

export const options = {
  scenarios: {
    last_unit_race: {
      executor: "per-vu-iterations",
      vus: Number(__ENV.VUS ?? 50),
      iterations: 1,
      maxDuration: "30s",
    },
  },
  thresholds: {
    // every attempt resolves — the gate is the DB row math, not errors
    http_req_failed: ["rate<0.05"],
  },
};

export default function () {
  const res = http.post(
    `${__ENV.BASE}/api/v1/admin/flights/${__ENV.FLIGHT}/holds`,
    JSON.stringify({
      lines: [{ flight_inventory_id: Number(__ENV.INVENTORY), qty: 1 }],
      reference: `K6-${__VU}`,
    }),
    {
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        Authorization: `Bearer ${__ENV.TOKEN}`,
        "X-Company-Id": __ENV.COMPANY,
      },
    },
  );

  if (res.status === 201) {
    winners.add(1);
  } else {
    losers.add(1);
    check(res, {
      "rejection is a clean sold-out": (r) => r.status === 422 || r.status === 409,
    });
  }
}
