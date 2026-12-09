import { extrasShowcase } from "@/lib/api-server";
import { extraImageURL, money, type ExtraShowcaseItem } from "@/lib/api";
import Reveal from "@/components/reveal";
import Link from "next/link";

/** Category chips — same labels the checkout extras catalogue uses. */
const CATEGORY_LABELS: Record<string, string> = {
  baggage: "Bags",
  seat_fee: "Seats",
  meal: "On board",
  priority: "Priority",
  lounge: "Lounge",
  sports: "Sports equipment",
  assistance: "Assistance",
  hotel: "Stay",
  transfer: "Transfer",
  car: "Car hire",
  other: "Extras",
};

const PER_LABELS: Record<ExtraShowcaseItem["per"], string> = {
  booking: "per trip",
  passenger: "per person",
  segment: "per flight",
  pax_segment: "per person · flight",
};

function priceLine(x: ExtraShowcaseItem): string {
  if (x.from_minor === null) return "Free";
  return `from ${money(x.from_minor, x.currency_code)} · ${PER_LABELS[x.per]}`;
}

/**
 * "Travel extras" — the sellable catalogue as marketing cards, live from
 * GET /extras. Renders nothing when the API is unreachable.
 */
export default async function TravelExtras() {
  const extras = await extrasShowcase();
  if (extras.length === 0) return null;

  return (
    <section className="mx-auto max-w-6xl px-5 py-12 md:py-14 lg:px-8">
      <Reveal>
        <div className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.3em] text-gold-500">
              Travel extras
            </p>
            <h2 className="mt-2 font-display text-3xl font-black text-ink md:text-4xl">
              More than the flight
            </h2>
            <p className="mt-2 max-w-xl text-sm leading-6 text-ink-soft">
              Bags, lounges, meals — and a bed or a car at the other end.
              Add them in checkout, or later in Manage booking.
            </p>
          </div>
          <Link
            href="/manage"
            className="text-sm font-semibold text-navy-800 hover:underline"
          >
            Add to a booking →
          </Link>
        </div>
      </Reveal>

      <div className="mt-8 grid gap-5 sm:grid-cols-2 md:grid-cols-3">
        {extras.map((x, i) => (
          <Reveal key={x.code} delay={i * 70}>
            <article className="group flex h-full flex-col overflow-hidden rounded-3xl border border-line bg-card shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl">
              <div className="relative aspect-[3/2] overflow-hidden bg-navy-100">
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img
                  src={extraImageURL(x.code)}
                  alt={x.name}
                  loading="lazy"
                  className="size-full object-cover transition duration-700 group-hover:scale-[1.06]"
                />
                <span className="absolute left-4 top-4 rounded-full bg-navy-950/85 px-3 py-1 text-[10px] font-black uppercase tracking-[0.14em] text-white backdrop-blur-sm">
                  {CATEGORY_LABELS[x.category] ?? "Extras"}
                </span>
              </div>
              <div className="flex flex-1 flex-col p-5">
                <h3 className="text-base font-bold text-ink">{x.name}</h3>
                {x.description && (
                  <p className="mt-1.5 flex-1 text-[13px] leading-5 text-ink-soft">
                    {x.description}
                  </p>
                )}
                <p className="mt-4 text-xs font-bold text-navy-700">
                  {priceLine(x)}
                </p>
              </div>
            </article>
          </Reveal>
        ))}
      </div>
    </section>
  );
}
