import http from "k6/http";
import { check } from "k6";

// k6 load test — booking create → travellers → hold (the write path;
// exercises inventory row locks under contention). Leaves bookings held
// (they expire via holds:sweep). Run: k6 run ops/k6/booking.js
//   k6 run -e BASE=http://api.test -e VUS=10 -e ITER=50 ops/k6/booking.js
//
// Requires FLIGHT_ID + FAMILY_ID env (a published dev flight + fare family).

export const options = {
  vus: Number(__ENV.VUS ?? 10),
  iterations: Number(__ENV.ITER ?? 50),
  thresholds: {
    http_req_failed: ["rate<0.05"], // 422 on sold-out is data, not failure
    http_req_duration: ["p(95)<1500"],
  },
};

const BASE = __ENV.BASE ?? "http://127.0.0.1:8000/api/v1";
const FLIGHT_ID = __ENV.FLIGHT_ID ?? "131";
const FAMILY_ID = __ENV.FAMILY_ID ?? "2";

const JSON_HEADERS = {
  "Content-Type": "application/json",
  Accept: "application/json",
};

export default function () {
  const email = `k6-${__VU}-${__ITER}@load.dev`;

  const create = http.post(
    `${BASE}/bookings`,
    JSON.stringify({
      flights: [Number(FLIGHT_ID)],
      families: [Number(FAMILY_ID)],
      pax: { ADT: 1 },
      contact_email: email,
    }),
    { headers: JSON_HEADERS, tags: { name: "booking.create" } },
  );
  if (!check(create, { "created 201": (r) => r.status === 201 })) return;

  const body = create.json("data");
  const pnr = body.pnr;
  const token = body.access_token;
  const auth = `${BASE}/bookings/${pnr}`;

  const tv = http.put(
    `${auth}/travellers?token=${encodeURIComponent(token)}`,
    JSON.stringify({
      contact_email: email,
      passengers: [
        { type: "ADT", first_name: "K", last_name: `Six${__VU}`, dob: "1990-01-01" },
      ],
    }),
    { headers: JSON_HEADERS, tags: { name: "booking.travellers" } },
  );
  if (!check(tv, { "travellers 200": (r) => r.status === 200 })) return;

  const hold = http.post(
    `${auth}/hold?token=${encodeURIComponent(token)}`,
    "{}",
    { headers: JSON_HEADERS, tags: { name: "booking.hold" } },
  );
  check(hold, {
    "hold 200|422": (r) => r.status === 200 || r.status === 422,
  });
}
