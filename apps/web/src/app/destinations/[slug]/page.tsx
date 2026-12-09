import { destinationImageURL, destinationSectionImageURL } from "@/lib/api";
import { destination, destinations, nextDepartureDate } from "@/lib/api-server";
import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

export async function generateStaticParams() {
  try {
    return (await destinations())
      .filter((d) => d.published)
      .map((d) => ({ slug: d.slug }));
  } catch {
    return [];
  }
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { slug } = await params;
  try {
    const d = await destination(slug);
    return {
      title: d.seo_title ?? `Flights to ${d.name}`,
      description: d.seo_description ?? d.summary ?? undefined,
      openGraph: {
        title: d.seo_title ?? `Flights to ${d.name} · SkyGo`,
        description: d.seo_description ?? d.summary ?? undefined,
      },
    };
  } catch {
    return { title: "Destination" };
  }
}

export default function DestinationPage({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  return (
    <main className="flex-1 bg-surface">
      <Suspense
        fallback={
          <section className="min-h-[420px] animate-pulse bg-navy-900 pt-28" />
        }
      >
        <DestinationBody params={params} />
      </Suspense>
    </main>
  );
}

async function DestinationBody({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  const { slug } = await params;
  let d;
  try {
    d = await destination(slug);
  } catch {
    notFound();
  }

  const dep = await nextDepartureDate();
  const bookHref = `/results?o=JUB&d=${d.airport?.iata_code ?? ""}&date=${dep}&adt=1`;

  return (
    <>
      {/* hero */}
      <section className="relative flex min-h-[420px] items-end overflow-hidden bg-navy-900 pt-28">
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img
          src={destinationImageURL(d)}
          alt=""
          className="absolute inset-0 size-full object-cover"
        />
        <div className="absolute inset-0 bg-gradient-to-t from-navy-950/85 via-navy-950/30 to-navy-950/20" />
        <div className="hero-grain absolute inset-0" />
        <div className="relative mx-auto w-full max-w-6xl px-5 pb-12 lg:px-8">
          <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-400">
            {d.city?.country?.name ?? "Destination"}
          </p>
          <h1 className="mt-2 font-display text-6xl font-black text-white md:text-7xl">
            {d.name}
            {d.airport && (
              <span className="ml-4 align-middle text-2xl font-bold text-white/60">
                {d.airport.iata_code}
              </span>
            )}
          </h1>
          <p className="mt-3 max-w-2xl text-lg text-white/85">{d.summary}</p>
          <div className="mt-6 flex flex-wrap gap-3">
            <Link
              href={bookHref}
              className="rounded-xl bg-gold-500 px-6 py-3 text-sm font-bold text-navy-950 transition hover:bg-gold-400"
            >
              Book flights to {d.name} →
            </Link>
            <Link
              href="/destinations"
              className="rounded-xl bg-white/15 px-6 py-3 text-sm font-bold text-white backdrop-blur transition hover:bg-white/25"
            >
              All destinations
            </Link>
          </div>
        </div>
      </section>

      <section className="mx-auto max-w-6xl px-5 py-14 lg:px-8">
        <div className="grid gap-8 md:grid-cols-[2fr_1fr]">
          <article className="prose-sm leading-7 text-ink-soft">
            {d.description ? (
              <p className="whitespace-pre-line">{d.description}</p>
            ) : (
              <p>
                Fly SkyGo to {d.name}. Depart from our Juba (JUB) hub with
                connections across the network — Saver, Flex and Business fares
                on every route.
              </p>
            )}
          </article>
          <aside className="h-fit rounded-2xl border border-line bg-white p-6">
            <h2 className="text-sm font-black uppercase tracking-wider text-ink">
              Good to know
            </h2>
            <dl className="mt-4 space-y-3 text-sm">
              <div className="flex justify-between">
                <dt className="text-ink-soft">Airport</dt>
                <dd className="font-semibold text-ink">
                  {d.airport?.name ?? "—"}
                </dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-ink-soft">Code</dt>
                <dd className="font-semibold text-ink">
                  {d.airport?.iata_code ?? "—"}
                </dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-ink-soft">Local time</dt>
                <dd className="font-semibold text-ink">
                  {d.airport?.timezone ?? "—"}
                </dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-ink-soft">Currency</dt>
                <dd className="font-semibold text-ink">USD · SSP</dd>
              </div>
            </dl>
          </aside>
        </div>
      </section>

      {d.sections?.map((section) => (
        <section key={section.type} className="mx-auto max-w-6xl px-5 pb-14 lg:px-8">
          <h2 className="text-xs font-black uppercase tracking-[0.25em] text-gold-600">
            {section.heading ?? section.type}
          </h2>
          <div className="mt-5 grid gap-6 sm:grid-cols-2">
            {section.items.map((item) => (
              <article
                key={item.name}
                className="group overflow-hidden rounded-2xl border border-line bg-white shadow-sm transition hover:shadow-md"
              >
                {item.image && (
                  <div className="relative aspect-[16/9] overflow-hidden bg-navy-100">
                    {/* eslint-disable-next-line @next/next/no-img-element */}
                    <img
                      src={destinationSectionImageURL(item.image)}
                      alt={item.name}
                      loading="lazy"
                      className="size-full object-cover transition duration-500 group-hover:scale-105"
                    />
                  </div>
                )}
                <div className="p-5">
                  <h3 className="font-display text-lg font-bold text-ink">
                    {item.name}
                  </h3>
                  {item.text && (
                    <p className="mt-1.5 text-sm leading-6 text-ink-soft">
                      {item.text}
                    </p>
                  )}
                </div>
              </article>
            ))}
          </div>
        </section>
      ))}

      {/* structured data */}
      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{
          __html: JSON.stringify({
            "@context": "https://schema.org",
            "@type": "TouristDestination",
            name: d.name,
            description: d.seo_description ?? d.summary,
            includesAttraction: d.city
              ? { "@type": "City", name: d.city.name }
              : undefined,
          }),
        }}
      />
    </>
  );
}
