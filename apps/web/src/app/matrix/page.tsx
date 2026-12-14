import { money } from "@/lib/api";
import type { Metadata } from "next";
import { connection } from "next/server";
import { Suspense } from "react";

export const metadata: Metadata = { title: "Price matrix" };

const API = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api/v1";

type MatrixClass = {
  booking_class: { id: number; code: string; name: string };
  currency_code: string;
  days: { date: string; amount_minor: number | null }[];
};

type MatrixRow = {
  date: string;
  cells: {
    cls: string;
    total_minor: number | null;
    currency_code: string;
  }[];
};

/** Pivot the API's per-class rows (days as cells) into date rows. */
async function loadMatrix(routeId: number, date: string): Promise<MatrixRow[]> {
  const r = await fetch(
    `${API}/pricing/matrix?route_id=${routeId}&date=${date}&span=3`,
    {
      headers: { Accept: "application/json" },
    },
  ).catch(() => null);
  if (!r?.ok) return [];
  const data = (await r.json()).data as
    | { route_id: number; classes: MatrixClass[] }
    | undefined;
  const classes = data?.classes ?? [];
  const dates = [...new Set(classes.flatMap((c) => c.days.map((d) => d.date)))];
  return dates.map((day) => ({
    date: day,
    cells: classes.map((c) => ({
      cls: c.booking_class.code,
      total_minor:
        c.days.find((d) => d.date === day)?.amount_minor ?? null,
      currency_code: c.currency_code,
    })),
  }));
}

export default function MatrixPage({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-5xl px-5 pb-20 lg:px-8">
        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
          ±3 days
        </p>
        <h1 className="mt-2 font-display text-5xl font-black text-ink">
          Price matrix
        </h1>
        <p className="mt-3 text-ink-soft">
          Lowest fare per booking class, per day — slide the calendar to spot
          the cheapest date.
        </p>
        <Suspense
          fallback={
            <p className="mt-10 animate-pulse text-ink-soft">Loading matrix…</p>
          }
        >
          <Matrix searchParams={searchParams} />
        </Suspense>
      </div>
    </main>
  );
}

async function Matrix({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const sp = await searchParams;
  const pick = (k: string) => {
    const v = sp[k];
    return (Array.isArray(v) ? v[0] : v) ?? "";
  };
  const routeId = Number(pick("route") || 0);
  await connection();
  const date = pick("date") || new Date().toISOString().slice(0, 10);
  const rows = routeId ? await loadMatrix(routeId, date) : [];
  const clss = [
    ...new Set(rows.flatMap((r) => r.cells.map((f) => f.cls))),
  ];
  const min = Math.min(
    ...rows.flatMap((r) => r.cells.map((f) => f.total_minor ?? Infinity)),
  );

  return (
    <>
      <form className="mt-6 flex flex-wrap gap-3" action="/matrix" method="get">
        <input
          name="route"
          defaultValue={pick("route")}
          placeholder="Route id"
          inputMode="numeric"
          className="w-36 rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold"
        />
        <input
          name="date"
          type="date"
          defaultValue={date}
          className="rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold"
        />
        <button className="rounded-xl bg-navy-900 px-5 py-2.5 text-sm font-bold text-white">
          Show
        </button>
      </form>

      {rows.length > 0 && (
        <div className="mt-8 overflow-x-auto rounded-2xl border border-line bg-white">
          <table className="w-full min-w-[480px] text-center text-sm">
            <thead>
              <tr className="border-b border-line bg-navy-50/60 text-xs uppercase tracking-wider text-ink-soft">
                <th className="px-4 py-3 text-left">Date</th>
                {clss.map((f) => (
                  <th key={f} className="px-4 py-3">
                    {f}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {rows.map((r) => (
                <tr
                  key={r.date}
                  className="border-b border-line/60 last:border-0"
                >
                  <td className="px-4 py-3 text-left font-bold text-ink">
                    {r.date}
                  </td>
                  {clss.map((f) => {
                    const cell = r.cells.find((x) => x.cls === f);
                    const best = cell?.total_minor === min;
                    return (
                      <td key={f} className="px-4 py-3">
                        {cell?.total_minor ? (
                          <span
                            className={`inline-block rounded-lg px-3 py-1.5 font-bold ${
                              best
                                ? "bg-gold-100 text-navy-900 ring-1 ring-gold-500"
                                : "text-ink"
                            }`}
                          >
                            {money(cell.total_minor, cell.currency_code)}
                          </span>
                        ) : (
                          <span className="text-ink-soft/50">—</span>
                        )}
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {routeId > 0 && rows.length === 0 && (
        <div className="mt-8 rounded-2xl border border-dashed border-line bg-white p-10 text-center text-ink-soft">
          No fares in this window.
        </div>
      )}
    </>
  );
}
