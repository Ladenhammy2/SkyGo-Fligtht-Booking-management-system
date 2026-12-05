"use client";

import {
  money,
  type Pax,
  type SearchLeg,
  type SearchResponse,
} from "@/lib/api";
import { useRouter } from "next/navigation";
import { useMemo, useState } from "react";
import FlightResultCard from "./flight-result-card";

type Props = {
  res: SearchResponse;
  pax: Pax;
  cabin: string | null;
};

type SortKey = "price" | "duration" | "dep";

const TIME_BANDS = [
  { key: "early", label: "Before 6am", test: (h: number) => h < 6 },
  {
    key: "morning",
    label: "6am – noon",
    test: (h: number) => h >= 6 && h < 12,
  },
  {
    key: "afternoon",
    label: "Noon – 6pm",
    test: (h: number) => h >= 12 && h < 18,
  },
  { key: "evening", label: "After 6pm", test: (h: number) => h >= 18 },
];

function minOffer(l: SearchLeg): number {
  return Math.min(...l.offers.map((o) => o.total_minor));
}

export default function ResultsView({ res, pax }: Props) {
  const router = useRouter();
  const [sort, setSort] = useState<SortKey>("price");
  const [bands, setBands] = useState<string[]>([]);
  const [maxPrice, setMaxPrice] = useState<number | null>(null);
  const [families, setFamilies] = useState<string[]>([]);
  const [selOut, setSelOut] = useState<{
    flight: number;
    family: number;
  } | null>(null);
  const [selIn, setSelIn] = useState<{ flight: number; family: number } | null>(
    null,
  );

  const legs = res.data.outbound;
  const inbound = res.data.inbound;

  const priceCap = useMemo(
    () => (legs.length ? Math.max(...legs.map(minOffer)) : 0),
    [legs],
  );
  const cap = maxPrice ?? priceCap;
  const familyCodes = useMemo(
    () => [...new Set(legs.flatMap((l) => l.offers.map((o) => o.family.code)))],
    [legs],
  );

  const filtered = useMemo(() => {
    let out = legs.filter((l) => minOffer(l) <= cap);
    if (bands.length) {
      out = out.filter((l) => {
        const h = new Date(l.flight.dep_at_utc).getUTCHours();
        return bands.some((k) => TIME_BANDS.find((b) => b.key === k)?.test(h));
      });
    }
    if (families.length) {
      out = out.filter((l) =>
        l.offers.some((o) => families.includes(o.family.code)),
      );
    }
    const key = (l: SearchLeg) =>
      sort === "price"
        ? minOffer(l)
        : sort === "duration"
          ? (l.flight.duration_minutes ?? 9e9)
          : new Date(l.flight.dep_at_utc).getTime();
    return [...out].sort((a, b) => key(a) - key(b));
  }, [legs, cap, bands, families, sort]);

  const selTotal = useMemo(() => {
    const pick = (
      list: SearchLeg[] | null,
      sel: { flight: number; family: number } | null,
    ) => {
      if (!list || !sel) return null;
      const leg = list.find((l) => l.flight.id === sel.flight);
      return leg?.offers.find((o) => o.family.id === sel.family) ?? null;
    };
    const a = pick(legs, selOut);
    const b = pick(inbound, selIn);
    const items = [a, b].filter(Boolean);
    if (!items.length) return null;
    return {
      minor: items.reduce((s, i) => s + (i?.total_minor ?? 0), 0),
      cur: items[0]?.currency_code ?? "USD",
      complete: inbound === null ? a !== null : a !== null && b !== null,
    };
  }, [legs, inbound, selOut, selIn]);

  const resetAll = () => {
    setBands([]);
    setFamilies([]);
    setMaxPrice(null);
    setSort("price");
  };

  const q = res.meta.query;
  const paxLabel = `${pax.ADT + pax.CHD + pax.INF} traveller${pax.ADT + pax.CHD + pax.INF > 1 ? "s" : ""}`;

  const continueBooking = () => {
    const ids = [selOut?.flight, selIn?.flight].filter(Boolean).join(",");
    const fams = [selOut?.family, selIn?.family].filter(Boolean).join(",");
    router.push(
      `/book?flights=${ids}&families=${fams}&adt=${pax.ADT}&chd=${pax.CHD}&inf=${pax.INF}`,
    );
  };

  return (
    <div className="mx-auto max-w-7xl px-4 py-6 lg:px-8">
      {/* sticky edit bar */}
      <div className="sticky top-3 z-30 mb-6 flex flex-wrap items-center gap-3 rounded-2xl bg-navy-900 px-5 py-3.5 text-white shadow-xl">
        <div className="flex items-center gap-2 text-lg font-black tracking-tight">
          {q.origin} <span className="text-gold-400">→</span> {q.destination}
        </div>
        <span className="text-sm text-white/70">
          {q.date}
          {q.return_date ? ` → ${q.return_date}` : ""} · {paxLabel} ·{" "}
          {res.meta.count.outbound} outbound
          {inbound !== null ? ` · ${res.meta.count.inbound} return` : ""}
        </span>
        <button
          type="button"
          onClick={() => router.push("/")}
          className="ml-auto rounded-full bg-white/15 px-4 py-1.5 text-xs font-bold transition hover:bg-white/25"
        >
          Edit search
        </button>
      </div>

      <div className="grid gap-6 lg:grid-cols-[240px_1fr]">
        {/* filter panel */}
        <aside className="space-y-5 self-start rounded-2xl border border-line bg-white p-5 lg:sticky lg:top-24">
          <div className="flex items-center justify-between">
            <h2 className="text-sm font-black uppercase tracking-wider text-ink">
              Filters
            </h2>
            <button
              type="button"
              onClick={resetAll}
              className="text-xs font-bold text-navy-700 hover:underline"
            >
              Reset all
            </button>
          </div>

          <fieldset>
            <legend className="mb-2 text-xs font-bold text-ink-soft">
              Max price
            </legend>
            <input
              type="range"
              min={0}
              max={priceCap}
              value={cap}
              onChange={(e) => setMaxPrice(Number(e.target.value))}
              className="w-full accent-navy-800"
              aria-label="Maximum price"
            />
            <div className="text-sm font-bold text-navy-900">
              up to {money(cap, legs[0]?.offers[0]?.currency_code ?? "USD")}
            </div>
          </fieldset>

          <fieldset>
            <legend className="mb-2 text-xs font-bold text-ink-soft">
              Departure time
            </legend>
            {TIME_BANDS.map((b) => (
              <label
                key={b.key}
                className="flex items-center gap-2 py-1 text-sm text-ink"
              >
                <input
                  type="checkbox"
                  checked={bands.includes(b.key)}
                  onChange={(e) =>
                    setBands((s) =>
                      e.target.checked
                        ? [...s, b.key]
                        : s.filter((x) => x !== b.key),
                    )
                  }
                  className="accent-navy-800"
                />
                {b.label}
                <span className="ml-auto text-xs text-ink-soft">
                  {
                    legs.filter((l) =>
                      b.test(new Date(l.flight.dep_at_utc).getUTCHours()),
                    ).length
                  }
                </span>
              </label>
            ))}
          </fieldset>

          {familyCodes.length > 0 && (
            <fieldset>
              <legend className="mb-2 text-xs font-bold text-ink-soft">
                Fare family
              </legend>
              {familyCodes.map((c) => (
                <label
                  key={c}
                  className="flex items-center gap-2 py-1 text-sm text-ink"
                >
                  <input
                    type="checkbox"
                    checked={families.includes(c)}
                    onChange={(e) =>
                      setFamilies((s) =>
                        e.target.checked ? [...s, c] : s.filter((x) => x !== c),
                      )
                    }
                    className="accent-navy-800"
                  />
                  {c}
                </label>
              ))}
            </fieldset>
          )}
        </aside>

        {/* results column */}
        <div>
          <div className="mb-4 flex items-center justify-between">
            <span className="text-sm font-semibold text-ink-soft">
              {filtered.length} outbound flight
              {filtered.length === 1 ? "" : "s"}
            </span>
            <div className="flex items-center gap-3">
              <label className="text-xs font-semibold text-ink-soft">
                Sort{" "}
                <select
                  value={sort}
                  onChange={(e) => setSort(e.target.value as SortKey)}
                  className="rounded-lg border border-line bg-white px-2 py-1.5 text-xs font-bold text-ink"
                >
                  <option value="price">Cheapest</option>
                  <option value="dep">Departure</option>
                  <option value="duration">Duration</option>
                </select>
              </label>
              <a
                href={`/matrix?o=${q.origin}&d=${q.destination}&date=${q.date}`}
                className="rounded-lg border border-line bg-white px-3 py-1.5 text-xs font-bold text-navy-800 hover:bg-navy-50"
              >
                Price matrix
              </a>
            </div>
          </div>

          <div className="space-y-4">
            {filtered.map((leg) => (
              <FlightResultCard
                key={leg.flight.id}
                leg={leg}
                selected={
                  selOut?.flight === leg.flight.id ? selOut.family : null
                }
                onSelect={(fam) =>
                  setSelOut((s) =>
                    s?.flight === leg.flight.id && s.family === fam
                      ? null
                      : { flight: leg.flight.id, family: fam },
                  )
                }
              />
            ))}
            {filtered.length === 0 && (
              <div className="rounded-2xl border border-dashed border-line bg-white p-10 text-center">
                <div className="text-3xl" aria-hidden>
                  ✈
                </div>
                <p className="mt-3 font-bold text-ink">
                  No flights match your filters
                </p>
                <p className="text-sm text-ink-soft">
                  Loosen a filter or reset all to see every option.
                </p>
              </div>
            )}
          </div>

          {inbound !== null && (
            <>
              <h2 className="mb-4 mt-10 text-sm font-black uppercase tracking-wider text-ink">
                Return · {q.destination} → {q.origin} · {q.return_date}
              </h2>
              <div className="space-y-4">
                {inbound.map((leg) => (
                  <FlightResultCard
                    key={leg.flight.id}
                    leg={leg}
                    selected={
                      selIn?.flight === leg.flight.id ? selIn.family : null
                    }
                    onSelect={(fam) =>
                      setSelIn((s) =>
                        s?.flight === leg.flight.id && s.family === fam
                          ? null
                          : { flight: leg.flight.id, family: fam },
                      )
                    }
                  />
                ))}
                {inbound.length === 0 && (
                  <div className="rounded-2xl border border-dashed border-line bg-white p-10 text-center">
                    <p className="font-bold text-ink">
                      No return flights on this date
                    </p>
                  </div>
                )}
              </div>
            </>
          )}
        </div>
      </div>

      {/* running total bar */}
      {selTotal && (
        <div className="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white/95 px-5 py-3.5 shadow-[0_-8px_30px_rgb(5_13_33/0.15)] backdrop-blur">
          <div className="mx-auto flex max-w-7xl items-center gap-4">
            <div>
              <div className="text-xs font-semibold text-ink-soft">
                {selOut ? "Outbound selected" : "Pick an outbound"}
                {inbound !== null
                  ? ` · ${selIn ? "return selected" : "pick a return"}`
                  : ""}
              </div>
              <div className="text-xl font-black text-navy-900">
                {money(selTotal.minor, selTotal.cur)}
                <span className="ml-2 text-xs font-normal text-ink-soft">
                  for {paxLabel}
                </span>
              </div>
            </div>
            <button
              type="button"
              disabled={!selTotal.complete}
              onClick={continueBooking}
              className="ml-auto rounded-xl bg-navy-900 px-8 py-3 text-sm font-bold text-white shadow-lg disabled:opacity-40"
            >
              Continue →
            </button>
          </div>
        </div>
      )}
    </div>
  );
}
