import { cmsList, destinations } from "@/lib/api-server";
import type { Metadata } from "next";
import Link from "next/link";

export const metadata: Metadata = {
  title: "Offers",
  description:
    "SkyGo exclusive offers — fares and seasonal deals across the network.",
};

const PERKS = [
  {
    code: "K",
    title: "Economy Promo",
    body: "Lowest price, no frills — 1×23 kg bag, paid seat selection.",
    tag: "From JUB daily",
  },
  {
    code: "Y",
    title: "Economy Flex",
    body: "Refundable, free seat selection, 2×23 kg, priority boarding.",
    tag: "Business favourite",
  },
  {
    code: "J",
    title: "Business Flex",
    body: "Full-flat comfort where equipped, lounge access, 2×32 kg.",
    tag: "JUB–DXB · JUB–NBO",
  },
];

export default async function OffersPage() {
  let featured = [] as Awaited<ReturnType<typeof destinations>>;
  try {
    featured = (await destinations()).filter((d) => d.published).slice(0, 3);
  } catch {
    featured = [];
  }
  const offers = await cmsList("offer");
  const hero = offers[0];
  const rest = offers.slice(1);

  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-6xl px-5 pb-20 lg:px-8">
        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
          Exclusive offers
        </p>
        <h1 className="mt-2 font-display text-5xl font-black text-ink">
          Deals worth flying for
        </h1>

        {/* hero offer — live CMS offer, static fallback when none published */}
        <section className="relative mt-8 overflow-hidden rounded-3xl bg-navy-900 p-8 text-white md:p-12">
          <div className="hero-sky absolute inset-0 opacity-60" aria-hidden />
          <div className="relative">
            <span className="rounded-full bg-gold-500 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-navy-950">
              {hero?.payload?.tag ?? "Seasonal"}
            </span>
            <h2 className="mt-4 font-display text-4xl font-black md:text-5xl">
              {hero?.title ?? "Up to 20% off Economy Promo"}
            </h2>
            <p className="mt-2 max-w-lg text-white/80">
              {hero?.payload?.body ??
                "Network-wide sale on selected travel dates. Search any route — discounted Economy Promo prices appear automatically at checkout."}
            </p>
            <Link
              href={hero?.payload?.cta_url ?? "/"}
              className="mt-6 inline-block rounded-xl bg-white px-6 py-3 text-sm font-bold text-navy-950"
            >
              {hero?.payload?.cta_label ?? "Search flights →"}
            </Link>
          </div>
        </section>

        {/* further live offers */}
        {rest.length > 0 && (
          <div className="mt-8 grid gap-5 md:grid-cols-3">
            {rest.map((o) => (
              <div key={o.id} className="rounded-3xl border border-line bg-white p-6">
                {o.payload?.tag !== undefined && (
                  <span className="rounded bg-navy-50 px-2 py-1 text-[10px] font-bold uppercase text-navy-700">
                    {o.payload.tag}
                  </span>
                )}
                <h3 className="mt-3 font-display text-2xl font-bold text-ink">{o.title}</h3>
                {o.payload?.body !== undefined && (
                  <p className="mt-2 text-sm leading-6 text-ink-soft">{o.payload.body}</p>
                )}
                {o.payload?.cta_url !== undefined && (
                  <Link href={o.payload.cta_url} className="mt-4 inline-block text-xs font-bold text-gold-500">
                    {o.payload.cta_label ?? "View →"}
                  </Link>
                )}
              </div>
            ))}
          </div>
        )}

        {/* fare type perks */}
        <div className="mt-8 grid gap-5 md:grid-cols-3">
          {PERKS.map((p) => (
            <div
              key={p.code}
              className="rounded-3xl border border-line bg-white p-6"
            >
              <span className="rounded bg-navy-50 px-2 py-1 text-[10px] font-bold uppercase text-navy-700">
                {p.code}
              </span>
              <h3 className="mt-3 font-display text-2xl font-bold text-ink">
                {p.title}
              </h3>
              <p className="mt-2 text-sm leading-6 text-ink-soft">{p.body}</p>
              <p className="mt-4 text-xs font-bold text-gold-500">{p.tag}</p>
            </div>
          ))}
        </div>

        {/* featured destinations */}
        {featured.length > 0 && (
          <div className="mt-10 grid gap-5 sm:grid-cols-3">
            {featured.map((d) => (
              <Link
                key={d.id}
                href={`/destinations/${d.slug}`}
                className="group flex h-44 flex-col justify-end overflow-hidden rounded-3xl bg-navy-900 p-5 text-white transition hover:-translate-y-1"
              >
                <span
                  className="font-display text-[4rem] font-black leading-none text-white/10"
                  aria-hidden
                >
                  {d.airport?.iata_code}
                </span>
                <h3 className="font-display text-xl font-bold">{d.name}</h3>
                <span className="text-xs font-bold text-gold-400">
                  Fly {d.airport?.iata_code} →
                </span>
              </Link>
            ))}
          </div>
        )}
      </div>
    </main>
  );
}
