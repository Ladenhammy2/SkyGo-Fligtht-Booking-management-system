import type { Metadata } from "next";
import { connection } from "next/server";
import { Suspense } from "react";
import StatusLiveFeed from "@/components/status-live-feed";

export const metadata: Metadata = {
  title: "Flight status",
  description: "Check the live status of any SkyGo flight.",
};

type StatusEvent = {
  from: string;
  to: string;
  reason: string | null;
  at_local: string;
};

type Row = {
  id: number;
  flight_number: string;
  status: string;
  origin: string;
  origin_city: string | null;
  destination: string;
  destination_city: string | null;
  dep_local: string;
  arr_local: string;
  est_dep_local: string | null;
  est_arr_local: string | null;
  dep_terminal: string | null;
  dep_gate: string | null;
  arr_terminal: string | null;
  arr_gate: string | null;
  aircraft_type: string | null;
  status_reason: string | null;
  events: StatusEvent[];
};

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

const CHIP: Record<string, string> = {
  scheduled: "bg-navy-100 text-navy-700",
  boarding: "bg-gold-100 text-gold-500",
  departed: "bg-sky-100 text-sky-700",
  arrived: "bg-green-100 text-green-700",
  delayed: "bg-red-100 text-red-700",
  cancelled: "bg-red-100 text-red-700",
};

const LABEL: Record<string, string> = {
  scheduled: "On schedule",
  boarding: "Boarding",
  departed: "Departed",
  arrived: "Arrived",
  delayed: "Delayed",
  cancelled: "Cancelled",
};

const hm = (local: string | null) => (local ? local.slice(11, 16) : "—");

export default function StatusPage({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-5xl px-5 pb-20">
        <div className="flex flex-wrap items-end justify-between gap-5">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
              Live
            </p>
            <h1 className="mt-2 font-display text-5xl font-black text-ink">
              Flight status
            </h1>
            <p className="mt-3 max-w-lg text-ink-soft">
              Live departures and arrivals across the network — search a flight
              number or a route.
            </p>
          </div>
          <StatusLiveFeed />
        </div>
        <Suspense
          fallback={
            <p className="mt-10 animate-pulse text-ink-soft">
              Checking status…
            </p>
          }
        >
          <StatusBoard searchParams={searchParams} />
        </Suspense>
      </div>
    </main>
  );
}

