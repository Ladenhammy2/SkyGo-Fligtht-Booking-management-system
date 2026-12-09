"use client";

import type { AirportPick, Pax } from "@/lib/api";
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
  { key: "flights", label: "Flights", icon: "✈" },
  { key: "manage", label: "Manage", icon: "▤" },
  { key: "checkin", label: "Check-in", icon: "✓" },
  { key: "status", label: "Status", icon: "◷" },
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
  const [tab, setTab] = useState<(typeof TABS)[number]["key"]>("flights");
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
    <div className="relative z-20 mx-auto -mt-16 w-full max-w-6xl rounded-3xl bg-white p-5 shadow-2xl shadow-navy-950/20 md:-mt-20 md:p-6">
      {/* tabs */}
      <div className="flex items-center gap-1 border-b border-line pb-3">
        {TABS.map((t) => (
          <button
            key={t.key}
            type="button"
            onClick={() => {
              setTab(t.key);
              if (t.key === "manage") router.push("/manage");
              if (t.key === "checkin") router.push("/checkin");
              if (t.key === "status") router.push("/status");
            }}
            className={`rounded-full px-4 py-2 text-sm font-semibold transition ${
              tab === t.key
                ? "bg-navy-900 text-white"
                : "text-ink-soft hover:bg-navy-50 hover:text-ink"
            }`}
          >
            <span className="mr-1.5" aria-hidden>
              {t.icon}
            </span>
            {t.label}
          </button>
        ))}
        <div className="ml-auto hidden md:block">
          <select
            value={trip}
            onChange={(e) => switchTrip(e.target.value as Trip)}
            className="rounded-full border border-line bg-white px-4 py-2 text-sm font-semibold text-navy-800"
            aria-label="Trip type"
          >
            <option value="round">Round Trip</option>
            <option value="oneway">One Way</option>
            <option value="multi">Multi-city</option>
          </select>
        </div>
      </div>

      {/* multi-city leg editor */}
      {trip === "multi" && (
        <div className="mt-4 space-y-2">
          {legs.map((l, i) => (
            <div key={i} className="flex flex-col gap-2 lg:flex-row lg:items-stretch">
              <span className="hidden w-6 self-center text-xs font-bold text-ink-soft lg:block">
                {i + 1}
              </span>
              <div className="flex flex-1 items-stretch gap-2">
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
              </div>
              <label className="field-card lg:w-36">
                <span className="field-label">Depart</span>
                <input
                  type="date"
                  value={l.date}
                  min={i === 0 ? fmt(new Date()) : (legs[i - 1]?.date || fmt(new Date()))}
                  onChange={(e) => patchLeg(i, { date: e.target.value })}
                  className="bg-transparent text-sm font-semibold text-ink outline-none"
                />
              </label>
              {legs.length > 2 && (
                <button
                  type="button"
                  aria-label={`Remove leg ${i + 1}`}
                  onClick={() => setLegs((ls) => ls.filter((_, idx) => idx !== i))}
                  className="grid w-9 shrink-0 place-items-center self-center rounded-full border border-line text-ink-soft transition hover:border-rose-400 hover:text-rose-600"
                >
                  ✕
                </button>
              )}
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
      )}

      {/* fields */}
      <div className="mt-4 flex flex-col gap-3 lg:flex-row lg:items-stretch">
        <div className={`flex-1 items-stretch gap-2 ${trip === "multi" ? "hidden" : "flex"}`}>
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
            className="grid w-9 shrink-0 place-items-center self-center rounded-full border border-line text-ink-soft transition hover:border-navy-600 hover:text-navy-700"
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

        <div className="flex gap-3">
          {trip !== "multi" && (
          <label className="field-card flex-1 lg:w-36">
            <span className="field-label">Depart</span>
            <input
              type="date"
              value={depart}
              min={fmt(new Date())}
              onChange={(e) => setDepart(e.target.value)}
              className="bg-transparent text-sm font-semibold text-ink outline-none"
            />
          </label>
          )}
          {trip === "round" && (
            <label className="field-card flex-1 lg:w-36">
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

          <div ref={paxBox} className="field-card relative flex-1 lg:w-44">
            <span className="field-label">Travellers</span>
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
                className="absolute right-0 top-[calc(100%+8px)] z-30 w-64 rounded-2xl border border-line bg-white p-4 shadow-xl"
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
                        disabled={pax[k] <= min || (k === "INF" && false)}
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

          <button
            type="button"
            onClick={submit}
            disabled={!ready}
            className="flex items-center justify-center gap-2 rounded-2xl bg-navy-900 px-7 text-sm font-bold text-white shadow-lg shadow-navy-900/30 transition hover:bg-navy-800 disabled:opacity-40 lg:self-stretch"
          >
            Search Flights
            <span aria-hidden>→</span>
          </button>
        </div>
      </div>

      <div className="mt-3 flex gap-3 md:hidden">
        <select
          value={trip}
          onChange={(e) => switchTrip(e.target.value as Trip)}
          className="w-full rounded-full border border-line bg-white px-4 py-2 text-sm font-semibold text-navy-800"
          aria-label="Trip type"
        >
          <option value="round">Round Trip</option>
          <option value="oneway">One Way</option>
          <option value="multi">Multi-city</option>
        </select>
      </div>
    </div>
  );
}
