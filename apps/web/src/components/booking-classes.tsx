import { bookingClasses, type BookingClassSummary } from "@/lib/api-server";
import { fareImageURL, money, type ClassRules } from "@/lib/api";
import Reveal from "@/components/reveal";
import Link from "next/link";

type Rules = NonNullable<ClassRules>;

/** Curated cabin photo + chip per cabin; others get `default`. */
const CABIN: Record<string, { image: string; label: string }> = {
  economy: { image: "saver", label: "Economy cabin" },
  premium_economy: { image: "flex", label: "Premium economy" },
  business: { image: "biz", label: "Business cabin" },
  first: { image: "biz", label: "First cabin" },
};

function Rule({ ok, children }: { ok: boolean; children: React.ReactNode }) {
  return (
    <li className="flex items-start gap-2.5">
      <span
        aria-hidden
        className={`mt-0.5 grid size-4 shrink-0 place-items-center rounded-full text-[10px] font-black ${
          ok ? "bg-gold-100 text-gold-600" : "bg-line/60 text-ink-soft/60"
        }`}
      >
        {ok ? "✓" : "—"}
      </span>
      <span className={ok ? "text-ink" : "text-ink-soft/70"}>{children}</span>
    </li>
  );
}

function ruleLines(r: Rules, currency: string) {
  return (
    <>
      <Rule ok={!!r.baggage_pieces}>
        {r.baggage_pieces
          ? `${r.baggage_pieces}×${r.baggage_weight_kg ?? 23}kg checked bag${r.baggage_pieces > 1 ? "s" : ""}`
          : "Cabin bag only"}
      </Rule>
      <Rule ok={r.seat_selection === "free"}>
        {r.seat_selection === "free"
          ? "Seat selection included"
          : "Seat selection at extra cost"}
      </Rule>
      <Rule ok={r.refundable === true}>
        {r.refundable ? "Refundable fare" : "Non-refundable fare"}
      </Rule>
      <Rule ok={r.changeable !== false && r.change_fee_minor === 0}>
        {r.changeable === false
          ? "Changes not permitted"
          : r.change_fee_minor === 0
            ? "Free changes"
            : r.change_fee_minor != null
              ? `Changes from ${money(r.change_fee_minor, currency)}`
              : "Changes not included"}
      </Rule>
      {r.priority_boarding === true && (
        <Rule ok>Priority boarding</Rule>
      )}
      {!!r.mileage_pct && <Rule ok>Earn {r.mileage_pct}% miles</Rule>}
    </>
  );
}

function ClassCard({
  f,
  highlight,
}: {
  f: BookingClassSummary;
  highlight: boolean;
}) {
  const rules = f.rules ?? {};
  const cabin = f.cabin !== null ? CABIN[f.cabin] : undefined;
  return (
    <article
      className={`group relative flex h-full flex-col overflow-hidden rounded-3xl border bg-card shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl ${
        highlight ? "border-gold-500 ring-1 ring-gold-500/40" : "border-line"
      }`}
    >
      <div className="relative aspect-[16/10] overflow-hidden bg-navy-100">
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img
          src={fareImageURL(cabin?.image ?? "default")}
          alt={f.name}
          loading="lazy"
          className="size-full object-cover transition duration-700 group-hover:scale-[1.06]"
        />
        {cabin && (
          <span className="absolute left-4 top-4 rounded-full bg-navy-950/85 px-3 py-1 text-[10px] font-black uppercase tracking-[0.14em] text-white backdrop-blur-sm">
            {cabin.label}
          </span>
        )}
        {highlight && (
          <span className="absolute right-4 top-4 rounded-full bg-gold-500 px-3 py-1 text-[10px] font-black uppercase tracking-[0.16em] text-navy-950">
            Best value
          </span>
        )}
      </div>
      <div className="flex flex-1 flex-col p-5 md:p-6">
        <h3 className="font-display text-2xl font-bold text-ink">{f.name}</h3>
        <p className="mt-1.5 text-sm">
          <span className="text-xs font-semibold uppercase tracking-wide text-ink-soft">
            from{" "}
          </span>
          <span className="font-display text-xl font-bold text-gold-600">
            {money(f.fromMinor, f.currency)}
          </span>
        </p>
        <ul className="mt-5 flex flex-1 flex-col gap-2.5 text-[13px] leading-5">
          {ruleLines(rules, f.currency)}
        </ul>
        <Link
          href="/info/fares"
          className="mt-5 inline-flex items-center gap-1 text-sm font-bold text-navy-700 transition hover:text-navy-900"
        >
          Fare details <span aria-hidden>→</span>
        </Link>
      </div>
    </article>
  );
}

/**
 * "Choose your fare" — live booking-class comparison from a real /search
 * on the flagship route. Renders nothing when no offers exist.
 */
export default async function BookingClasses() {
  const classes = await bookingClasses();
  if (classes.length === 0) return null;

  // Spotlight one card — the middle option (cheapest-flex equivalent).
  const highlightCode =
    classes.length > 1
      ? classes[Math.floor(classes.length / 2)].code
      : null;

  return (
    <section className="mx-auto max-w-6xl px-5 py-12 md:py-14 lg:px-8">
      <Reveal>
        <div className="flex flex-wrap items-end justify-between gap-3">
          <div>
            <p className="text-xs font-semibold uppercase tracking-[0.3em] text-gold-500">
              Choose your fare
            </p>
            <h2 className="mt-2 font-display text-3xl font-black text-ink md:text-4xl">
              Same flight, your bundle
            </h2>
            <p className="mt-2 max-w-xl text-sm leading-6 text-ink-soft">
              Pick how much flexibility and baggage your trip needs — prices
              shown are live from today&apos;s cheapest offers.
            </p>
          </div>
          <Link
            href="/info/fares"
            className="text-sm font-semibold text-navy-800 hover:underline"
          >
            Full fare rules →
          </Link>
        </div>
      </Reveal>

      <div
        className={`mt-8 grid gap-5 ${
          classes.length === 1
            ? "md:grid-cols-1 md:max-w-md"
            : classes.length === 2
              ? "md:grid-cols-2 md:max-w-3xl"
              : "md:grid-cols-3"
        }`}
      >
        {classes.map((f) => (
          <Reveal key={f.code} delay={classes.indexOf(f) * 90}>
            <ClassCard f={f} highlight={f.code === highlightCode} />
          </Reveal>
        ))}
      </div>
    </section>
  );
}
