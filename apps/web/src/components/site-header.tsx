"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState } from "react";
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
  const [open, setOpen] = useState(false);
  const [lastPath, setLastPath] = useState(pathname);
  if (lastPath !== pathname) {
    setLastPath(pathname);
    setOpen(false);
  }

  // Escape closes the menu; body scroll is locked while it's open.
  useEffect(() => {
    if (!open) return;
    const onKey = (e: KeyboardEvent) => {
      if (e.key === "Escape") setOpen(false);
    };
    document.addEventListener("keydown", onKey);
    document.body.style.overflow = "hidden";
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.style.overflow = "";
    };
  }, [open]);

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

        <div className="flex items-center gap-2">
          <AuthButton dark={dark} />
          <button
            type="button"
            onClick={() => setOpen((o) => !o)}
            aria-expanded={open}
            aria-controls="mobile-nav"
            aria-label={open ? "Close menu" : "Open menu"}
            className={`grid size-10 place-items-center rounded-full transition md:hidden ${
              dark
                ? "text-white hover:bg-white/10"
                : "text-navy-950 hover:bg-navy-50"
            }`}
          >
            <svg
              viewBox="0 0 24 24"
              className="size-5"
              fill="none"
              stroke="currentColor"
              strokeWidth={2}
              strokeLinecap="round"
              aria-hidden
            >
              {open ? (
                <path d="M6 6l12 12M18 6L6 18" />
              ) : (
                <path d="M4 7h16M4 12h16M4 17h10" />
              )}
            </svg>
          </button>
        </div>
      </div>

      {/* mobile nav — full-screen navy overlay */}
      {open && (
        <div
          id="mobile-nav"
          className="fixed inset-0 z-50 flex flex-col bg-navy-950/95 backdrop-blur-sm md:hidden"
          role="dialog"
          aria-modal="true"
          aria-label="Menu"
        >
          <div className="flex items-center justify-between px-5 py-5">
            <span className="flex items-center gap-2.5">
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
            </span>
            <button
              type="button"
              onClick={() => setOpen(false)}
              aria-label="Close menu"
              className="grid size-10 place-items-center rounded-full text-white transition hover:bg-white/10"
            >
              <svg
                viewBox="0 0 24 24"
                className="size-5"
                fill="none"
                stroke="currentColor"
                strokeWidth={2}
                strokeLinecap="round"
                aria-hidden
              >
                <path d="M6 6l12 12M18 6L6 18" />
              </svg>
            </button>
          </div>
          <nav
            className="flex flex-1 flex-col justify-center gap-1 px-6 pb-16"
            aria-label="Mobile"
          >
            {NAV.map((n, i) => (
              <Link
                key={n.href}
                href={n.href}
                className={`flex items-baseline gap-3 rounded-2xl px-4 py-4 transition hover:bg-white/10 ${
                  pathname === n.href ? "text-gold-400" : "text-white"
                }`}
              >
                <span className="text-xs font-bold tabular-nums text-white/40">
                  {String(i + 1).padStart(2, "0")}
                </span>
                <span className="font-display text-3xl font-bold tracking-tight">
                  {n.label}
                </span>
              </Link>
            ))}
          </nav>
        </div>
      )}
    </header>
  );
}
