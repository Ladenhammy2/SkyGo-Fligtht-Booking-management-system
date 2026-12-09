import { destinations, destination, nextDepartureDate } from "@/lib/api-server";
import DestinationCta from "@/components/destination/cta";
import DestinationHero from "@/components/destination/hero";
import DestinationOverview from "@/components/destination/overview";
import DestinationSections from "@/components/destination/sections";
import type { Metadata } from "next";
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
          <section className="min-h-[clamp(420px,62vh,520px)] animate-pulse bg-navy-900 pt-28" />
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
      <DestinationHero d={d} bookHref={bookHref} />
      <DestinationOverview d={d} />
      <DestinationSections d={d} />
      <DestinationCta d={d} bookHref={bookHref} />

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
