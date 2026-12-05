const ITEMS = [
  {
    icon: "◇",
    title: "Best Price Guarantee",
    sub: "Find it cheaper? We match it.",
  },
  {
    icon: "◔",
    title: "24/7 Customer Support",
    sub: "We're here to help",
  },
  {
    icon: "⛨",
    title: "Secure Booking",
    sub: "Your data is protected",
  },
  {
    icon: "↻",
    title: "Flexible Options",
    sub: "Change with ease",
  },
];

export default function TrustStrip() {
  return (
    <section
      aria-label="Why book with SkyGo"
      className="mx-auto grid max-w-6xl grid-cols-2 gap-x-6 gap-y-6 px-5 py-12 md:grid-cols-4 lg:px-8"
    >
      {ITEMS.map((i) => (
        <div key={i.title} className="flex items-start gap-3">
          <span
            className="grid size-10 shrink-0 place-items-center rounded-xl bg-gold-100 text-lg text-gold-500"
            aria-hidden
          >
            {i.icon}
          </span>
          <div>
            <div className="text-sm font-bold text-ink">{i.title}</div>
            <div className="text-xs text-ink-soft">{i.sub}</div>
          </div>
        </div>
      ))}
    </section>
  );
}
