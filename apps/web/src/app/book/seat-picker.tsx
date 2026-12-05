"use client";

import type { SeatMap, SeatMapSeat } from "@/lib/api";
import { money } from "@/lib/api";

/**
 * Seat grid per leg — rows × columns from the seat map, aisle cells collapse,
 * held/taken seats disabled. Paid seats show their fee; free-rule seats don't.
 */
export function SeatPicker({
  map,
  value,
  onChange,
  currency,
}: {
  map: SeatMap;
  value: number[];
  onChange: (ids: number[]) => void;
  currency: string;
}) {
  if (map.seat_rule === "none") {
    return (
      <p className="rounded-xl bg-surface px-4 py-3 text-sm text-ink-soft">
        Seat selection is not offered on this fare — seats are assigned at
        check-in.
      </p>
    );
  }

  const rows = new Map<number, SeatMapSeat[]>();
  for (const s of map.seats) {
    const r = rows.get(s.row) ?? [];
    r.push(s);
    rows.set(s.row, r);
  }
  const maxCol = Math.max(...map.seats.map((s) => s.column), 0);

  const toggle = (s: SeatMapSeat) => {
    if (s.kind !== "seat" || (s.status !== "available" && !value.includes(s.id))) return;
    if (value.includes(s.id)) {
      onChange(value.filter((id) => id !== s.id));
    } else if (value.length < map.seat_qty) {
      onChange([...value, s.id]);
    } else {
      onChange([...value.slice(1), s.id]); // rotate: drop oldest pick
    }
  };

  return (
    <div>
      <div className="mb-3 flex flex-wrap items-center gap-4 text-xs text-ink-soft">
        <Legend sw="bg-white border-line" label="Available" />
        <Legend sw="bg-navy-700 border-navy-700" label="Selected" />
        <Legend sw="bg-line border-line opacity-50" label="Taken" />
        {map.seat_rule === "paid" && (
          <span className="ml-auto font-semibold text-ink">
            Fare rule: paid seats — fees show per seat
          </span>
        )}
        {map.seat_rule === "free" && (
          <span className="ml-auto font-semibold text-emerald-700">
            Seat selection is free on this fare
          </span>
        )}
      </div>

      <div
        className="inline-block rounded-2xl border border-line bg-white p-4"
        role="group"
        aria-label="Seat map"
      >
        {[...rows.entries()].map(([row, cells]) => (
          <div key={row} className="flex items-center gap-1.5 py-0.5">
            <span className="w-6 text-right text-[10px] font-bold text-ink-soft">
              {row}
            </span>
            {Array.from({ length: maxCol }, (_, i) => {
              const s = cells.find((c) => c.column === i + 1);
              if (!s || s.kind !== "seat") {
                return <span key={i} className="size-9" />; // aisle / gap
              }
              const selected = value.includes(s.id);
              const taken = s.status !== "available" && !selected;
              return (
                <button
                  key={s.id}
                  type="button"
                  disabled={taken}
                  onClick={() => toggle(s)}
                  title={
                    s.number +
                    (s.price_minor ? ` — ${money(s.price_minor, currency)}` : "") +
                    (s.is_exit ? " (exit row)" : "")
                  }
                  className={[
                    "size-9 rounded-lg border text-[11px] font-bold transition",
                    selected
                      ? "border-navy-700 bg-navy-700 text-white"
                      : taken
                        ? "cursor-not-allowed border-line bg-line text-ink-soft opacity-40"
                        : "border-line bg-white text-ink hover:border-navy-600",
                    s.is_exit ? "ring-1 ring-gold-400" : "",
                  ].join(" ")}
                >
                  {s.letter}
                </button>
              );
            })}
            {cells.some((c) => c.kind === "seat" && c.is_exit) && (
              <span className="ml-1 text-[10px] font-bold uppercase text-gold-500">
                exit
              </span>
            )}
          </div>
        ))}
      </div>

      <p className="mt-2 text-xs text-ink-soft">
        Pick {map.seat_qty} seat{map.seat_qty === 1 ? "" : "s"}
        {value.length > 0 && (
          <>
            {" — "}
            <span className="font-bold text-ink">
              {value
                .map((id) => map.seats.find((s) => s.id === id)?.number)
                .filter(Boolean)
                .join(", ")}
            </span>
          </>
        )}
      </p>
    </div>
  );
}

function Legend({ sw, label }: { sw: string; label: string }) {
  return (
    <span className="flex items-center gap-1.5">
      <span className={`inline-block size-4 rounded border ${sw}`} />
      {label}
    </span>
  );
}
