import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

export const metadata: Metadata = { title: "Book" };

export default function BookPage({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-md px-5 pb-24 text-center">
        <div
          className="mx-auto grid size-16 place-items-center rounded-2xl bg-gold-100 text-2xl"
          aria-hidden
        >
          ✈
        </div>
        <h1 className="mt-5 font-display text-4xl font-black text-ink">
          Almost there
        </h1>
        <p className="mt-3 text-ink-soft">
          Your fare is held in the URL below — SkyGo checkout opens with the
          booking engine release.
        </p>
        <Suspense>
          <Selection searchParams={searchParams} />
        </Suspense>
        <Link
          href="/"
          className="mt-6 inline-block rounded-xl bg-navy-900 px-6 py-3 text-sm font-bold text-white"
        >
          ← New search
        </Link>
      </div>
    </main>
  );
}

async function Selection({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const sp = await searchParams;
  const pick = (k: string) => {
    const v = sp[k];
    return (Array.isArray(v) ? v[0] : v) ?? "";
  };
  const flights = pick("flights");
  const pax =
    Number(pick("adt") || 1) +
    Number(pick("chd") || 0) +
    Number(pick("inf") || 0);
  if (!flights) return null;
  return (
    <div className="mt-6 rounded-2xl border border-line bg-white p-5 text-left text-sm">
      <div className="flex justify-between">
        <span className="text-ink-soft">Flights</span>
        <span className="font-bold text-ink">
          #{flights.replace(",", " · #")}
        </span>
      </div>
      <div className="mt-2 flex justify-between">
        <span className="text-ink-soft">Fare families</span>
        <span className="font-bold text-ink">
          #{pick("families").replace(",", " · #")}
        </span>
      </div>
      <div className="mt-2 flex justify-between">
        <span className="text-ink-soft">Travellers</span>
        <span className="font-bold text-ink">{pax}</span>
      </div>
    </div>
  );
}
