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

function priceParts(x: ExtraShowcaseItem): { main: string; unit: string } {
  if (x.from_minor === null) return { main: "Free", unit: "" };
  return {
    main: `from ${money(x.from_minor, x.currency_code)}`,
    unit: PER_LABELS[x.per],
  };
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
        {extras.map((x, i) => {
          const price = priceParts(x);
          return (
            <Reveal key={x.code} delay={i * 70}>
              <Link
                href="/manage"
                className="group relative flex h-64 flex-col justify-end overflow-hidden rounded-3xl bg-navy-100 p-5 text-white shadow-lg transition hover:-translate-y-1 hover:shadow-2xl"
              >
                {/* eslint-disable-next-line @next/next/no-img-element */}
                <img
                  src={extraImageURL(x.code)}
                  alt=""
                  loading="lazy"
                  className="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-105"
                />
                <div className="absolute inset-0 bg-gradient-to-t from-navy-950/85 via-navy-950/25 to-transparent" />
                <div className="relative">
                  <span className="mb-2 inline-block rounded-full bg-white/20 px-3 py-1 text-[11px] font-bold uppercase tracking-wider backdrop-blur">
                    {CATEGORY_LABELS[x.category] ?? "Extras"}
                  </span>
                  <h3 className="font-display text-2xl font-bold">{x.name}</h3>
                  {x.description && (
                    <p className="line-clamp-2 text-sm text-white/80">
                      {x.description}
                    </p>
                  )}
                  <div className="mt-3 flex items-center justify-between">
                    <span className="text-lg font-bold">
                      {price.main}
                      {price.unit && (
                        <span className="ml-1 text-xs font-normal text-white/70">
                          {price.unit}
                        </span>
                      )}
                    </span>
                    <span className="rounded-full bg-white px-4 py-1.5 text-xs font-bold text-navy-900 transition group-hover:bg-gold-400">
                      Add
                    </span>
                  </div>
                </div>
              </Link>
            </Reveal>
          );
        })}
      </div>
    </section>
  );
}
