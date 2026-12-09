import type { Destination } from "@/lib/api";

function Fact({ label, value }: { label: string; value: string }) {
  return (
    <div className="flex items-baseline justify-between gap-4 border-b border-line/70 py-3 last:border-0 last:pb-0 first:pt-0">
      <dt className="text-[13px] font-medium text-ink-soft">{label}</dt>
      <dd className="text-right text-[13px] font-semibold text-ink">{value}</dd>
    </div>
  );
}

/**
 * Editorial introduction (left) + "Good to know" facts card (right).
 * Falls back to generic copy only when a destination has no description.
 */
export default function DestinationOverview({ d }: { d: Destination }) {
  const country = d.city?.country?.name;

  return (
    <section className="mx-auto max-w-6xl px-5 py-14 md:py-16 lg:px-8">
      <div className="grid gap-10 md:grid-cols-[1.7fr_1fr] md:gap-12">
        <article>
          <p className="text-[11px] font-bold uppercase tracking-[0.28em] text-gold-500">
            Destination guide
          </p>
          <h2 className="mt-3 font-display text-3xl font-bold leading-tight text-ink md:text-4xl">
            Discover {d.name}
          </h2>
          <div className="mt-5 space-y-4 text-[15px] leading-[1.85] text-ink-soft">
            {d.description ? (
              <p className="whitespace-pre-line">{d.description}</p>
            ) : (
              <p>
                Fly SkyGo to {d.name}. Depart from our Juba (JUB) hub with
                connections across the network — Saver, Flex and Business
                fares on every route.
              </p>
            )}
          </div>
        </article>

        <aside className="h-fit rounded-2xl border border-line bg-card p-6 shadow-sm">
          <div className="flex items-center justify-between">
            <h2 className="text-xs font-black uppercase tracking-[0.22em] text-ink">
              Good to know
            </h2>
            <span className="h-px w-10 bg-gold-500" aria-hidden />
          </div>
          <dl className="mt-5">
            <Fact label="Airport" value={d.airport?.name ?? "—"} />
            <Fact label="Airport code" value={d.airport?.iata_code ?? "—"} />
            <Fact label="Country" value={country ?? "—"} />
            <Fact label="Local time zone" value={d.airport?.timezone ?? "—"} />
            <Fact label="Currency" value="USD · SSP" />
          </dl>
        </aside>
      </div>
    </section>
  );
}
