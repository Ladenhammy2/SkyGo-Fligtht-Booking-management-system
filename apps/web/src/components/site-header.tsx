"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import AuthButton from "@/components/auth-button";

const NAV = [
  { href: "/", label: "Flights" },
  { href: "/destinations", label: "Destinations" },
  { href: "/timetable", label: "Timetable" },
  { href: "/status", label: "Flight Status" },
  { href: "/manage", label: "Manage Booking" },
  { href: "/account", label: "Account" },
];

/**
 * Header is absolutely overlaid on every page (pages pad for it). The
 * homepage has a dark hero → white-on-dark chrome; inner pages sit on
 * `bg-surface` → navy-on-light chrome so links stay readable.
 */
export default function SiteHeader() {
  const pathname = usePathname();
  // Dark-hero pages: homepage + destination detail (navy band under the
  // overlay header). The destinations list itself is light.
  const dark = pathname === "/" || pathname.startsWith("/destinations/");

  return (
    <header className="absolute inset-x-0 top-0 z-40">
      <div
        className={`mx-auto flex max-w-7xl items-center justify-between px-5 py-5 lg:px-8 ${
          dark ? "" : "border-b border-line/60 bg-white/80 backdrop-blur"
        }`}
      >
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
          <span
            className={`text-xl font-bold tracking-tight ${dark ? "text-white" : "text-navy-950"}`}
          >
            SkyGo
          </span>
        </Link>

        <nav className="hidden items-center gap-1 md:flex" aria-label="Primary">
          {NAV.map((n) => (
            <Link
              key={n.href}
              href={n.href}
              className={
                dark
                  ? "rounded-full px-4 py-2 text-sm font-medium text-white/85 transition hover:bg-white/10 hover:text-white"
                  : "rounded-full px-4 py-2 text-sm font-medium text-ink-soft transition hover:bg-navy-50 hover:text-ink"
              }
            >
              {n.label}
            </Link>
          ))}
        </nav>

        <AuthButton dark={dark} />
      </div>
    </header>
  );
}
