import type { Destination } from "@/lib/api";
import Reveal from "@/components/reveal";
import Link from "next/link";

/** Navy closing band — the "book it" nudge after the editorial sections. */
export default function DestinationCta({
  d,
  bookHref,
}: {
  d: Destination;
  bookHref: string;
}) {
  return (
    <section className="mx-auto max-w-6xl px-5 pb-20 lg:px-8">
      <Reveal>
        <div className="relative overflow-hidden rounded-3xl bg-navy-900 px-6 py-12 text-center shadow-xl md:px-12 md:py-16">
          <span
            aria-hidden
            className="absolute -left-16 -top-16 size-56 rounded-full bg-gold-500/15"
          />
          <span
            aria-hidden
            className="absolute -bottom-20 -right-12 size-64 rounded-full bg-gold-500/10"
          />
          <div className="relative">
            <p className="text-[11px] font-bold uppercase tracking-[0.28em] text-gold-400">
              Fly SkyGo
            </p>
            <h2 className="mx-auto mt-3 max-w-xl font-display text-3xl font-bold text-white md:text-4xl">
              Ready for {d.name}?
            </h2>
            <p className="mx-auto mt-3 max-w-md text-sm leading-6 text-white/70">
              Depart from Juba (JUB) — Saver, Flex and Business fares on every
              route in the network.
            </p>
            <div className="mt-7 flex flex-wrap items-center justify-center gap-3">
              <Link
                href={bookHref}
                className="rounded-xl bg-gold-500 px-7 py-3.5 text-sm font-bold text-navy-950 transition hover:-translate-y-0.5 hover:bg-gold-400"
              >
                Book flights →
              </Link>
              <Link
                href="/destinations"
                className="rounded-xl border border-white/25 bg-white/10 px-7 py-3.5 text-sm font-bold text-white backdrop-blur transition hover:bg-white/20"
              >
                Explore more destinations
              </Link>
            </div>
          </div>
        </div>
      </Reveal>
    </section>
  );
}
