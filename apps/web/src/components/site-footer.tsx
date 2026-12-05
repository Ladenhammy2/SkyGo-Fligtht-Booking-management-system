import { cacheLife } from "next/cache";
import Link from "next/link";

const COLS: { title: string; links: { href: string; label: string }[] }[] = [
  {
    title: "Book",
    links: [
      { href: "/", label: "Flights" },
      { href: "/destinations", label: "Destinations" },
      { href: "/offers", label: "Offers" },
      { href: "/route-map", label: "Route map" },
      { href: "/timetable", label: "Timetable" },
      { href: "/status", label: "Flight status" },
    ],
  },
  {
    title: "Travel",
    links: [
      { href: "/manage", label: "Manage booking" },
      { href: "/checkin", label: "Online check-in" },
      { href: "/info/baggage", label: "Baggage" },
      { href: "/info/fares", label: "Fare families" },
    ],
  },
  {
    title: "SkyGo",
    links: [
      { href: "/info/about", label: "About us" },
      { href: "/info/contact", label: "Contact" },
      { href: "/info/terms", label: "Conditions of carriage" },
      { href: "/info/privacy", label: "Privacy" },
    ],
  },
];

export default function SiteFooter() {
  return (
    <footer className="mt-auto bg-navy-950 text-white">
      <div className="mx-auto grid max-w-7xl gap-10 px-5 py-14 md:grid-cols-[1.4fr_repeat(3,1fr)] lg:px-8">
        <div>
          <div className="flex items-center gap-2.5">
            <span className="grid size-9 place-items-center rounded-xl bg-gold-500 text-navy-950">
              <svg
                viewBox="0 0 24 24"
                className="size-5"
                fill="currentColor"
                aria-hidden
              >
                <path d="M2.5 19h19l-2.3-2.6-5.9 1.1-1-4.9L8 15.4l-.8-2.8-2-.9-1.9 5.5-.8 1.8Zm7.6-8.4 7.6-6.3c.9-.7 2.1-.9 2.7-.5.6.5.3 1.6-.6 2.3l-6.2 5.2-3.5-.7Z" />
              </svg>
            </span>
            <span className="text-xl font-bold">SkyGo</span>
          </div>
          <p className="mt-4 max-w-xs text-sm leading-6 text-white/60">
            Juba&apos;s airline — connecting South Sudan to East Africa and the
            Gulf. USD &amp; SSP accepted.
          </p>
        </div>
        {COLS.map((col) => (
          <nav key={col.title} aria-label={col.title}>
            <h3 className="text-xs font-semibold uppercase tracking-widest text-gold-400">
              {col.title}
            </h3>
            <ul className="mt-4 space-y-2.5 text-sm text-white/70">
              {col.links.map((l) => (
                <li key={l.href}>
                  <Link href={l.href} className="transition hover:text-white">
                    {l.label}
                  </Link>
                </li>
              ))}
            </ul>
          </nav>
        ))}
      </div>
      <Copyright />
    </footer>
  );
}

async function Copyright() {
  "use cache";
  cacheLife("days");
  return (
    <div className="border-t border-white/10 py-5 text-center text-xs text-white/40">
      © {new Date().getFullYear()} SkyGo Airways Ltd · Juba, South Sudan
    </div>
  );
}
