"use client";

import { Suspense, useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { manageLookup, localTime, type Booking } from "@/lib/api";
import CheckinSection from "@/components/checkin-section";

export default function CheckinClient() {
  return (
    <Suspense>
      <Checkin />
    </Suspense>
  );
}

function Checkin() {
  const params = useSearchParams();
  const [pnr, setPnr] = useState(params.get("pnr") ?? "");
  const [surname, setSurname] = useState(params.get("surname") ?? "");
  const [booking, setBooking] = useState<Booking | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const confirmed =
    booking?.status === "confirmed" || booking?.status === "payment_pending";

  const lookup = async () => {
    setBusy(true);
    setErr(null);
    try {
      setBooking(await manageLookup(pnr.trim().toUpperCase(), surname.trim()));
    } catch (e) {
      setErr(e instanceof Error ? e.message : "Something went wrong.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-3xl px-5 pb-24">
        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
          Departure control
        </p>
        <h1 className="mt-2 font-display text-5xl font-black text-ink">
          Online check-in
        </h1>
        <p className="mt-3 max-w-lg text-ink-soft">
          Check-in opens 24 hours before departure and closes shortly before
          the flight. Pick your seat and get your boarding pass — no desk
          needed.
        </p>

        {!booking && (
          <form
            className="mt-8 space-y-4 rounded-2xl border border-line bg-white p-6 shadow-sm"
            onSubmit={(e) => {
              e.preventDefault();
              void lookup();
            }}
          >
            <div className="grid gap-4 sm:grid-cols-2">
              <label className="field-card">
                <span className="field-label">Booking reference</span>
                <input
                  value={pnr}
                  onChange={(e) => {
                    setPnr(e.target.value.toUpperCase());
                  }}
                  placeholder="e.g. KX7Q2P"
                  maxLength={6}
                  required
                  className="bg-transparent text-base font-bold uppercase tracking-widest outline-none"
                />
              </label>
              <label className="field-card">
                <span className="field-label">Surname</span>
                <input
                  value={surname}
                  onChange={(e) => {
                    setSurname(e.target.value);
                  }}
                  placeholder="As on your ticket"
                  required
                  className="bg-transparent text-base font-semibold outline-none"
                />
              </label>
            </div>
            <button
              type="submit"
              disabled={busy}
              className="w-full rounded-xl bg-navy-900 py-3 text-sm font-bold text-white transition hover:bg-navy-800 disabled:opacity-60"
            >
              {busy ? "Checking…" : "Continue to check-in"}
            </button>
            {err && (
              <p className="text-sm font-semibold text-rose-600">{err}</p>
            )}
            <p className="text-xs text-ink-soft">
              Signed in? Your trips are listed under{" "}
              <Link
                href="/account"
                className="font-bold text-navy-700 hover:underline"
              >
                Account →
              </Link>
            </p>
          </form>
        )}

        {booking && (
          <div className="mt-8 space-y-5">
            <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-line bg-white p-6 shadow-sm">
              <div className="mr-auto">
                <p className="font-mono text-2xl font-black tracking-widest text-navy-900">
                  {booking.pnr}
                </p>
                <p className="text-sm text-ink-soft">
                  {booking.contact_email}
                </p>
              </div>
              <span
                className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${
                  booking.status === "confirmed"
                    ? "bg-emerald-100 text-emerald-700"
                    : booking.status === "cancelled"
                      ? "bg-rose-100 text-rose-700"
                      : "bg-gold-100 text-gold-700"
                }`}
              >
                {booking.status.replaceAll("_", " ")}
              </span>
            </div>

            {err && (
              <p className="rounded-xl bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">
                {err}
              </p>
            )}

            {!confirmed && (
              <div className="rounded-2xl border border-amber-200 bg-amber-50 p-5">
                <p className="text-sm font-bold text-amber-900">
                  This booking isn&apos;t ready for check-in
                  {booking.status === "cancelled"
                    ? " — it has been cancelled."
                    : " — payment must be completed first."}
                </p>
                <Link
                  href={`/manage?pnr=${encodeURIComponent(booking.pnr)}&surname=${encodeURIComponent(surname)}`}
                  className="mt-3 inline-block rounded-lg bg-amber-600 px-4 py-2 text-sm font-bold text-white"
                >
                  Open in Manage booking →
                </Link>
              </div>
            )}

            {/* itinerary context */}
            {confirmed && (
              <section className="rounded-2xl border border-line bg-white p-6 shadow-sm">
                <h2 className="text-lg font-black text-ink">Your flights</h2>
                <div className="mt-3 space-y-2">
                  {booking.segments.map((s) => (
                    <div
                      key={s.id}
                      className="flex flex-wrap items-center gap-2 rounded-xl border border-line p-3"
                    >
                      <p className="font-black text-navy-900">
                        {s.flight.route.origin.iata_code} →{" "}
                        {s.flight.route.destination.iata_code}
                      </p>
                      <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-bold text-slate-700">
                        {s.flight.flight_number}
                      </span>
                      <p className="ml-auto text-sm font-semibold text-ink-soft">
                        {s.flight.flight_date} ·{" "}
                        {localTime(
                          s.flight.dep_at_utc,
                          s.flight.route.origin.timezone,
                        )}
                      </p>
                    </div>
                  ))}
                </div>
              </section>
            )}

            {confirmed && <CheckinSection pnr={booking.pnr} token={booking.access_token} />}

            <p className="text-sm text-ink-soft">
              Seats, extras, changes or refunds?{" "}
              <Link
                href={`/manage?pnr=${encodeURIComponent(booking.pnr)}&surname=${encodeURIComponent(surname)}`}
                className="font-bold text-navy-700 hover:underline"
              >
                Manage booking →
              </Link>
            </p>
          </div>
        )}
      </div>
    </main>
  );
}
