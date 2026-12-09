"use client";

import FlightResultCard from "@/components/flight-result-card";
import { money, searchFlights, type Pax, type SearchLeg } from "@/lib/api";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useMemo, useState } from "react";

type LegSpec = { o: string; d: string; date: string };
type Sel = { flight: number; family: number; minor: number; cur: string } | null;

function parseLegs(raw: string | null): LegSpec[] {
  return (raw ?? "")
    .split(",")
    .map((s) => {
      const [o, d, date] = s.split(":");
      return { o: o ?? "", d: d ?? "", date: date ?? "" };
    })
    .filter((l) => l.o !== "" && l.d !== "" && l.date !== "");
}

/**
 * Multi-city offer picker — one /search per leg, one flight+fare selection
 * per leg, then a single /book hand-off (flights & families csv) which the
 * checkout already understands.
 */
export default function MultiCityView() {
  const sp = useSearchParams();
  const router = useRouter();
  const legs = useMemo(() => parseLegs(sp.get("legs")), [sp]);
  const pax: Pax = {
    ADT: Math.max(1, Number(sp.get("adt") ?? 1)),
    CHD: Number(sp.get("chd") ?? 0),
    INF: Number(sp.get("inf") ?? 0),
  };
  const cabin = sp.get("cabin") ?? "";

  const [results, setResults] = useState<(SearchLeg[] | "error" | null)[]>(
    () => legs.map(() => null),
  );
  const [sel, setSel] = useState<Sel[]>(() => legs.map(() => null));

  useEffect(() => {
    if (legs.length === 0) return;
    let cancelled = false;
    legs.forEach((leg, i) => {
      searchFlights({
        origin: leg.o,
        destination: leg.d,
        date: leg.date,
        pax,
        cabin: cabin || undefined,
      })
        .then((res) => {
          if (cancelled) return;
          setResults((rs) =>
            rs.map((r, idx) => (idx === i ? res.data.outbound : r)),
          );
        })
        .catch(() => {
          if (cancelled) return;
          setResults((rs) => rs.map((r, idx) => (idx === i ? "error" : r)));
        });
    });
    return () => {
      cancelled = true;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const total = sel.reduce((s, x) => s + (x?.minor ?? 0), 0);
  const currency = sel.find((x) => x !== null)?.cur ?? "USD";
  const picked = sel.filter((x) => x !== null).length;
  const complete = legs.length >= 2 && picked === legs.length;

  const pick = (i: number, leg: SearchLeg, familyId: number) => {
    const offer = leg.offers.find((o) => o.family.id === familyId);
    setSel((s) =>
      s.map((x, idx) =>
        idx === i
          ? {
              flight: leg.flight.id,
              family: familyId,
              minor: offer?.total_minor ?? 0,
              cur: offer?.currency_code ?? "USD",
            }
          : x,
      ),
    );
  };

  const continueBooking = () => {
    const ids = sel.map((x) => x?.flight).join(",");
    const fams = sel.map((x) => x?.family).join(",");
    router.push(
      `/book?flights=${ids}&families=${fams}&adt=${pax.ADT}&chd=${pax.CHD}&inf=${pax.INF}`,
    );
  };

  if (legs.length < 2) {
    return (
      <p className="mx-auto max-w-3xl px-5 py-20 text-center text-sm text-ink-soft">
        A multi-city trip needs at least two legs —{" "}
        <button onClick={() => router.push("/")} className="font-bold text-navy-800 underline">
          edit your search
        </button>
        .
      </p>
    );
  }

  const paxLabel = `${pax.ADT + pax.CHD + pax.INF} traveller${pax.ADT + pax.CHD + pax.INF > 1 ? "s" : ""}`;

  return (
    <div className="mx-auto max-w-4xl px-4 pb-24 lg:px-8">
      <div className="sticky top-3 z-30 mb-6 flex flex-wrap items-center gap-3 rounded-2xl bg-navy-900 px-5 py-3.5 text-white shadow-xl">
        <div className="text-lg font-black tracking-tight">Multi-city</div>
        <span className="text-sm text-white/70">
          {legs.length} legs · {paxLabel} · pick one flight per leg
        </span>
        <button
          type="button"
          onClick={() => router.push("/")}
          className="ml-auto rounded-full bg-white/15 px-4 py-1.5 text-xs font-bold transition hover:bg-white/25"
        >
          Edit search
        </button>
      </div>

      <div className="space-y-8">
        {legs.map((leg, i) => {
          const r = results[i];
          return (
            <section key={`${leg.o}-${leg.d}-${leg.date}`}>
              <div className="mb-3 flex items-baseline gap-3">
                <span className="grid size-7 place-items-center rounded-full bg-navy-900 text-xs font-black text-white">
                  {i + 1}
                </span>
                <h2 className="font-display text-xl font-black text-ink">
                  {leg.o} → {leg.d}
                </h2>
                <span className="text-sm text-ink-soft">{leg.date}</span>
                {sel[i] !== null && (
                  <span className="ml-auto rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700">
                    Selected ✓
                  </span>
                )}
              </div>
              {r === null ? (
                <div className="h-28 animate-pulse rounded-2xl border border-line bg-white" />
              ) : r === "error" ? (
                <p className="rounded-2xl border border-line bg-white px-5 py-4 text-sm text-ink-soft">
                  Couldn&apos;t load this leg —{" "}
                  <button
                    onClick={() => window.location.reload()}
                    className="font-bold text-navy-800 underline"
                  >
                    retry
                  </button>
                  .
                </p>
              ) : r.length === 0 ? (
                <p className="rounded-2xl border border-line bg-white px-5 py-4 text-sm text-ink-soft">
                  No flights on this date —{" "}
                  <button onClick={() => router.push("/")} className="font-bold text-navy-800 underline">
                    change it
                  </button>
                  .
                </p>
              ) : (
                <div className="space-y-3">
                  {r.map((l) => (
                    <FlightResultCard
                      key={l.flight.id}
                      leg={l}
                      selected={sel[i]?.family ?? null}
                      onSelect={(fam) => pick(i, l, fam)}
                    />
                  ))}
                </div>
              )}
            </section>
          );
        })}
      </div>

      {/* sticky summary bar */}
      <div className="sticky bottom-4 z-30 mt-8 flex items-center gap-4 rounded-2xl bg-navy-900 px-5 py-4 text-white shadow-2xl">
        <div>
          <div className="text-xs font-semibold text-white/70">
            {picked} of {legs.length} legs selected
          </div>
          <div className="text-lg font-black">
            {total > 0 ? money(total, currency) : "—"}
          </div>
        </div>
        <button
          type="button"
          disabled={!complete}
          onClick={continueBooking}
          className="ml-auto rounded-xl bg-gold-500 px-6 py-3 text-sm font-black text-navy-950 transition hover:bg-gold-400 disabled:opacity-40"
        >
          Continue →
        </button>
      </div>
    </div>
  );
}
