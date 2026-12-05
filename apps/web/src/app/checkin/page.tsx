import type { Metadata } from "next";

export const metadata: Metadata = { title: "Online check-in" };

export default function CheckinPage() {
  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-md px-5 pb-24 text-center">
        <div
          className="mx-auto grid size-16 place-items-center rounded-2xl bg-gold-100 text-2xl"
          aria-hidden
        >
          ✓
        </div>
        <h1 className="mt-5 font-display text-4xl font-black text-ink">
          Online check-in
        </h1>
        <p className="mt-3 text-ink-soft">
          Check-in opens 24 hours before departure. It goes live with the
          departure-control release — for now, manage your trip at the airport
          desk or via Manage booking.
        </p>
        <a
          href="/manage"
          className="mt-6 inline-block rounded-xl bg-navy-900 px-6 py-3 text-sm font-bold text-white"
        >
          Manage booking →
        </a>
      </div>
    </main>
  );
}
