import { destinationImageURL, type Destination } from "@/lib/api";
import Link from "next/link";

/**
 * Cinematic destination hero: full-bleed photo, navy scrim, country eyebrow,
 * display title + IATA, summary, booking CTAs. Content rises in via the
 * `hero-enter` keyframes (globals.css), disabled under reduced motion.
 */
export default function DestinationHero({
  d,
  bookHref,
}: {
  d: Destination;
  bookHref: string;
}) {
  return (
    <section className="relative flex min-h-[clamp(420px,62vh,520px)] items-end overflow-hidden bg-navy-900 pt-24">
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img
        src={destinationImageURL(d)}
        alt={d.name}
        fetchPriority="high"
        className="hero-photo absolute inset-0 size-full object-cover object-center"
      />
      <div className="absolute inset-0 bg-gradient-to-t from-navy-950/90 via-navy-950/35 to-navy-950/30" />
      <div className="absolute inset-0 bg-gradient-to-r from-navy-950/45 via-transparent to-transparent" />
      <div className="hero-grain absolute inset-0" />

      <div className="relative mx-auto w-full max-w-6xl px-5 pb-12 pt-10 md:pb-14 lg:px-8">
        <nav
          aria-label="Breadcrumb"
          className="hero-enter mb-5 flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.22em] text-white/55"
          style={{ animationDelay: "0ms" }}
        >
          <Link href="/destinations" className="transition hover:text-gold-400">
            Destinations
          </Link>
          <span aria-hidden>/</span>
          <span className="text-white/85">{d.name}</span>
        </nav>

        <p
          className="hero-enter text-xs font-bold uppercase tracking-[0.3em] text-gold-400"
          style={{ animationDelay: "80ms" }}
        >
          {d.city?.country?.name ?? "Destination"}
        </p>

        <h1
          className="hero-enter mt-3 font-display text-[clamp(2.9rem,7.5vw,5.25rem)] font-black leading-[0.95] text-white"
          style={{ animationDelay: "160ms" }}
        >
          {d.name}
          {d.airport && (
            <span className="ml-4 inline-block translate-y-[-0.08em] align-middle rounded-lg border border-white/25 bg-white/10 px-2.5 py-1 font-sans text-[clamp(1rem,2.2vw,1.4rem)] font-bold tracking-widest text-white/85 backdrop-blur-sm">
              {d.airport.iata_code}
            </span>
          )}
        </h1>

        {d.summary && (
          <p
            className="hero-enter mt-4 max-w-2xl text-[clamp(1rem,1.6vw,1.15rem)] leading-relaxed text-white/85"
            style={{ animationDelay: "240ms" }}
          >
            {d.summary}
          </p>
        )}

        <div
          className="hero-enter mt-7 flex flex-wrap items-center gap-3"
          style={{ animationDelay: "320ms" }}
        >
          <Link
            href={bookHref}
            className="rounded-xl bg-gold-500 px-7 py-3.5 text-sm font-bold text-navy-950 shadow-lg shadow-navy-950/40 transition hover:-translate-y-0.5 hover:bg-gold-400"
          >
            Book flights to {d.name} →
          </Link>
          <Link
            href="/destinations"
            className="rounded-xl border border-white/25 bg-white/10 px-7 py-3.5 text-sm font-bold text-white backdrop-blur transition hover:bg-white/20"
          >
            All destinations
          </Link>
        </div>
      </div>
    </section>
  );
}
