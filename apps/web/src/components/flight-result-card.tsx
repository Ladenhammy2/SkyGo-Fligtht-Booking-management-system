"use client";

import {
  localTime,
  money,
  type ClassOffer,
  type SearchLeg,
} from "@/lib/api";
import { useState } from "react";

type Props = {
  leg: SearchLeg;
  selected: number | null; // booking class id selected
  onSelect: (classId: number) => void;
};

function dur(min: number | null): string {
  if (min === null) return "—";
  const h = Math.floor(min / 60);
  return `${h}h ${min % 60}m`;
}

function ruleBadge(o: ClassOffer): string[] {
  const r = o.booking_class.rules ?? {};
  const b: string[] = [];
  b.push(
    r.baggage_pieces
      ? `${r.baggage_pieces}×${r.baggage_weight_kg ?? 23}kg`
      : "No bags",
  );
  b.push(r.seat_selection === "free" ? "Seat incl." : "Seat paid");
  b.push(
    r.refundable ? "Refundable" : `Change ${r.change_fee_minor ? "fee" : "—"}`,
  );
  if (r.priority_boarding) b.push("Priority");
  if (r.mileage_pct) b.push(`${r.mileage_pct}% miles`);
  return b;
}

export default function FlightResultCard({ leg, selected, onSelect }: Props) {
  const [open, setOpen] = useState(false);
  const f = leg.flight;

  return (
    <article className="overflow-hidden rounded-2xl border border-line bg-white shadow-sm transition hover:shadow-md">
      {/* leg row */}
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        className="flex w-full items-center gap-4 px-5 py-4 text-left"
        aria-expanded={open}
      >
        <div
          className="grid size-11 shrink-0 place-items-center rounded-xl bg-navy-50 text-sm font-black text-navy-800"
          aria-hidden
        >
          ✈
        </div>
        <div className="flex flex-1 items-center gap-3">
          <div className="text-center">
            <div className="text-lg font-black text-ink">
              {localTime(f.dep_at_utc, f.origin.timezone)}
            </div>
            <div className="text-xs font-semibold text-ink-soft">
              {f.origin.iata}
            </div>
          </div>
          <div className="relative flex-1 px-2">
            <div className="border-t-2 border-dashed border-line" />
            <span className="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 bg-white px-2 text-[11px] font-semibold text-ink-soft">
              {dur(f.duration_minutes)} · Direct
            </span>
          </div>
          <div className="text-center">
            <div className="text-lg font-black text-ink">
              {localTime(f.arr_at_utc, f.destination.timezone)}
            </div>
            <div className="text-xs font-semibold text-ink-soft">
              {f.destination.iata}
            </div>
          </div>
        </div>
        <div className="hidden w-28 text-right sm:block">
          <div className="text-xs text-ink-soft">{f.flight_number}</div>
          <div className="text-xs text-ink-soft">{f.aircraft_type}</div>
          {leg.availability.sellable <= 9 && (
            <div className="mt-1 text-[11px] font-bold text-red-600">
              {leg.availability.sellable} left
            </div>
          )}
        </div>
        <span
          className={`text-ink-soft transition ${open ? "rotate-180" : ""}`}
          aria-hidden
        >
          ▾
        </span>
      </button>

      {/* booking-class fare offers */}
      <div className="grid gap-px border-t border-line bg-line sm:grid-cols-2 lg:grid-cols-3">
        {leg.offers.map((o) => {
          const active = selected === o.booking_class.id;
          return (
            <div
              key={o.booking_class.id}
              className={`bg-white p-4 ${active ? "ring-2 ring-inset ring-navy-700" : ""}`}
            >
              <div className="flex items-baseline justify-between">
                <span className="text-sm font-bold text-ink">
                  {o.booking_class.name}
                </span>
                <span className="rounded bg-navy-50 px-1.5 py-0.5 text-[10px] font-bold uppercase text-navy-700">
                  {o.booking_class.code}
                </span>
              </div>
              <div className="mt-1 text-xl font-black text-navy-900">
                {money(o.total_minor, o.currency_code)}
              </div>
              <div className="mb-3 text-[11px] text-ink-soft">
                total for all travellers
              </div>
              <ul className="mb-3 flex flex-wrap gap-1.5">
                {ruleBadge(o).map((b) => (
                  <li
                    key={b}
                    className="rounded-full bg-surface px-2 py-0.5 text-[10px] font-semibold text-ink-soft"
                  >
                    {b}
                  </li>
                ))}
              </ul>
              <button
                type="button"
                onClick={() => onSelect(o.booking_class.id)}
                className={`w-full rounded-xl py-2 text-sm font-bold transition ${
                  active
                    ? "bg-gold-500 text-navy-950"
                    : "bg-navy-900 text-white hover:bg-navy-800"
                }`}
              >
                {active ? "Selected ✓" : "Select"}
              </button>
            </div>
          );
        })}
      </div>

      {/* expandable leg detail */}
      {open && (
        <div className="border-t border-line bg-navy-50/50 px-5 py-4 text-xs text-ink-soft">
          <div className="flex flex-wrap gap-x-8 gap-y-1">
            <span>
              <strong className="text-ink">{f.flight_number}</strong> operated
              by SkyGo
            </span>
            <span>Aircraft {f.aircraft_type ?? "—"}</span>
            <span>
              Departs {new Date(f.dep_at_utc).toUTCString().slice(0, 22)} UTC
            </span>
            <span>
              Arrives {new Date(f.arr_at_utc).toUTCString().slice(0, 22)} UTC
            </span>
            <span>Times shown local to each airport</span>
          </div>
        </div>
      )}
    </article>
  );
}
