"use client";

import type { AirportPick, Pax } from "@/lib/api";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import AirportField from "./airport-field";

type Trip = "round" | "oneway" | "multi";

type LegDraft = {
  from: AirportPick | null;
  to: AirportPick | null;
  date: string;
};

const MAX_LEGS = 5;

const TABS = [
  { key: "flights", label: "Book a flight", icon: "✈", href: null },
  { key: "manage", label: "Manage", icon: "▤", href: "/manage" },
  { key: "checkin", label: "Check-in", icon: "✓", href: "/checkin" },
  { key: "status", label: "Status", icon: "◷", href: "/status" },
] as const;

const TRIPS = [
  { v: "round", l: "Round trip" },
  { v: "oneway", l: "One way" },
  { v: "multi", l: "Multi-city" },
] as const;

const CABINS = [
  { v: "", l: "Economy" },
  { v: "premium_economy", l: "Premium Economy" },
  { v: "business", l: "Business" },
  { v: "first", l: "First" },
];

function fmt(d: Date): string {
  return d.toISOString().slice(0, 10);
}

export default function SearchWidget() {
  const router = useRouter();
  const [trip, setTrip] = useState<Trip>("round");
  const [from, setFrom] = useState<AirportPick | null>(null);
  const [to, setTo] = useState<AirportPick | null>(null);
  const [depart, setDepart] = useState(() =>
    fmt(new Date(Date.now() + 9 * 864e5)),
  );
  const [ret, setRet] = useState(() => fmt(new Date(Date.now() + 16 * 864e5)));
  const [pax, setPax] = useState<Pax>({ ADT: 1, CHD: 0, INF: 0 });
  const [cabin, setCabin] = useState("");
  const [paxOpen, setPaxOpen] = useState(false);
  const paxBox = useRef<HTMLDivElement>(null);
  const [legs, setLegs] = useState<LegDraft[]>([]);

  const patchLeg = (i: number, patch: Partial<LegDraft>) => {
    setLegs((ls) => {
      const next = ls.map((l, idx) => (idx === i ? { ...l, ...patch } : l));
      // chain: a leg's destination seeds the next leg's origin
      if (patch.to !== undefined && next[i + 1] !== undefined && next[i + 1].from === null) {
        next[i + 1] = { ...next[i + 1], from: patch.to };
      }
      return next;
    });
  };

  useEffect(() => {
    const close = (e: MouseEvent) => {
      if (!paxBox.current?.contains(e.target as Node)) setPaxOpen(false);
    };
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, []);

  const total = pax.ADT + pax.CHD + pax.INF;
  const ready =
    trip === "multi"
      ? legs.length >= 2 && legs.every((l) => l.from && l.to && l.date !== "") && total > 0
      : from !== null && to !== null && total > 0;

  const switchTrip = (t: Trip) => {
    setTrip(t);
    if (t === "multi") {
      // seed the editor from the simple search so nothing is retyped
      setLegs([
        { from, to, date: depart },
        { from: to, to: null, date: ret },
      ]);
    }
  };

  const submit = () => {
    if (!ready) return;
    if (trip === "multi") {
      const q = new URLSearchParams({
        legs: legs.map((l) => `${l.from!.iata}:${l.to!.iata}:${l.date}`).join(","),
        adt: String(pax.ADT),
        chd: String(pax.CHD),
        inf: String(pax.INF),
      });
      if (cabin) q.set("cabin", cabin);
      router.push(`/results/multi?${q}`);
      return;
    }
    if (!from || !to) return;
    const q = new URLSearchParams({
      o: from.iata,
      d: to.iata,
      date: depart,
      adt: String(pax.ADT),
      chd: String(pax.CHD),
      inf: String(pax.INF),
    });
    if (trip === "round") q.set("ret", ret);
    if (cabin) q.set("cabin", cabin);
    router.push(`/results?${q}`);
  };

  const paxLabel = `${total} Traveller${total > 1 ? "s" : ""}`;

  return (
    <div className="relative z-20 mx-auto -mt-16 w-full max-w-6xl rounded-3xl bg-white p-4 shadow-2xl shadow-navy-950/20 sm:p-5 md:-mt-20 md:p-6">
      {/* header — booking tabs + trip type */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <nav
          className="inline-flex max-w-full flex-nowrap overflow-x-auto rounded-full bg-surface p-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
          aria-label="Booking"
        >
          {TABS.map((t) =>
            t.href === null ? (
              <span
                key={t.key}
                aria-current="page"
                className="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full bg-navy-900 px-3.5 py-2 text-sm font-semibold text-white sm:px-4"
              >
                <span aria-hidden>{t.icon}</span>
                {t.label}
              </span>
            ) : (
              <Link
                key={t.key}
                href={t.href}
                className="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full px-3.5 py-2 text-sm font-semibold text-ink-soft transition hover:bg-white hover:text-ink sm:px-4"
              >
                <span aria-hidden>{t.icon}</span>
                {t.label}
              </Link>
            ),
          )}
        </nav>

        <div
          className="inline-flex w-full rounded-full border border-line p-1 sm:w-auto"
          role="radiogroup"
          aria-label="Trip type"
        >
          {TRIPS.map((t) => (
            <button
              key={t.v}
              type="button"
              role="radio"
              aria-checked={trip === t.v}
              onClick={() => switchTrip(t.v)}
              className={`flex-1 whitespace-nowrap rounded-full px-3 py-2 text-[13px] font-semibold transition sm:flex-none sm:px-4 sm:text-sm ${
                trip === t.v
                  ? "bg-navy-900 text-white"
                  : "text-ink-soft hover:bg-surface hover:text-ink"
              }`}
            >
              {t.l}
            </button>
          ))}
        </div>
      </div>

      {trip === "multi" ? (
        /* multi-city leg editor — one card per leg on small screens */
        <div className="mt-5 space-y-3">
          {legs.map((l, i) => (
            <div
              key={i}
              className="rounded-2xl bg-surface/60 p-3 md:bg-transparent md:p-0"
            >
              <div className="mb-2 flex items-center justify-between md:hidden">
                <span className="text-[11px] font-bold uppercase tracking-wider text-ink-soft">
                  Leg {i + 1}
                </span>
                {legs.length > 2 && (
                  <button
                    type="button"
                    onClick={() =>
                      setLegs((ls) => ls.filter((_, idx) => idx !== i))
                    }
                    className="grid size-7 place-items-center rounded-full border border-line text-ink-soft transition hover:border-rose-400 hover:text-rose-600"
                    aria-label={`Remove leg ${i + 1}`}
                  >
                    ✕
                  </button>
                )}
              </div>
              <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2 md:grid-cols-[1.5rem_1fr_1fr_9.5rem_auto] md:items-stretch">
                <span className="hidden self-center text-xs font-bold text-ink-soft md:block">
                  {i + 1}
                </span>
                <AirportField
                  label="From"
                  value={l.from}
                  onChange={(v) => patchLeg(i, { from: v })}
                  placeholder="Juba (JUB)"
                  exclude={l.to?.iata}
                />
                <AirportField
                  label="To"
                  value={l.to}
                  onChange={(v) => patchLeg(i, { to: v })}
                  placeholder="Where to?"
                  exclude={l.from?.iata}
                />
                <label className="field-card">
                  <span className="field-label">Depart</span>
                  <input
                    type="date"
                    value={l.date}
                    min={
                      i === 0
                        ? fmt(new Date())
                        : legs[i - 1]?.date || fmt(new Date())
                    }
                    onChange={(e) => patchLeg(i, { date: e.target.value })}
                    className="bg-transparent text-sm font-semibold text-ink outline-none"
                  />
                </label>
                {legs.length > 2 ? (
                  <button
                    type="button"
                    aria-label={`Remove leg ${i + 1}`}
                    onClick={() =>
                      setLegs((ls) => ls.filter((_, idx) => idx !== i))
                    }
                    className="hidden w-9 shrink-0 place-items-center self-center rounded-full border border-line text-ink-soft transition hover:border-rose-400 hover:text-rose-600 md:grid"
                  >
                    ✕
                  </button>
                ) : (
                  <span className="hidden md:block" />
                )}
              </div>
            </div>
          ))}
          {legs.length < MAX_LEGS && (
            <button
              type="button"
              onClick={() =>
                setLegs((ls) => [
                  ...ls,
                  {
                    from: ls[ls.length - 1]?.to ?? null,
                    to: null,
                    date: ls[ls.length - 1]?.date || depart,
                  },
                ])
              }
              className="rounded-full border border-dashed border-line px-4 py-2 text-xs font-bold text-navy-700 transition hover:border-navy-600 hover:bg-navy-50"
            >
              + Add city
            </button>
          )}
        </div>
      ) : (
        /* simple search — route group, dates, travellers */
        <div className="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
          <div className="relative grid grid-cols-1 gap-3 min-[430px]:grid-cols-2 sm:col-span-2 lg:col-span-5">
            <AirportField
              label="From"
              value={from}
              onChange={setFrom}
              placeholder="Juba (JUB)"
              exclude={to?.iata}
            />
            <button
              type="button"
              aria-label="Swap origin and destination"
              onClick={() => {
                const f = from;
                setFrom(to);
                setTo(f);
              }}
              className="absolute left-1/2 top-1/2 z-10 grid size-8 -translate-x-1/2 -translate-y-1/2 place-items-center rounded-full border border-line bg-white text-ink-soft shadow-md transition hover:border-navy-600 hover:text-navy-700"
            >
              ⇄
            </button>
            <AirportField
              label="To"
              value={to}
              onChange={setTo}
              placeholder="Where to?"
              exclude={from?.iata}
            />
          </div>

          <label className="field-card lg:col-span-2">
            <span className="field-label">Depart</span>
            <input
              type="date"
              value={depart}
              min={fmt(new Date())}
              onChange={(e) => setDepart(e.target.value)}
              className="bg-transparent text-sm font-semibold text-ink outline-none"
            />
          </label>
          {trip === "round" && (
            <label className="field-card lg:col-span-2">
              <span className="field-label">Return</span>
              <input
                type="date"
                value={ret}
                min={depart}
                onChange={(e) => setRet(e.target.value)}
                className="bg-transparent text-sm font-semibold text-ink outline-none"
              />
            </label>
          )}

          <div
            ref={paxBox}
            className={`field-card relative sm:col-span-2 ${
              trip === "round" ? "lg:col-span-3" : "lg:col-span-5"
            }`}
          >
            <span className="field-label">Travellers &amp; cabin</span>
            <button
              type="button"
              onClick={() => setPaxOpen((o) => !o)}
              className="text-left text-sm font-semibold text-ink"
              aria-haspopup="dialog"
            >
              {paxLabel}
              <span className="block text-xs font-normal text-ink-soft">
                {CABINS.find((c) => c.v === cabin)?.l}
              </span>
            </button>
            {paxOpen && (
              <div
                className="absolute inset-x-0 top-[calc(100%+8px)] z-30 rounded-2xl border border-line bg-white p-4 shadow-xl sm:left-auto sm:right-0 sm:w-72"
                role="dialog"
                aria-label="Travellers and cabin"
              >
                {(
                  [
                    ["ADT", "Adults", "12+ yrs", 1],
                    ["CHD", "Children", "2–11 yrs", 0],
                    ["INF", "Infants", "Under 2 · on lap", 0],
                  ] as const
                ).map(([k, label, sub, min]) => (
                  <div
                    key={k}
                    className="flex items-center justify-between py-1.5"
                  >
                    <div>
                      <div className="text-sm font-semibold text-ink">
                        {label}
                      </div>
                      <div className="text-xs text-ink-soft">{sub}</div>
                    </div>
                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        aria-label={`Decrease ${label}`}
                        disabled={pax[k] <= min}
                        onClick={() =>
                          setPax((p) => ({
                            ...p,
                            [k]: Math.max(min, p[k] - 1),
                          }))
                        }
                        className="grid size-7 place-items-center rounded-full border border-line text-ink-soft disabled:opacity-30"
                      >
                        −
                      </button>
                      <span className="w-5 text-center text-sm font-bold">
                        {pax[k]}
                      </span>
                      <button
                        type="button"
                        aria-label={`Increase ${label}`}
                        disabled={
                          total >= 9 || (k === "INF" && pax.INF >= pax.ADT)
                        }
                        onClick={() =>
                          setPax((p) => ({ ...p, [k]: Math.min(9, p[k] + 1) }))
                        }
                        className="grid size-7 place-items-center rounded-full border border-line text-ink-soft disabled:opacity-30"
                      >
                        +
                      </button>
                    </div>
                  </div>
                ))}
                <select
                  value={cabin}
                  onChange={(e) => setCabin(e.target.value)}
                  className="mt-2 w-full rounded-lg border border-line px-3 py-2 text-sm font-semibold"
                  aria-label="Cabin"
                >
                  {CABINS.map((c) => (
                    <option key={c.v} value={c.v}>
                      {c.l}
                    </option>
                  ))}
                </select>
                <p className="mt-2 text-[11px] text-ink-soft">
                  Max 9 travellers · infants on lap, ≤1 per adult
                </p>
              </div>
            )}
          </div>
        </div>
      )}

      <button
        type="button"
        onClick={submit}
        disabled={!ready}
        className="mt-4 flex w-full items-center justify-center gap-2 rounded-2xl bg-navy-900 py-3.5 text-sm font-bold text-white shadow-lg shadow-navy-900/25 transition hover:bg-navy-800 disabled:opacity-40"
      >
        Search flights
        <span aria-hidden>→</span>
      </button>
    </div>
  );
}
