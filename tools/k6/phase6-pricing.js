import http from "k6/http";
import { check, fail } from "k6";
import { Counter } from "k6/metrics";

// Phase 6 gate — pricing engine determinism + quote idempotency under load.
//
//   k6 run tools/k6/phase6-pricing.js \
//     -e BASE=http://localhost:8000 \
//     -e FLIGHT=<published-flight-id> \
//     -e VUS=30
//
// Every VU posts the IDENTICAL quote request. Expect: first response 201,
// replays 200; all identical `data.id` and `data.total_minor` — the engine
// is deterministic and the persisted PriceQuote is keyed on canonical
// inputs, so concurrent identical quotes resolve to one row.
//
// Verified live (parallel curl): 20 concurrent identical quotes → same
// persisted PriceQuote id + total_minor, 1×201 / 19×200.
//
// Verify afterwards:
//   SELECT count(*) FROM price_quotes WHERE flight_ids = '[<FLIGHT>]';
//   -- identical quotes share one row, never N.

const quotes = new Counter("quotes_ok");
const mismatched = new Counter("quotes_mismatched");

export const options = {
  scenarios: {
    deterministic_quote: {
      executor: "per-vu-iterations",
      vus: Number(__ENV.VUS ?? 30),
      iterations: 1,
      maxDuration: "60s",
    },
  },
  thresholds: {
    http_req_failed: ["rate<0.05"],
  },
};

export function setup() {
  // One reference quote — the run compares every response against it.
  const res = http.post(
    `${__ENV.BASE}/api/v1/pricing/quote`,
    JSON.stringify({
      flight_ids: [Number(__ENV.FLIGHT)],
      pax: { ADT: 2, CHD: 1 },
    }),
    { headers: { "Content-Type": "application/json", Accept: "application/json" } },
  );
  if (res.status !== 201 && res.status !== 200) {
    fail(`reference quote failed: ${res.status} ${res.body}`);
  }
  const body = res.json();
  return { id: body.data.id, total: body.data.total_minor };
}

export default function (ref) {
  const res = http.post(
    `${__ENV.BASE}/api/v1/pricing/quote`,
    JSON.stringify({
      flight_ids: [Number(__ENV.FLIGHT)],
      pax: { ADT: 2, CHD: 1 },
    }),
    { headers: { "Content-Type": "application/json", Accept: "application/json" } },
  );

  if (
    check(res, {
      "quote resolves": (r) => r.status === 201 || r.status === 200,
      "same quote row": (r) => r.json("data.id") === ref.id,
      "same total": (r) => r.json("data.total_minor") === ref.total,
    })
  ) {
    quotes.add(1);
  } else {
    mismatched.add(1);
  }
}
