import {
  destinationSectionImageURL,
  type Destination,
  type DestinationSection,
} from "@/lib/api";
import Reveal from "@/components/reveal";
import type { ReactNode } from "react";

type Item = DestinationSection["items"][number];

const LABELS: Record<string, string> = {
  hotels: "Stay",
  culture: "Culture",
  nature: "Nature",
};

function Chip({ label }: { label: string }) {
  return (
    <span className="absolute left-4 top-4 rounded-full bg-navy-950/60 px-3 py-1 text-[10px] font-bold uppercase tracking-[0.18em] text-white backdrop-blur-sm">
      {label}
    </span>
  );
}

function LearnMore({ link }: { link?: string | null }) {
  if (!link) return null;
  return (
    <span className="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-navy-700 transition group-hover:text-navy-900">
      Learn more <span aria-hidden>→</span>
    </span>
  );
}

function ItemImage({
  item,
  aspect,
  alt,
}: {
  item: Item;
  aspect: string;
  alt: string;
}) {
  if (!item.image) return null;
  return (
    <div className={`relative ${aspect} overflow-hidden bg-navy-100`}>
      {/* eslint-disable-next-line @next/next/no-img-element */}
      <img
        src={destinationSectionImageURL(item.image)}
        alt={alt}
        loading="lazy"
        className="size-full object-cover transition duration-700 group-hover:scale-[1.06]"
      />
    </div>
  );
}

function SectionHeader({
  type,
  heading,
  lede,
}: {
  type: string;
  heading: string;
  lede?: string;
}) {
  return (
    <Reveal>
      <p className="text-[11px] font-bold uppercase tracking-[0.28em] text-gold-500">
        {LABELS[type] ?? type}
      </p>
      <h2 className="mt-2.5 font-display text-3xl font-bold text-ink md:text-4xl">
        {heading}
      </h2>
      {lede && (
        <p className="mt-3 max-w-xl text-[15px] leading-relaxed text-ink-soft">
          {lede}
        </p>
      )}
    </Reveal>
  );
}

function SectionShell({
  children,
  id,
}: {
  children: ReactNode;
  id: string;
}) {
  return (
    <section id={id} className="mx-auto max-w-6xl scroll-mt-24 px-5 pb-16 md:pb-20 lg:px-8">
      {children}
    </section>
  );
}

/* ---------- Where to stay ---------- */

function HotelCard({
  item,
  location,
}: {
  item: Item;
  location: string | null;
}) {
  const body = (
    <>
      <ItemImage item={item} aspect="aspect-[16/10]" alt={item.name} />
      <Chip label="Hotel" />
      <div className="flex flex-1 flex-col p-5 md:p-6">
        <h3 className="font-display text-xl font-bold leading-snug text-ink">
          {item.name}
        </h3>
        {location && (
          <p className="mt-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-ink-soft/80">
            {location}
          </p>
        )}
        {item.text && (
          <p className="mt-2.5 text-sm leading-6 text-ink-soft">{item.text}</p>
        )}
        <LearnMore link={item.link} />
      </div>
    </>
  );

  const cls =
    "group relative flex flex-col overflow-hidden rounded-2xl border border-line bg-card shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl";

  return item.link ? (
    <a href={item.link} target="_blank" rel="noopener noreferrer" className={cls}>
      {body}
    </a>
  ) : (
    <article className={cls}>{body}</article>
  );
}

function HotelsSection({ section, d }: { section: DestinationSection; d: Destination }) {
  const location = [d.city?.name, d.city?.country?.name]
    .filter(Boolean)
    .join(", ");
  const cols = section.items.length === 3 ? "lg:grid-cols-3" : "lg:grid-cols-2";
  return (
    <SectionShell id="stay">
      <SectionHeader
        type={section.type}
        heading={section.heading ?? "Where to stay"}
        lede="Hand-picked places to sleep — from landmark hotels to honest local stays."
      />
      <div className={`mt-8 grid gap-6 sm:grid-cols-2 ${cols}`}>
        {section.items.map((item, i) => (
          <Reveal key={item.name} delay={i * 90}>
            <HotelCard item={item} location={location || null} />
          </Reveal>
        ))}
      </div>
    </SectionShell>
  );
}

