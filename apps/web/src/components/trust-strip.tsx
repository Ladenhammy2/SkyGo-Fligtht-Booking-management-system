import Link from "next/link";

const ITEMS = [
  {
    icon: "◇",
    title: "Baggage included",
    sub: "Checked-bag allowance on every fare — compare before you book",
    href: "/info/baggage",
  },
  {
    icon: "↻",
    title: "Changes & refunds",
    sub: "Fees and refundability are set per fare family — no surprises",
    href: "/info/fares",
  },
  {
    icon: "⛨",
    title: "Secure payment",
    sub: "Card, mobile money & cash options — pay how you prefer",
    href: "/info/terms",
  },
  {
    icon: "◔",
    title: "24/7 support",
    sub: "Real people, day or night — reach the Juba team anytime",
    href: "/info/contact",
  },
];

export default function TrustStrip() {
  return (
    <section
      aria-label="Why book with SkyGo"
      className="mx-auto grid max-w-6xl grid-cols-2 gap-x-6 gap-y-6 px-5 py-12 md:grid-cols-4 lg:px-8"
    >
      {ITEMS.map((i) => (
        <Link
          key={i.title}
          href={i.href}
          className="group flex items-start gap-3 rounded-2xl p-2 -m-2 transition hover:bg-navy-50"
        >
          <span
            className="grid size-10 shrink-0 place-items-center rounded-xl bg-gold-100 text-lg text-gold-500"
            aria-hidden
          >
            {i.icon}
          </span>
          <div>
            <div className="text-sm font-bold text-ink">
              {i.title}
              <span className="ml-1 inline-block text-ink-soft transition group-hover:translate-x-0.5 group-hover:text-navy-700" aria-hidden>
                →
              </span>
            </div>
            <div className="text-xs text-ink-soft">{i.sub}</div>
          </div>
        </Link>
      ))}
    </section>
  );
}
