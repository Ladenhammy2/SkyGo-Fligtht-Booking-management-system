import type { Metadata } from "next";

export const metadata: Metadata = { title: "Manage booking" };

export default function ManagePage() {
  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-md px-5 pb-24">
        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
          Your trip
        </p>
        <h1 className="mt-2 font-display text-5xl font-black text-ink">
          Manage booking
        </h1>
        <p className="mt-3 text-ink-soft">
          Enter your booking reference and surname to view, change or check in.
        </p>
        <form className="mt-8 space-y-4 rounded-2xl border border-line bg-white p-6 shadow-sm">
          <label className="field-card">
            <span className="field-label">Booking reference</span>
            <input
              placeholder="e.g. KX7Q2P"
              maxLength={6}
              required
              className="bg-transparent text-base font-bold uppercase tracking-widest outline-none"
            />
          </label>
          <label className="field-card">
            <span className="field-label">Surname</span>
            <input
              placeholder="As on your ticket"
              required
              className="bg-transparent text-base font-semibold outline-none"
            />
          </label>
          <button
            type="button"
            className="w-full rounded-xl bg-navy-900 py-3 text-sm font-bold text-white"
            title="Booking lookup arrives in Phase 10"
          >
            Find my booking
          </button>
          <p className="text-center text-xs text-ink-soft">
            Booking lookup opens when the booking engine ships.
          </p>
        </form>
      </div>
    </main>
  );
}