/* ---------- Culture & people ---------- */

function CultureSection({ section }: { section: DestinationSection }) {
  return (
    <SectionShell id="culture">
      <SectionHeader
        type={section.type}
        heading={section.heading ?? "Culture & people"}
        lede="Living traditions, ceremonies and everyday life — the people behind the place."
      />
      <div className="mt-8 grid gap-6 md:grid-cols-2">
        {section.items.map((item, i) => (
          <Reveal key={item.name} delay={i * 90} className={i % 2 === 1 ? "md:mt-12" : ""}>
            <article className="group relative flex flex-col overflow-hidden rounded-2xl border border-line bg-card shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl">
              <ItemImage item={item} aspect="aspect-[4/3]" alt={item.name} />
              <Chip label="Culture" />
              <div className="flex flex-1 flex-col p-5 md:p-6">
                <h3 className="font-display text-xl font-bold leading-snug text-ink">
                  {item.name}
                </h3>
                {item.text && (
                  <p className="mt-2.5 text-sm leading-6 text-ink-soft">
                    {item.text}
                  </p>
                )}
                <LearnMore link={item.link} />
              </div>
            </article>
          </Reveal>
        ))}
      </div>
    </SectionShell>
  );
}

/* ---------- Nature & escapes ---------- */

function NatureCard({
  item,
  featured,
}: {
  item: Item;
  featured?: boolean;
}) {
  return (
    <article className="group relative flex h-full flex-col overflow-hidden rounded-2xl border border-line bg-card shadow-sm transition duration-300 hover:-translate-y-1 hover:shadow-xl">
      <ItemImage
        item={item}
        aspect={featured ? "aspect-[21/10]" : "aspect-[16/10]"}
        alt={item.name}
      />
      <Chip label="Nature" />
      <div className={`flex flex-1 flex-col ${featured ? "p-6 md:p-7" : "p-5 md:p-6"}`}>
        <h3
          className={`font-display font-bold leading-snug text-ink ${
            featured ? "text-2xl" : "text-xl"
          }`}
        >
          {item.name}
        </h3>
        {item.text && (
          <p
            className={`mt-2.5 text-sm leading-6 text-ink-soft ${
              featured ? "max-w-2xl" : ""
            }`}
          >
            {item.text}
          </p>
        )}
        <LearnMore link={item.link} />
      </div>
    </article>
  );
}

function NatureSection({ section }: { section: DestinationSection }) {
  const items = section.items;
  const wide = items.length >= 3;
  return (
    <SectionShell id="nature">
      <SectionHeader
        type={section.type}
        heading={section.heading ?? "Nature & escapes"}
        lede="Wild country, water and wide skies — the landscapes worth the trip."
      />
      <div
        className={
          items.length === 1
            ? "mt-8"
            : items.length === 2
              ? "mt-8 grid gap-6 md:grid-cols-5"
              : "mt-8 grid gap-6 sm:grid-cols-2"
        }
      >
        {items.map((item, i) => {
          const featured = i === 0 && items.length > 1;
          const span =
            items.length === 2
              ? i === 0
                ? "md:col-span-3"
                : "md:col-span-2"
              : wide && i === 0
                ? "sm:col-span-2"
                : "";
          return (
            <Reveal key={item.name} delay={i * 90} className={span}>
              <NatureCard item={item} featured={featured} />
            </Reveal>
          );
        })}
      </div>
    </SectionShell>
  );
}

/* ---------- Section dispatcher ---------- */

export default function DestinationSections({ d }: { d: Destination }) {
  if (!d.sections?.length) return null;
  return (
    <>
      {d.sections.map((section) => {
        if (section.type === "hotels") {
          return <HotelsSection key={section.type} section={section} d={d} />;
        }
        if (section.type === "culture") {
          return <CultureSection key={section.type} section={section} />;
        }
        if (section.type === "nature") {
          return <NatureSection key={section.type} section={section} />;
        }
        return null;
      })}
    </>
  );
}
