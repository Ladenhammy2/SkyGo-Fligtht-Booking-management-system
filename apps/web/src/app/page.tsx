import CmsBanner from "@/components/cms-banner";
import DestinationGrid from "@/components/destination-grid";
import BookingClasses from "@/components/booking-classes";
import FaqSection from "@/components/faq-section";
import HeroVisual from "@/components/hero-visual";
import PopularRoutes from "@/components/popular-routes";
import SearchWidget from "@/components/search-widget";
import TravelExtras from "@/components/travel-extras";
import TrustStrip from "@/components/trust-strip";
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
      {/* hero card — full-bleed rounded like the reference */}
      <section className="px-3 pt-3 md:px-5">
        <div className="relative h-[520px] overflow-hidden rounded-[2rem] md:h-[560px] lg:h-[74vh] lg:min-h-[560px] lg:max-h-[820px]">
          <HeroVisual />
          <div className="absolute inset-0 flex flex-col items-center justify-center px-6 text-center">
            <p className="text-xs font-semibold uppercase tracking-[0.3em] text-gold-400">
              ✈ Your journey begins here
            </p>
            <h1 className="mt-4 font-display text-7xl font-black tracking-tight text-white drop-shadow-lg md:text-8xl lg:text-9xl">
              SkyGo
            </h1>
            <p className="mt-4 max-w-md text-sm text-white/80 md:text-base">
              More than a destination — it&apos;s the way home.
            </p>
          </div>
        </div>
      </section>

      {/* floating search card */}
      <div className="px-5">
        <Suspense>
          <SearchWidget />
        </Suspense>
      </div>

      <Suspense>
        <CmsBanner />
      </Suspense>

      <PopularRoutes />

      <Suspense>
        <BookingClasses />
      </Suspense>

      <Suspense>
        <TravelExtras />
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
