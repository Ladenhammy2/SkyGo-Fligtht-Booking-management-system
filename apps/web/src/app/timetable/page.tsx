import type { Metadata } from "next";
import { connection } from "next/server";
import { Suspense } from "react";

export const metadata: Metadata = {
  title: "Timetable",
  description:
    "SkyGo flight schedule — departures and arrivals across the network.",
};

type Row = {
  id: number;
  flight_number: string;
  status: string;
  origin: string;
  destination: string;
  dep_local: string;
  arr_local: string;
  aircraft_type: string;
};

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

async function load(
  origin: string | null,
  destination: string | null,
): Promise<Row[]> {
  await connection();
  const from = new Date().toISOString().slice(0, 10);
  const to = new Date(Date.now() + 14 * 864e5).toISOString().slice(0, 10);
  const params = new URLSearchParams({ from, to });
  if (origin) params.set("origin", origin);
  if (destination) params.set("destination", destination);
  const r = await fetch(`${API}/timetable?${params}`, {
    headers: { Accept: "application/json" },
  });
  if (!r.ok) return [];
  const j = await r.json();
  return j.data ?? [];
}

export default function TimetablePage({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-5xl px-5 pb-20 lg:px-8">
        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
          Schedule
        </p>
        <h1 className="mt-2 font-display text-5xl font-black text-ink">
          Timetable
        </h1>
        <p className="mt-3 text-ink-soft">
          Published flights for the next two weeks.
        </p>
        <Suspense
          fallback={
            <p className="mt-10 animate-pulse text-ink-soft">
              Loading schedule…
            </p>
          }
        >
          <Timetable searchParams={searchParams} />
        </Suspense>
      </div>
    </main>
  );
}

async function Timetable({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const sp = await searchParams;
  const pick = (k: string) => {
    const v = sp[k];
    return (Array.isArray(v) ? v[0] : v) ?? "";
  };
  const origin = pick("o").toUpperCase() || null;
  const destination = pick("d").toUpperCase() || null;
  const rows = await load(origin, destination);

  return (
    <>
      {origin || destination ? (
        <p className="mt-4 text-sm font-semibold text-ink">
          {origin || "anywhere"} → {destination || "anywhere"}
        </p>
      ) : null}

      <form
        className="mt-6 flex flex-wrap gap-3"
        action="/timetable"
        method="get"
      >
        <input
          name="o"
          defaultValue={origin ?? ""}
          placeholder="From (IATA)"
          maxLength={3}
          className="w-40 rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold uppercase"
        />
        <input
          name="d"
          defaultValue={destination ?? ""}
          placeholder="To (IATA)"
          maxLength={3}
          className="w-40 rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold uppercase"
        />
        <button className="rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-bold text-white">
          Filter
        </button>
      </form>

      <div className="mt-8 overflow-hidden rounded-2xl border border-line bg-white">
        <table className="w-full text-left text-sm">
          <thead>
            <tr className="border-b border-line bg-navy-50/60 text-xs uppercase tracking-wider text-ink-soft">
              <th className="px-5 py-3">Flight</th>
              <th className="px-5 py-3">Route</th>
              <th className="px-5 py-3">Departs</th>
              <th className="px-5 py-3">Arrives</th>
              <th className="px-5 py-3">Aircraft</th>
              <th className="px-5 py-3">Status</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((r) => (
              <tr
                key={r.id}
                className="border-b border-line/60 last:border-0 hover:bg-navy-50/40"
              >
                <td className="px-5 py-3.5 font-bold text-ink">
                  {r.flight_number}
                </td>
                <td className="px-5 py-3.5 font-semibold">
                  {r.origin} → {r.destination}
                </td>
                <td className="px-5 py-3.5 text-ink-soft">{r.dep_local}</td>
                <td className="px-5 py-3.5 text-ink-soft">{r.arr_local}</td>
                <td className="px-5 py-3.5 text-ink-soft">{r.aircraft_type}</td>
                <td className="px-5 py-3.5">
                  <span className="rounded-full bg-green-100 px-2.5 py-1 text-xs font-bold text-green-700">
                    {r.status}
                  </span>
                </td>
              </tr>
            ))}
            {rows.length === 0 && (
              <tr>
                <td
                  colSpan={6}
                  className="px-5 py-14 text-center text-ink-soft"
                >
                  No published flights in this window.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </>
  );
}
