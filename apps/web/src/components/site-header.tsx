import Link from "next/link";

const NAV = [
  { href: "/", label: "Flights" },
  { href: "/destinations", label: "Destinations" },
  { href: "/timetable", label: "Timetable" },
  { href: "/status", label: "Flight Status" },
  { href: "/manage", label: "Manage Booking" },
  { href: "/account", label: "Account" },
];

export default function SiteHeader() {
  return (
    <header className="absolute inset-x-0 top-0 z-40">
      <div className="mx-auto flex max-w-7xl items-center justify-between px-5 py-5 lg:px-8">
        <Link
          href="/"
          className="flex items-center gap-2.5"
          aria-label="SkyGo home"
        >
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
          <span className="text-xl font-bold tracking-tight text-white">
            SkyGo
          </span>
        </Link>

        <nav className="hidden items-center gap-1 md:flex" aria-label="Primary">
          {NAV.map((n) => (
            <Link
              key={n.href}
              href={n.href}
              className="rounded-full px-4 py-2 text-sm font-medium text-white/85 transition hover:bg-white/10 hover:text-white"
            >
              {n.label}
            </Link>
          ))}
        </nav>

        <Link
          href="/account"
          className="rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-navy-900 shadow-sm transition hover:bg-navy-50"
        >
          Sign in
        </Link>
      </div>
    </header>
  );
}
