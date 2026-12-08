import CmsBanner from "@/components/cms-banner";
import DestinationGrid from "@/components/destination-grid";
import FaqSection from "@/components/faq-section";
import HeroVisual from "@/components/hero-visual";
import SearchWidget from "@/components/search-widget";
import TrustStrip from "@/components/trust-strip";
import Link from "next/link";
import { Suspense } from "react";

const NETWORK = [
  "Juba · JUB",
  "Nairobi · NBO",
  "Dubai · DXB",
  "Addis Ababa · ADD",
  "Entebbe · EBB",
  "Wau · WUU",
];

export default function Home() {
  return (
    <main className="flex-1">
      {/* hero card — light cloud-sea art, copy rides the upper half while
          the jet cruises the bottom band */}
      <section className="px-3 pt-3 md:px-5">
        <div className="relative h-[560px] overflow-hidden rounded-[2rem] md:h-[660px]">
          <HeroVisual />
          <div className="absolute inset-x-0 top-[13%] flex flex-col items-center px-6 text-center md:top-[15%]">
            <p className="text-xs font-semibold uppercase tracking-[0.3em] text-gold-600">
              ✈ Your journey begins here
            </p>
            <h1 className="mt-4 font-display text-7xl font-black tracking-tight text-navy-900 md:text-8xl lg:text-9xl">
              SkyGo
            </h1>
            <p className="mt-4 max-w-md text-sm text-ink-soft md:text-base">
              More than a destination — it&apos;s the way home.
            </p>
            <div className="mt-6 flex items-center gap-4">
              <Link
                href="/destinations"
                className="text-sm font-semibold text-navy-800 transition hover:text-navy-950"
              >
                Explore destinations
              </Link>
              <Link
                href="#book"
                className="rounded-full bg-navy-900 px-6 py-3 text-sm font-bold text-white shadow-lg shadow-navy-900/20 transition hover:bg-navy-700"
              >
                Search flights
              </Link>
            </div>
          </div>
        </div>
      </section>

      {/* floating search card */}
      <div id="book" className="scroll-mt-6 px-5">
        <Suspense>
          <SearchWidget />
        </Suspense>
      </div>

      <Suspense>
        <CmsBanner />
      </Suspense>

      <TrustStrip />

      <Suspense>
        <DestinationGrid />
      </Suspense>

      <Suspense>
        <FaqSection />
      </Suspense>

      {/* network strip — SkyGo routes, not partner logos (no real airline
          marks per AI_CONTEXT §10) */}
      <section className="border-t border-line bg-white/60 py-8">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-center gap-x-10 gap-y-3 px-5 lg:px-8">
          <span className="text-xs font-semibold uppercase tracking-widest text-ink-soft">
            The SkyGo network
          </span>
          {NETWORK.map((n) => (
            <span key={n} className="text-sm font-semibold text-ink-soft/80">
              {n}
            </span>
          ))}
        </div>
      </section>
    </main>
  );
}
