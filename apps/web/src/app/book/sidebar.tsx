import type { Booking } from "@/lib/api";
import { localTime, money } from "@/lib/api";

/** right-hand column — itinerary + running price + countdown (persists across steps) */
export function CheckoutSidebar({
  booking,
  secondsLeft,
}: {
  booking: Booking;
  secondsLeft: number;
}) {
  const extras = booking.ancillaries.filter((a) => !a.meta?.seat);
  const seatFees = booking.ancillaries.filter((a) => a.meta?.seat);
  const fareTotal = booking.segments.reduce((s, x) => s + x.fare_minor, 0);
  const mm = String(Math.floor(secondsLeft / 60)).padStart(2, "0");
  const ss = String(secondsLeft % 60).padStart(2, "0");
  const urgency =
    secondsLeft <= 0 ? "text-red-600" : secondsLeft < 120 ? "text-amber-600" : "text-navy-700";

  return (
    <aside className="space-y-4 lg:sticky lg:top-24">
      {booking.status === "held" && secondsLeft > 0 && (
        <div className="rounded-2xl border border-gold-400 bg-gold-100 px-4 py-3 text-sm">
          <span className="font-bold text-ink">Seats held — </span>
          <span className={`font-mono font-bold tabular-nums ${urgency}`}>
            {mm}:{ss}
          </span>
          <span className="text-ink-soft"> left to pay</span>
        </div>
      )}
      {booking.status === "payment_pending" && (
        <div className="rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-800">
          Awaiting payment settlement
        </div>
      )}

      <div className="rounded-2xl border border-line bg-white p-5 shadow-sm">
        <div className="flex items-center justify-between">
          <h3 className="font-display text-lg font-bold text-ink">Your trip</h3>
          <span className="rounded-lg bg-navy-50 px-2 py-1 font-mono text-xs font-bold tracking-widest text-navy-700">
            {booking.pnr}
          </span>
        </div>

        {booking.segments.map((seg) => {
          const o = seg.flight.route.origin;
          const d = seg.flight.route.destination;
          return (
            <div key={seg.id} className="mt-4 rounded-xl bg-surface p-4">
              <div className="flex items-baseline justify-between text-xs font-semibold uppercase tracking-wider text-ink-soft">
                <span>{seg.leg === 0 ? "Outbound" : "Return"}</span>
                <span>{seg.fare_family?.name}</span>
              </div>
              <div className="mt-2 flex items-center justify-between">
                <div>
                  <div className="text-xl font-black text-ink">
                    {localTime(seg.flight.dep_at_utc, o.timezone)}
                  </div>
                  <div className="text-sm font-bold text-ink">{o.iata_code}</div>
                  <div className="text-xs text-ink-soft">{o.municipality}</div>
                </div>
                <div className="flex-1 px-3 text-center">
                  <div className="text-[10px] font-bold uppercase tracking-wider text-ink-soft">
                    {seg.flight.flight_number}
                  </div>
                  <div className="my-1 h-px bg-line" />
                  <div className="text-xs text-ink-soft">{seg.flight.flight_date}</div>
                </div>
                <div className="text-right">
                  <div className="text-xl font-black text-ink">
                    {localTime(seg.flight.arr_at_utc, d.timezone)}
                  </div>
                  <div className="text-sm font-bold text-ink">{d.iata_code}</div>
                  <div className="text-xs text-ink-soft">{d.municipality}</div>
                </div>
              </div>
              {seg.hold && seg.hold.seats.length > 0 && (
                <div className="mt-3 border-t border-line pt-2 text-xs text-ink-soft">
                  Seats:{" "}
                  <span className="font-bold text-ink">
                    {seg.hold.seats.map((s) => s.number).join(", ")}
                  </span>
                </div>
              )}
            </div>
          );
        })}

        <div className="mt-4 space-y-1.5 border-t border-line pt-4 text-sm">
          <Row label={`Fare × ${booking.pax.ADT + booking.pax.CHD + booking.pax.INF} traveller(s)`}>
            {money(fareTotal, booking.currency_code)}
          </Row>
          {seatFees.map((a) => (
            <Row key={a.id} label={`Seat ${a.meta?.seat ?? ""}`}>
              {money(a.total_minor, booking.currency_code)}
            </Row>
          ))}
          {extras.map((a) => (
            <Row key={a.id} label={`${a.name ?? a.code} × ${a.qty}`}>
              {money(a.total_minor, booking.currency_code)}
            </Row>
          ))}
          <div className="mt-3 flex items-baseline justify-between border-t border-line pt-3">
            <span className="text-sm font-bold text-ink">Total</span>
            <span className="font-display text-2xl font-black text-navy-900">
              {money(booking.total_minor, booking.currency_code)}
            </span>
          </div>
        </div>
      </div>

      <p className="px-1 text-xs leading-relaxed text-ink-soft">
        Free cancellation while in draft. Prices include taxes and fees in{" "}
        {booking.currency_code}.
      </p>
    </aside>
  );
}

function Row({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div className="flex items-baseline justify-between">
      <span className="text-ink-soft">{label}</span>
      <span className="font-semibold text-ink">{children}</span>
    </div>
  );
}
