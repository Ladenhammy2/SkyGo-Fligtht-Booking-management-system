import ResultsView from "@/components/results-view";
import { searchFlights } from "@/lib/api";
import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

export const metadata: Metadata = { title: "Flight results" };

export default function ResultsPage({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  return (
    <main className="flex-1 bg-surface pt-20">
      <Suspense fallback={<ResultsSkeleton />}>
        <Results searchParams={searchParams} />
      </Suspense>
    </main>
  );
}

function ResultsSkeleton() {
  return (
    <div className="mx-auto max-w-6xl animate-pulse px-5 py-10 lg:px-8">
      <div className="h-8 w-64 rounded-lg bg-navy-100" />
      <div className="mt-2 h-4 w-40 rounded bg-navy-50" />
      <div className="mt-8 space-y-4">
        {[0, 1, 2].map((i) => (
          <div
            key={i}
            className="h-44 rounded-2xl border border-line bg-white"
          />
        ))}
      </div>
    </div>
  );
}

async function Results({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const sp = await searchParams;
  const one = (k: string) => {
    const v = sp[k];
    return Array.isArray(v) ? v[0] : v;
  };

  const origin = one("o") ?? "";
  const destination = one("d") ?? "";
  const date = one("date") ?? "";
  const ret = one("ret") || undefined;
  const pax = {
    ADT: Math.max(1, Number(one("adt") ?? 1) || 1),
    CHD: Number(one("chd") ?? 0) || 0,
    INF: Number(one("inf") ?? 0) || 0,
  };
  const cabin = one("cabin") || null;

  let res = null;
  let error: string | null = null;
  if (origin && destination && date) {
    try {
      res = await searchFlights({
        origin,
        destination,
        date,
        return_date: ret,
        pax,
        cabin: cabin ?? undefined,
      });
    } catch {
      error =
        "We couldn't load flights for that search. Please adjust and retry.";
    }
  }

  if (!res) {
    return (
      <div className="mx-auto max-w-2xl px-5 py-24 text-center">
        <div className="text-4xl" aria-hidden>
          🛫
        </div>
        <h1 className="mt-4 font-display text-3xl font-bold text-ink">
          {error ?? "Start a search to see flights"}
        </h1>
        <p className="mt-2 text-ink-soft">
          {error ??
            "Use the search on the home page — pick airports, dates and travellers."}
        </p>
        <Link
          href="/"
          className="mt-6 inline-block rounded-xl bg-navy-900 px-6 py-3 text-sm font-bold text-white"
        >
          ← Back to search
        </Link>
      </div>
    );
  }

  return <ResultsView res={res} pax={pax} cabin={cabin} />;
}
