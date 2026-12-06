import http from "k6/http";
import { check, sleep } from "k6";

// k6 load test — public search endpoint (read path, the highest-volume
// surface). Run: k6 run ops/k6/search.js
//   k6 run -e BASE=http://api.test -e VUS=50 -e DURATION=2m ops/k6/search.js

export const options = {
  vus: Number(__ENV.VUS ?? 20),
  duration: __ENV.DURATION ?? "60s",
  thresholds: {
    http_req_failed: ["rate<0.01"],
    http_req_duration: ["p(95)<800"],
  },
};

const BASE = __ENV.BASE ?? "http://127.0.0.1:8000/api/v1";

// Dev fixtures serve these OD pairs over a rolling date window.
const PAIRS = [
  ["JUB", "NBO"], ["JUB", "ADD"], ["NBO", "JUB"], ["ADD", "JUB"],
];

function datePlus(days) {
  const d = new Date(Date.now() + days * 86400e3);
  return d.toISOString().slice(0, 10);
}

export default function () {
  const [o, d] = PAIRS[Math.floor(Math.random() * PAIRS.length)];
  const date = datePlus(1 + Math.floor(Math.random() * 14));
  const res = http.get(
    `${BASE}/search?origin=${o}&destination=${d}&date=${date}&pax=1`,
    { headers: { Accept: "application/json" }, tags: { name: "search" } },
  );
  check(res, {
    "status 200": (r) => r.status === 200,
    "json body": (r) => r.headers["Content-Type"]?.includes("json"),
  });
  sleep(0.3 + Math.random() * 0.4);
}
