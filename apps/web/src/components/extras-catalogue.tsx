"use client";

import { useMemo, useState } from "react";
import type {
  AncillaryItem,
  Booking,
  BookingAncillary,
  Extra,
} from "@/lib/api";
import { money } from "@/lib/api";

/** option identity: product + its segment/pax scope */
const key = (x: Extra, segId?: number, paxId?: number) =>
  `${x.id}:${segId ?? 0}:${paxId ?? 0}`;

/** Section labels per category — bundle categories share "Getting around". */
const CATEGORY_LABELS: Record<string, string> = {
  baggage: "Bags",
  seat_fee: "Seats",
  meal: "On board",
  priority: "Priority",
  lounge: "Lounge",
  sports: "Sports equipment",
  assistance: "Assistance",
  hotel: "Stay",
  transfer: "Getting around",
  car: "Getting around",
  other: "More extras",
};

function optionLabel(
  x: Extra,
  booking: Booking,
  segId?: number,
  paxId?: number,
): string {
  const seg = segId !== undefined
    ? booking.segments.find((s) => s.id === segId)
    : undefined;
  const pax = paxId !== undefined
    ? booking.passengers.find((p) => p.id === paxId)
    : undefined;
  const parts: string[] = [];
  if (pax) parts.push(`${pax.first_name} ${pax.last_name}`.trim() || `Pax ${pax.seq}`);
  if (seg) {
    parts.push(
      `${seg.flight.flight_number} ${seg.flight.route.origin.iata_code}→${seg.flight.route.destination.iata_code}`,
    );
  }
  if (parts.length === 0) {
    return x.per === "booking" ? "Whole booking" : "Each";
  }
  return parts.join(" · ");
}

export default function ExtrasCatalogue({
  extras,
  booking,
  currency,
  existing = [],
  onChange,
}: {
  extras: Extra[];
  booking: Booking;
  currency: string;
  /** previously purchased lines — prefill counters (checkout only) */
  existing?: BookingAncillary[];
  onChange: (items: AncillaryItem[], addedMinor: number) => void;
}) {
  const [qty, setQty] = useState<Record<string, number>>(() => {
    const q: Record<string, number> = {};
    for (const a of existing) {
      if (a.meta?.seat) continue;
      const x = extras.find((e) => e.id === a.ancillary_id);
      if (!x) continue;
      q[key(x, a.booking_segment_id ?? undefined, a.booking_passenger_id ?? undefined)] =
        (q[key(x, a.booking_segment_id ?? undefined, a.booking_passenger_id ?? undefined)] ?? 0) + a.qty;
    }
    return q;
  });

  const emit = (next: Record<string, number>) => {
    setQty(next);
    const items: AncillaryItem[] = [];
    let added = 0;
    for (const x of extras) {
      for (const o of x.options) {
        const q = next[key(x, o.booking_segment_id, o.booking_passenger_id)] ?? 0;
        if (q <= 0) continue;
        items.push({
          ancillary_id: x.id,
          qty: q,
          booking_segment_id: o.booking_segment_id,
          booking_passenger_id: o.booking_passenger_id,
        });
        added += q * o.unit_minor;
      }
    }
    onChange(items, added);
  };

  const totalQty = useMemo(
    () => Object.values(qty).reduce((a, b) => a + b, 0),
    [qty],
  );

  // group by display label, preserving the catalogue's category ordering
  const groups = useMemo(() => {
    const g = new Map<string, Extra[]>();
    for (const x of extras) {
      const label = CATEGORY_LABELS[x.category] ?? "More extras";
      g.set(label, [...(g.get(label) ?? []), x]);
    }
    return [...g.entries()];
  }, [extras]);

  return (
    <div className="space-y-6">
      {extras.length === 0 && (
        <p className="text-sm text-ink-soft">No extras on this route.</p>
      )}
      {groups.map(([groupLabel, items]) => (
        <div key={groupLabel} className="space-y-3">
          {groups.length > 1 && (
            <h4 className="text-xs font-bold uppercase tracking-widest text-ink-soft">
              {groupLabel}
            </h4>
          )}
          {items.map((x) => {
        const rows = x.options.filter(
          (o) => o.available || (qty[key(x, o.booking_segment_id, o.booking_passenger_id)] ?? 0) > 0,
        );
        if (rows.length === 0) {
          return (
            <div key={x.id} className="rounded-xl border border-line px-4 py-3 opacity-60">
              <div className="text-sm font-bold text-ink">{x.name}</div>
              <div className="text-xs text-ink-soft">Sales window closed.</div>
            </div>
          );
        }
        const maxQty =
          x.per === "booking"
            ? (x.limits.booking ?? 9)
            : x.per === "passenger"
              ? (x.limits.pax ?? 9)
              : x.per === "segment"
                ? (x.limits.segment ?? 9)
                : Math.min(x.limits.pax ?? 9, x.limits.segment ?? 9);
        return (
          <div key={x.id} className="rounded-xl border border-line px-4 py-3">
            <div className="flex items-baseline justify-between gap-3">
              <div className="text-sm font-bold text-ink">{x.name}</div>
              {!x.refundable && (
                <span className="text-[10px] font-bold uppercase tracking-wide text-ink-soft">
                  non-refundable
                </span>
              )}
            </div>
            {x.description && (
              <div className="mt-0.5 text-xs text-ink-soft">{x.description}</div>
            )}
            <div className="mt-2 space-y-1.5">
              {x.options.map((o) => {
                const k = key(x, o.booking_segment_id, o.booking_passenger_id);
                const q = qty[k] ?? 0;
                const label = optionLabel(x, booking, o.booking_segment_id, o.booking_passenger_id);
                return (
                  <div key={k} className="flex items-center justify-between gap-3">
                    <div className="min-w-0">
                      <div className="truncate text-xs font-semibold text-ink">{label}</div>
                      <div className="text-xs font-bold text-navy-700">
                        {!o.available
                          ? "Window closed"
                          : o.unit_minor === 0
                            ? x.priced
                              ? "Included"
                              : "Free"
                            : `${money(o.unit_minor, currency)}${x.per === "pax_segment" || x.per === "segment" ? " / flight" : ""}`}
                      </div>
                    </div>
                    {o.available && (
                      <div className="flex items-center gap-2">
                        <button
                          type="button"
                          aria-label={`Remove ${x.name}`}
                          disabled={q === 0}
                          onClick={() => emit({ ...qty, [k]: Math.max(0, q - 1) })}
                          className="grid size-7 place-items-center rounded-lg border border-line text-base font-bold text-ink disabled:opacity-30"
                        >
                          −
                        </button>
                        <span className="w-5 text-center text-sm font-bold">{q}</span>
                        <button
                          type="button"
                          aria-label={`Add ${x.name}`}
                          disabled={q >= maxQty}
                          onClick={() => emit({ ...qty, [k]: q + 1 })}
                          className="grid size-7 place-items-center rounded-lg border border-line text-base font-bold text-ink disabled:opacity-30"
                        >
                          +
                        </button>
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
          </div>
        );
          })}
        </div>
      ))}
      {totalQty > 0 && (
        <p className="text-right text-xs font-semibold text-ink-soft">
          {totalQty} item{totalQty === 1 ? "" : "s"} selected
        </p>
      )}
    </div>
  );
}
