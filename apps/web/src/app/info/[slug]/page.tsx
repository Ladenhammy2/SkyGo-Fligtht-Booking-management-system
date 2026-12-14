import { cmsPage } from "@/lib/api-server";
import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

type InfoPage = { title: string; summary: string; body: string[] };

/** Resolve a slug: live CMS `page` wins, static registry is the fallback. */
async function resolvePage(slug: string): Promise<InfoPage | null> {
  const cms = await cmsPage(slug);
  if (cms !== null) {
    const body = (cms.payload?.body ?? "").split(/\n{2,}|\r?\n/).filter(Boolean);
    return {
      title: cms.title,
      summary: cms.payload?.subtitle ?? "",
      body: body.length > 0 ? body : [""],
    };
  }
  return PAGES[slug] ?? null;
}

const PAGES: Record<string, InfoPage> = {
  about: {
    title: "About SkyGo",
    summary:
      "Juba's airline — connecting South Sudan to East Africa and the Gulf.",
    body: [
      "SkyGo Airways flies from its hub at Juba International Airport to Nairobi, Dubai, Addis Ababa, Entebbe and Wau. We started with a simple conviction: East African travellers deserve an airline that treats a seat home like a promise, not a product.",
      "Every route is operated with modern narrow-body aircraft, priced in USD with SSP accepted at all stations, and sold as honest fare types — Economy Promo, Economy Flex and Business — so the fare you see is the fare you understand.",
    ],
  },
  contact: {
    title: "Contact",
    summary: "We're around — before, during and after your trip.",
    body: [
      "Reservations & changes: reservations@skygo.example · +211 (0) 900 000 000 (24/7)",
      "Airport desk: Juba International Airport, Terminal 1, desk 4 — open from 3h before each departure.",
      "Group travel (10+ travellers): groups@skygo.example",
    ],
  },
  terms: {
    title: "Conditions of carriage",
    summary: "The contract between you and SkyGo Airways Ltd.",
    body: [
      "Carriage is subject to the SkyGo Conditions of Carriage and the fare rules shown at booking. Fares are quoted in USD; taxes and fees are itemised before payment.",
      "Promo fares are non-refundable; Flex and Business fares are refundable as shown in the fare rules. Name changes and date changes attract the fee shown for your fare type.",
      "SkyGo's liability follows the Montreal Convention 1999 where it applies.",
    ],
  },
  privacy: {
    title: "Privacy",
    summary: "What we collect and why.",
    body: [
      "We collect only what a booking needs: traveller names, travel document details, contact channels and payment confirmation. Search queries are not tied to you.",
      "We never sell traveller data. Booking data is retained as aviation rules require, then destroyed.",
    ],
  },
  baggage: {
    title: "Baggage",
    summary: "What's included in each fare type.",
    body: [
      "Economy Promo: 1 × 23 kg checked bag + 7 kg cabin bag. Seat selection paid.",
      "Economy Flex: 2 × 23 kg checked bags + 7 kg cabin bag. Seat selection included.",
      "Business: 2 × 32 kg checked bags + 10 kg cabin bag + priority baggage.",
      "Extra bags can be added at booking or via Manage booking at the per-route ancillary price.",
    ],
  },
  fares: {
    title: "Fare types",
    summary: "Promo · Flex · Business — pick your shape.",
    body: [
      "Every SkyGo fare comes in a booking class: the same seat, a different bundle. Economy Promo strips it back to the flight and one bag. Economy Flex adds refundability, seat selection and a second bag. Business is the full cabin where equipped.",
      "Prices shown in search are total for all travellers, in the quoted currency, with all taxes itemised.",
    ],
  },
};

export function generateStaticParams() {
  return Object.keys(PAGES).map((slug) => ({ slug }));
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { slug } = await params;
  const p = await resolvePage(slug);
  return p ? { title: p.title, description: p.summary } : { title: "SkyGo" };
}

export default function InfoPage({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  return (
    <main className="flex-1 bg-surface pt-24">
      <Suspense
        fallback={
          <div className="mx-auto max-w-3xl px-5 pb-20">
            <p className="mt-10 animate-pulse text-ink-soft">Loading…</p>
          </div>
        }
      >
        <InfoBody params={params} />
      </Suspense>
    </main>
  );
}

async function InfoBody({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  const { slug } = await params;
  const p = await resolvePage(slug);
  if (!p) notFound();

  return (
    <article className="mx-auto max-w-3xl px-5 pb-20">
      <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
        SkyGo
      </p>
      <h1 className="mt-2 font-display text-5xl font-black text-ink">
        {p.title}
      </h1>
      <p className="mt-3 text-lg text-ink-soft">{p.summary}</p>
      <div className="mt-8 space-y-5 rounded-2xl border border-line bg-white p-7 leading-7 text-ink-soft">
        {p.body.map((para, i) => (
          <p key={i}>{para}</p>
        ))}
      </div>
      <Link
        href="/"
        className="mt-8 inline-block text-sm font-bold text-navy-800 hover:underline"
      >
        ← Back to home
      </Link>
    </article>
  );
}
