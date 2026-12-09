import { destinationImageURL } from "@/lib/api";
import { destinations } from "@/lib/api-server";
import type { Metadata } from "next";
import Link from "next/link";

export const metadata: Metadata = {
  title: "Destinations",
  description:
    "Everywhere SkyGo flies — Juba, Nairobi, Dubai, Addis Ababa, Entebbe and Wau.",
};

export default async function DestinationsPage() {
  let list = [] as Awaited<ReturnType<typeof destinations>>;
  try {
    list = (await destinations()).filter((d) => d.published);
  } catch {
    list = [];
  }

  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-6xl px-5 pb-20 lg:px-8">
        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">
          SkyGo network
        </p>
        <h1 className="mt-2 font-display text-5xl font-black text-ink">
          Destinations
        </h1>
        <p className="mt-3 max-w-xl text-ink-soft">
          From our Juba hub to East Africa and the Gulf — every city we fly,
          with the fares to match.
        </p>

        <div className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
          {list.map((d) => (
            <Link
              key={d.id}
              href={`/destinations/${d.slug}`}
              className="group relative flex h-56 flex-col justify-end overflow-hidden rounded-3xl bg-navy-900 p-6 text-white shadow-md transition hover:-translate-y-1 hover:shadow-xl"
            >
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img
                src={destinationImageURL(d)}
                alt=""
                className="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-105"
              />
              <div className="absolute inset-0 bg-gradient-to-t from-navy-950/80 via-navy-950/20 to-transparent" />
              <div className="relative">
                <h2 className="font-display text-2xl font-bold">{d.name}</h2>
                <p className="mt-1 line-clamp-2 text-sm text-white/70">
                  {d.summary}
                </p>
                <span className="mt-3 block text-xs font-bold text-gold-400">
                  {d.airport?.iata_code} · {d.city?.country?.name} →
                </span>
              </div>
            </Link>
          ))}
        </div>
      </div>
    </main>
  );
}
