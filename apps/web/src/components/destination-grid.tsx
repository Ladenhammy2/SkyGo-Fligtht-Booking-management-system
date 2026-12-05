import { destinations } from "@/lib/api-server";
import type { Destination } from "@/lib/api";
import Link from "next/link";

const GRADIENTS = [
  "from-[#2b5876] to-[#4e4376]",
  "from-[#0f2027] via-[#203a43] to-[#2c5364]",
  "from-[#41295a] to-[#2f0743]",
  "from-[#134e5e] to-[#71b280]",
  "from-[#373b44] to-[#4286f4]",
  "from-[#614385] to-[#516395]",
];

function Card({ d, i }: { d: Destination; i: number }) {
  return (
    <Link
      href={`/destinations/${d.slug}`}
      className={`group relative flex h-64 flex-col justify-end overflow-hidden rounded-3xl bg-gradient-to-br p-6 text-white shadow-lg transition hover:-translate-y-1 hover:shadow-2xl ${GRADIENTS[i % GRADIENTS.length]}`}
    >
      {d.hero?.url ? (
        // eslint-disable-next-line @next/next/no-img-element
        <img
          src={d.hero.url}
          alt=""
          className="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-105"
        />
      ) : (
        <span
          className="absolute -right-6 -top-6 font-display text-[9rem] font-black leading-none text-white/10"
          aria-hidden
        >
          {d.airport?.iata_code ?? d.name.slice(0, 3).toUpperCase()}
        </span>
      )}
      <div className="absolute inset-0 bg-gradient-to-t from-navy-950/80 via-transparent to-transparent" />
      <div className="relative">
        {i === 0 && (
          <span className="mb-2 inline-block rounded-full bg-gold-500 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-navy-950">
            Popular Destination
          </span>
        )}
        {i === 1 && (
          <span className="mb-2 inline-block rounded-full bg-white/20 px-3 py-1 text-[11px] font-bold uppercase tracking-wider backdrop-blur">
            Best Deals
          </span>
        )}
        <h3 className="font-display text-3xl font-bold">{d.name}</h3>
        <p className="text-sm text-white/80">{d.summary ?? d.city?.name}</p>
        <div className="mt-3 flex items-center justify-between">
          <span className="text-lg font-bold">
            {d.airport ? `Fly to ${d.airport.iata_code}` : "Explore"}
            <span className="ml-1 text-xs font-normal text-white/70">
              Return
            </span>
          </span>
          <span className="rounded-full bg-white px-4 py-1.5 text-xs font-bold text-navy-900 transition group-hover:bg-gold-400">
            Book Now
          </span>
        </div>
      </div>
    </Link>
  );
}

function OffersCard() {
  return (
    <div className="relative flex h-64 flex-col justify-between overflow-hidden rounded-3xl bg-navy-900 p-6 text-white shadow-lg">
      <span
        className="absolute -bottom-10 -right-10 size-44 rounded-full bg-gold-500/15"
        aria-hidden
      />
      <span
        className="absolute -right-4 -top-4 size-24 rounded-full bg-gold-500/10"
        aria-hidden
      />
      <div>
        <h3 className="font-display text-2xl font-bold">Exclusive Offers</h3>
        <p className="mt-2 text-sm leading-6 text-white/70">
          Sign up and get up to{" "}
          <strong className="text-gold-400">20% off</strong> your next booking.
        </p>
      </div>
      <form
        action="/api/subscribe"
        className="relative flex items-center gap-2 rounded-full bg-white/10 p-1.5 backdrop-blur"
        onSubmit={undefined}
      >
        <input
          type="email"
          required
          placeholder="Enter your email"
          aria-label="Email address"
          className="w-full bg-transparent px-3 text-sm outline-none placeholder:text-white/50"
        />
        <button
          type="submit"
          aria-label="Subscribe"
          className="grid size-9 shrink-0 place-items-center rounded-full bg-gold-500 text-navy-950 transition hover:bg-gold-400"
        >
          →
        </button>
      </form>
    </div>
  );
}

export default async function DestinationGrid() {
  let list: Destination[] = [];
  try {
    list = (await destinations()).filter((d) => d.published).slice(0, 2);
  } catch {
    list = [];
  }

  return (
    <section className="mx-auto max-w-6xl px-5 pb-16 lg:px-8">
      <div className="mb-6 flex items-end justify-between">
        <h2 className="font-display text-3xl font-bold text-ink">
          Where next?
        </h2>
        <Link
          href="/destinations"
          className="text-sm font-semibold text-navy-700 hover:text-navy-900"
        >
          All destinations →
        </Link>
      </div>
      <div className="grid gap-5 md:grid-cols-3">
        {list.map((d, i) => (
          <Card key={d.id} d={d} i={i} />
        ))}
        <OffersCard />
      </div>
    </section>
  );
}