async function StatusBoard({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const sp = await searchParams;
  const pick = (k: string) => {
    const v = sp[k];
    return (Array.isArray(v) ? v[0] : v) ?? "";
  };
  await connection();

  const flight = pick("flight").toUpperCase();
  const origin = pick("origin").toUpperCase();
  const destination = pick("destination").toUpperCase();
  const date = pick("date") || new Date().toISOString().slice(0, 10);
  const filtered = Boolean(flight || origin || destination || pick("date"));

  const params = new URLSearchParams({ from: date, to: date, per_page: "100" });
  if (flight) params.set("flight_number", flight);
  if (origin) params.set("origin", origin);
  if (destination) params.set("destination", destination);

  let rows: Row[] = [];
  let failed = false;
  const r = await fetch(`${API}/timetable?${params}`, {
    headers: { Accept: "application/json" },
    cache: "no-store",
  }).catch(() => null);
  if (r?.ok) {
    rows = (await r.json()).data ?? [];
  } else {
    failed = true;
  }

  const today = new Date().toISOString().slice(0, 10);
  const heading = filtered
    ? "Search results"
    : date === today
      ? "Today's departures"
      : `Departures · ${date}`;

  return (
    <>
      <form
        className="mt-8 flex flex-wrap items-end gap-3 rounded-2xl border border-line bg-white p-5 shadow-sm"
        action="/status"
        method="get"
      >
        <label className="text-xs font-bold uppercase tracking-wider text-ink-soft">
          Flight no.
          <input
            name="flight"
            defaultValue={flight}
            placeholder="SK201"
            maxLength={8}
            className="mt-1 block w-32 rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-bold uppercase text-ink"
          />
        </label>
        <label className="text-xs font-bold uppercase tracking-wider text-ink-soft">
          From
          <input
            name="origin"
            defaultValue={origin}
            placeholder="JUB"
            maxLength={3}
            className="mt-1 block w-24 rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-bold uppercase tracking-normal text-ink"
          />
        </label>
        <label className="text-xs font-bold uppercase tracking-wider text-ink-soft">
          To
          <input
            name="destination"
            defaultValue={destination}
            placeholder="NBO"
            maxLength={3}
            className="mt-1 block w-24 rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-bold uppercase tracking-normal text-ink"
          />
        </label>
        <label className="text-xs font-bold uppercase tracking-wider text-ink-soft">
          Date
          <input
            name="date"
            type="date"
            defaultValue={date}
            className="mt-1 block rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold text-ink"
          />
        </label>
        <button className="rounded-xl bg-navy-900 px-6 py-2.5 text-sm font-bold text-white transition hover:bg-navy-800">
          Check status
        </button>
        {filtered && (
          <a
            href="/status"
            className="px-2 py-2.5 text-sm font-semibold text-ink-soft underline-offset-4 hover:text-ink hover:underline"
          >
            Today&apos;s board
          </a>
        )}
      </form>

      <div className="mt-8 overflow-hidden rounded-3xl border border-line bg-white shadow-sm">
        <div className="flex items-center justify-between border-b border-line px-6 py-4">
          <h2 className="text-xs font-black uppercase tracking-[0.2em] text-ink">
            {heading}
          </h2>
          <span className="text-xs text-ink-soft">
            {rows.length} flight{rows.length === 1 ? "" : "s"}
          </span>
        </div>

        <div className="hidden grid-cols-[7rem_1fr_5.5rem_5.5rem_6.5rem_7.5rem] items-center gap-3 border-b border-line bg-navy-50/60 px-6 py-2.5 text-[10px] font-black uppercase tracking-[0.15em] text-ink-soft sm:grid">
          <span>Flight</span>
          <span>Route</span>
          <span>Sched</span>
          <span>Expected</span>
          <span>Gate</span>
          <span className="text-right">Status</span>
        </div>

        {rows.map((r) => {
          const estDep = hm(r.est_dep_local);
          const delayed = estDep !== "—" && estDep !== hm(r.dep_local);
          const chip = CHIP[r.status] ?? "bg-navy-100 text-navy-700";
          return (
            <details
              key={r.id}
              className="group border-b border-line last:border-b-0 open:bg-surface/60"
            >
              <summary className="grid cursor-pointer list-none grid-cols-2 items-center gap-3 px-6 py-4 transition hover:bg-surface/60 sm:grid-cols-[7rem_1fr_5.5rem_5.5rem_6.5rem_7.5rem]">
                <span className="font-black tracking-tight text-ink">
                  {r.flight_number}
                </span>
                <span className="min-w-0">
                  <span className="block truncate text-sm font-semibold text-ink">
                    {r.origin} → {r.destination}
                    <span className="font-normal text-ink-soft">
                      {" "}
                      · {r.origin_city ?? r.origin} to{" "}
                      {r.destination_city ?? r.destination}
                    </span>
                  </span>
                  <span className="text-xs text-ink-soft">
                    Arr {hm(r.arr_local)}
                    {r.aircraft_type ? ` · ${r.aircraft_type}` : ""}
                  </span>
                </span>
                <span
                  className={`text-sm font-bold tabular-nums ${
                    delayed ? "text-ink-soft line-through" : "text-ink"
                  }`}
                >
                  {hm(r.dep_local)}
                </span>
                <span
                  className={`text-sm font-bold tabular-nums ${
                    delayed ? "text-red-600" : "text-ink-soft"
                  }`}
                >
                  {estDep}
                </span>
                <span className="text-sm font-semibold tabular-nums text-ink">
                  {r.dep_gate || "—"}
                  {r.dep_terminal ? ` · T${r.dep_terminal}` : ""}
                </span>
                <span className="text-right">
                  <span
                    className={`inline-block rounded-full px-3 py-1.5 text-[11px] font-bold ${chip}`}
                  >
                    {LABEL[r.status] ?? r.status}
                  </span>
                </span>
              </summary>

              <div className="border-t border-line/70 px-6 py-5">
                {r.status_reason && (
                  <p className="mb-4 inline-block rounded-lg bg-red-50 px-3 py-1.5 text-xs font-semibold text-red-700">
                    {r.status_reason}
                  </p>
                )}
                <div className="grid gap-5 sm:grid-cols-3">
                  <dl className="space-y-1.5 text-sm">
                    <div className="flex gap-2">
                      <dt className="w-20 text-ink-soft">Departure</dt>
                      <dd className="font-semibold text-ink">
                        {r.dep_local}
                        {delayed && (
                          <span className="text-red-600">
                            {" "}
                            → est {r.est_dep_local}
                          </span>
                        )}
                      </dd>
                    </div>
                    <div className="flex gap-2">
                      <dt className="w-20 text-ink-soft">Arrival</dt>
                      <dd className="font-semibold text-ink">
                        {r.arr_local}
                        {r.est_arr_local && (
                          <span className="text-red-600">
                            {" "}
                            → est {r.est_arr_local}
                          </span>
                        )}
                      </dd>
                    </div>
                  </dl>
                  <dl className="space-y-1.5 text-sm">
                    <div className="flex gap-2">
                      <dt className="w-24 text-ink-soft">Dep gate</dt>
                      <dd className="font-semibold text-ink">
                        {r.dep_gate || "—"}
                        {r.dep_terminal ? ` · Terminal ${r.dep_terminal}` : ""}
                      </dd>
                    </div>
                    <div className="flex gap-2">
                      <dt className="w-24 text-ink-soft">Arr gate</dt>
                      <dd className="font-semibold text-ink">
                        {r.arr_gate || "—"}
                        {r.arr_terminal ? ` · Terminal ${r.arr_terminal}` : ""}
                      </dd>
                    </div>
                  </dl>
                  <div className="text-sm">
                    <p className="mb-2 text-xs font-bold uppercase tracking-wider text-ink-soft">
                      Status history
                    </p>
                    {r.events.length === 0 ? (
                      <p className="text-ink-soft">No changes yet.</p>
                    ) : (
                      <ol className="space-y-1.5">
                        {r.events.map((e, i) => (
                          <li key={i} className="flex items-baseline gap-2">
                            <span className="tabular-nums text-ink-soft">
                              {e.at_local.slice(11, 16)}
                            </span>
                            <span className="font-semibold capitalize text-ink">
                              {e.from} → {e.to}
                            </span>
                            {e.reason && (
                              <span className="text-ink-soft">— {e.reason}</span>
                            )}
                          </li>
                        ))}
                      </ol>
                    )}
                  </div>
                </div>
              </div>
            </details>
          );
        })}

        {rows.length === 0 && (
          <div className="p-12 text-center text-ink-soft">
            {failed
              ? "Status feed unavailable — try again in a moment."
              : filtered
                ? `No flights match on ${date}.`
                : `No published departures on ${date}.`}
          </div>
        )}
      </div>

      <p className="mt-4 text-xs text-ink-soft">
        Times are local to each airport. Gate and terminal assignments appear
        when operations publishes them.
      </p>
    </>
  );
}
