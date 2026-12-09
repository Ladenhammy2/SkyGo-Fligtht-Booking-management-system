import { fareFamilies, type FareFamilySummary } from "@/lib/api-server";
import { money, type FareFamilyOffer } from "@/lib/api";
import Reveal from "@/components/reveal";
import Link from "next/link";

type Rules = NonNullable<FareFamilyOffer["family"]["rules"]>;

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
      <Rule ok={r.change_fee_minor === 0}>
        {r.change_fee_minor === 0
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

function FamilyCard({
  f,
  highlight,
}: {
  f: FareFamilySummary;
  highlight: boolean;
}) {
  const rules = f.rules ?? {};
  return (
    <article
      className={`relative flex h-full flex-col rounded-3xl border bg-card p-6 shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl md:p-7 ${
        highlight ? "border-gold-500 ring-1 ring-gold-500/40" : "border-line"
      }`}
    >
      {highlight && (
        <span className="absolute -top-3 left-6 rounded-full bg-gold-500 px-3 py-1 text-[10px] font-black uppercase tracking-[0.16em] text-navy-950">
          Best value
        </span>
      )}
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
        Family details <span aria-hidden>→</span>
      </Link>
    </article>
  );
}

/**
 * "Choose your fare" — live Saver/Flex/Business comparison from a real
 * /search on the flagship route. Renders nothing when no offers exist.
 */
export default async function FareFamilies() {
  const families = await fareFamilies();
  if (families.length === 0) return null;

  // Spotlight one card — Flex when present, else the middle option.
  const highlightCode =
    families.length > 1
      ? (families.find((f) => f.code === "FLEX") ??
        families[Math.floor(families.length / 2)]
      ).code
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
              Every SkyGo fare is a family — pick how much flexibility and
              baggage your trip needs. Prices shown are live from today&apos;s
              cheapest offers.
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
          families.length === 1
            ? "md:grid-cols-1 md:max-w-md"
            : families.length === 2
              ? "md:grid-cols-2 md:max-w-3xl"
              : "md:grid-cols-3"
        }`}
      >
        {families.map((f) => (
          <Reveal key={f.code} delay={families.indexOf(f) * 90}>
            <FamilyCard f={f} highlight={f.code === highlightCode} />
          </Reveal>
        ))}
      </div>
    </section>
  );
}
