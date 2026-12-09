"use client";

import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { API, money } from "@/lib/api";

type TimetableRow = {
  route_id: number;
  flight_number: string;
  origin: string;
  origin_city: string | null;
  destination: string;
  destination_city: string | null;
  dep_at_utc: string;
  duration_minutes: number | null;
};

type RouteCard = {
  routeId: number;
  origin: string;
  originCity: string | null;
  destination: string;
  destinationCity: string | null;
  nextDep: string; // Y-m-d
  durationMin: number | null;
  fromMinor: number | null;
  currency: string | null;
};

const MAX_CARDS = 6;

function fmtDuration(min: number | null): string {
  if (min === null) return "";
  return `${Math.floor(min / 60)}h ${String(min % 60).padStart(2, "0")}m`;
}

function fmtNextDep(iso: string): string {
  const d = new Date(iso);
  return d.toLocaleDateString("en-GB", {
    day: "numeric",
    month: "short",
    timeZone: "UTC",
  });
}

/**
 * Trending & popular routes — earliest published departure per route
 * (timetable feed) dressed with the month's cheapest ADT fare
 * (pricing calendar). Origin defaults to the network's busiest hub and
 * can be switched via the From chip. Falls back to a timetable link if
 * the feeds fail — never renders an empty strip.
 */
export default function PopularRoutes() {
  const [routes, setRoutes] = useState<RouteCard[] | null>(null);
  const [origins, setOrigins] = useState<string[]>([]);
  const [origin, setOrigin] = useState<string | null>(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    const ctrl = new AbortController();
    void (async () => {
      try {
        const from = new Date().toISOString().slice(0, 10);
        const to = new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10);
        const res = await fetch(
          `${API}/timetable?from=${from}&to=${to}&per_page=100`,
          { headers: { Accept: "application/json" }, signal: ctrl.signal },
        );
        if (!res.ok) throw new Error(`timetable ${res.status}`);
        const body = (await res.json()) as { data?: TimetableRow[] };

        // earliest published departure per route
        const seen = new Map<number, TimetableRow>();
        for (const row of body.data ?? []) {
          if (!seen.has(row.route_id)) seen.set(row.route_id, row);
        }
        const byOrigin = new Map<string, number>();
        for (const r of seen.values()) {
          byOrigin.set(r.origin, (byOrigin.get(r.origin) ?? 0) + 1);
        }
        const list = [...byOrigin.entries()]
          .sort((a, b) => b[1] - a[1])
          .map(([o]) => o);
        setOrigins(list);
        const picked = list.includes("JUB") ? "JUB" : (list[0] ?? null);
        setOrigin(picked);

        // dress each route with the month's cheapest fare
        const month = new Date().toISOString().slice(0, 7);
        const cards: RouteCard[] = [];
        for (const r of seen.values()) {
          const nextDep = r.dep_at_utc.slice(0, 10);
          let fromMinor: number | null = null;
          let currency: string | null = null;
          try {
            const cal = await fetch(
              `${API}/pricing/calendar?route_id=${r.route_id}&month=${month}`,
              { headers: { Accept: "application/json" }, signal: ctrl.signal },
            );
            const calBody = (await cal.json()) as {
              data?: { amount_minor: number; currency_code: string }[];
            };
            for (const day of calBody.data ?? []) {
              if (fromMinor === null || day.amount_minor < fromMinor) {
                fromMinor = day.amount_minor;
                currency = day.currency_code;
              }
            }
          } catch {
            /* fare stays null — card still renders */
          }
          cards.push({
            routeId: r.route_id,
            origin: r.origin,
            originCity: r.origin_city,
            destination: r.destination,
            destinationCity: r.destination_city,
            nextDep,
            durationMin: r.duration_minutes,
            fromMinor,
            currency,
          });
        }
        setRoutes(cards);
      } catch {
        // StrictMode dev double-mounts effects — the first run's abort must
        // not flip the section into the failed state.
        if (!ctrl.signal.aborted) setFailed(true);
      }
    })();
    return () => {
      ctrl.abort();
    };
  }, []);

  const visible = useMemo(
    () =>
      (routes ?? [])
        .filter((r) => origin === null || r.origin === origin)
        .slice(0, MAX_CARDS),
    [routes, origin],
  );

  if (failed) {
    return (
      <section className="mx-auto max-w-6xl px-5 py-10 lg:px-8">
        <Link href="/timetable" className="text-sm font-semibold text-navy-800 hover:underline">
          View timetable →
        </Link>
      </section>
    );
  }

  return (
    <section className="mx-auto max-w-6xl px-5 py-12 lg:px-8">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <p className="text-xs font-semibold uppercase tracking-[0.3em] text-gold-500">
            Trending routes
          </p>
          <h2 className="mt-2 font-display text-3xl font-black text-ink md:text-4xl">
            Where everyone&apos;s flying
          </h2>
        </div>
        {origins.length > 1 && (
          <label className="flex items-center gap-2 rounded-full border border-line bg-white px-4 py-2 text-xs font-bold text-ink-soft">
            From:
            <select
              value={origin ?? ""}
              onChange={(e) => { setOrigin(e.target.value); }}
              className="bg-transparent font-bold text-navy-900 outline-none"
            >
              {origins.map((o) => (
                <option key={o} value={o}>{o}</option>
              ))}
            </select>
          </label>
        )}
      </div>

      <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {routes === null
          ? Array.from({ length: 3 }, (_, i) => (
              <div
                key={i}
                className="h-[132px] animate-pulse rounded-2xl border border-line bg-white"
              />
            ))
          : visible.map((r) => (
              <Link
                key={r.routeId}
                href={`/results?o=${r.origin}&d=${r.destination}&date=${r.nextDep}&adt=1`}
                className="group rounded-2xl border border-line bg-white p-5 transition hover:-translate-y-0.5 hover:shadow-lg hover:shadow-navy-950/10"
              >
                <div className="flex items-center gap-3">
                  <span className="font-display text-xl font-black text-navy-900">
                    {r.origin}
                  </span>
                  <span className="relative flex-1 border-t border-dashed border-line">
                    <span className="absolute -top-2.5 left-1/2 -translate-x-1/2 text-xs text-navy-400 transition group-hover:translate-x-1">
                      ✈
                    </span>
                  </span>
                  <span className="font-display text-xl font-black text-navy-900">
                    {r.destination}
                  </span>
                </div>
                <p className="mt-1 truncate text-xs text-ink-soft">
                  {r.originCity ?? r.origin} to {r.destinationCity ?? r.destination}
                </p>
                <div className="mt-4 flex items-end justify-between gap-2">
                  <p className="text-sm font-bold text-gold-600">
                    {r.fromMinor !== null && r.currency !== null ? (
                      <>
                        <span className="text-xs font-semibold uppercase tracking-wide text-ink-soft">
                          from{" "}
                        </span>
                        {money(r.fromMinor, r.currency)}
                      </>
                    ) : (
                      <span className="text-xs font-semibold text-ink-soft">
                        Schedule opens soon
                      </span>
                    )}
                  </p>
                  <p className="shrink-0 text-xs text-ink-soft">
                    Next: {fmtNextDep(r.nextDep)}
                    {r.durationMin !== null && ` · ${fmtDuration(r.durationMin)}`}
                  </p>
                </div>
              </Link>
            ))}
      </div>
    </section>
  );
}
