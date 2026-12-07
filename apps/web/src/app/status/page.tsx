import type { Metadata } from "next";
import { connection } from "next/server";
import { Suspense } from "react";
import StatusLiveFeed from "@/components/status-live-feed";

export const metadata: Metadata = {
  title: "Flight status",
  description: "Check the live status of any SkyGo flight.",
};

type Row = {
  id: number;
  flight_number: string;
  status: string;
  origin: string;
  destination: string;
  dep_local: string;
  arr_local: string;
  est_dep_local: string | null;
  est_arr_local: string | null;
  aircraft_type: string;
};

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

const CHIP: Record<string, string> = {
  scheduled: "bg-green-100 text-green-700",
  boarding: "bg-gold-100 text-gold-500",
  departed: "bg-navy-100 text-navy-700",
  arrived: "bg-green-100 text-green-700",
  delayed: "bg-red-100 text-red-700",
  cancelled: "bg-red-100 text-red-700",
};

export default function StatusPage({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-3xl px-5 pb-20">
        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
          Live
        </p>
        <h1 className="mt-2 font-display text-5xl font-black text-ink">
          Flight status
        </h1>
        <p className="mt-3 text-ink-soft">
          Enter a flight number and date to see where it stands.
        </p>
        <Suspense
          fallback={
            <p className="mt-10 animate-pulse text-ink-soft">
              Checking status…
            </p>
          }
        >
          <StatusSearch searchParams={searchParams} />
        </Suspense>
      </div>
    </main>
  );
}

async function StatusSearch({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const sp = await searchParams;
  const pick = (k: string) => {
    const v = sp[k];
    return (Array.isArray(v) ? v[0] : v) ?? "";
  };
  const flight = pick("flight").toUpperCase();
  await connection();
  const date = pick("date") || new Date().toISOString().slice(0, 10);

  let rows: Row[] = [];
  if (flight) {
    const params = new URLSearchParams({
      from: date,
      to: date,
      flight_number: flight,
    });
    const r = await fetch(`${API}/timetable?${params}`, {
      headers: { Accept: "application/json" },
    }).catch(() => null);
    if (r?.ok) rows = (await r.json()).data ?? [];
  }

  return (
    <>
      <form className="mt-6 flex flex-wrap gap-3" action="/status" method="get">
        <input
          name="flight"
          defaultValue={flight}
          placeholder="SK501"
          maxLength={8}
          className="w-40 rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-bold uppercase"
        />
        <input
          name="date"
          type="date"
          defaultValue={date}
          className="rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold"
        />
        <button className="rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-bold text-white">
          Check
        </button>
      </form>

      <div className="mt-8 space-y-4">
        {rows.map((r) => (
          <div
            key={r.id}
            className="flex items-center gap-4 rounded-2xl border border-line bg-white p-5"
          >
            <div className="grid size-11 place-items-center rounded-xl bg-navy-50 text-sm font-black text-navy-800">
              ✈
            </div>
            <div className="flex-1">
              <div className="font-bold text-ink">
                {r.flight_number} · {r.origin} → {r.destination}
              </div>
              <div className="text-sm text-ink-soft">
                Dep {r.dep_local} · Arr {r.arr_local} · {r.aircraft_type}
              </div>
              {r.est_dep_local !== null && (
                <div className="text-sm font-semibold text-red-600">
                  Now expected {r.est_dep_local}
                  {r.est_arr_local !== null && ` → ${r.est_arr_local}`}
                </div>
              )}
            </div>
            <span
              className={`rounded-full px-3 py-1.5 text-xs font-bold capitalize ${CHIP[r.status] ?? "bg-navy-100 text-navy-700"}`}
            >
              {r.status}
            </span>
          </div>
        ))}
        {flight && rows.length === 0 && (
          <div className="rounded-2xl border border-dashed border-line bg-white p-10 text-center text-ink-soft">
            No flight {flight} on {date}.
          </div>
        )}
      </div>
      <StatusLiveFeed />
    </>
  );
}
