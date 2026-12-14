import { cacheLife, cacheTag } from "next/cache";
import {
  get,
  searchFlights,
  type ClassRules,
  type Destination,
  type ExtraShowcaseItem,
} from "./api";

/** Server-only cached reads (Cache Components). */

export async function destinations(): Promise<Destination[]> {
  "use cache";
  cacheLife("minutes");
  cacheTag("destinations");
  const r = await get<{ data: Destination[] }>(`/destinations`);
  return r.data;
}

export async function destination(slug: string): Promise<Destination> {
  "use cache";
  cacheLife("minutes");
  cacheTag("destinations");
  const r = await get<{ data: Destination }>(`/destinations/${slug}`);
  return r.data;
}

/** Prefilled departure date for "book flights" links — next week, stable per day. */
export async function nextDepartureDate(): Promise<string> {
  "use cache";
  cacheLife("days");
  return new Date(Date.now() + 9 * 864e5).toISOString().slice(0, 10);
}

// ─── Phase 14: CMS reads (server-cached; API also caches via version keys) ──

import type { CmsContent } from "./api";

export async function cmsList(type: "banner" | "offer" | "faq"): Promise<CmsContent[]> {
  "use cache";
  cacheLife("minutes");
  cacheTag("cms");
  try {
    const r = await get<{ data: CmsContent[] }>(`/cms/${type}`);
    return r.data;
  } catch {
    return [];
  }
}

export async function cmsPage(slug: string): Promise<CmsContent | null> {
  "use cache";
  cacheLife("minutes");
  cacheTag("cms");
  try {
    const r = await get<{ data: CmsContent }>(`/cms/pages/${slug}`);
    return r.data;
  } catch {
    return null;
  }
}

export type BookingClassSummary = {
  code: string;
  name: string;
  cabin: string | null;
  rules: ClassRules | null;
  fromMinor: number;
  currency: string;
};

/**
 * Distinct booking classes with their cheapest offer, lifted from a real
 * /search on JUB→DXB — the flagship route whose 738 carries all three
 * cabins (single-cabin routes return only the economy classes). The date
 * comes from the next published departure on the timetable, not a fixed
 * offset — SK501 doesn't fly daily, so a hardcoded offset lands on empty
 * days. Returns [] when nothing is bookable — callers render nothing
 * rather than fake tiers.
 */
export async function bookingClasses(): Promise<BookingClassSummary[]> {
  "use cache";
  cacheLife("hours");
  cacheTag("booking-classes");
  try {
    const from = new Date().toISOString().slice(0, 10);
    const to = new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10);
    const tt = await get<{ data: { dep_at_utc: string }[] }>(
      `/timetable?origin=JUB&destination=DXB&from=${from}&to=${to}&per_page=1`,
    );
    const date = tt.data[0]?.dep_at_utc.slice(0, 10);
    if (date === undefined) return [];
    const r = await searchFlights({
      origin: "JUB",
      destination: "DXB",
      date,
      pax: { ADT: 1, CHD: 0, INF: 0 },
    });
    const byCode = new Map<string, BookingClassSummary>();
    for (const leg of r.data.outbound) {
      for (const o of leg.offers) {
        const cur = byCode.get(o.booking_class.code);
        if (!cur || o.total_minor < cur.fromMinor) {
          byCode.set(o.booking_class.code, {
            code: o.booking_class.code,
            name: o.booking_class.name,
            cabin: o.booking_class.cabin ?? null,
            rules: o.booking_class.rules,
            fromMinor: o.total_minor,
            currency: o.currency_code,
          });
        }
      }
    }
    return [...byCode.values()].sort((a, b) => a.fromMinor - b.fromMinor);
  } catch {
    return [];
  }
}

/**
 * Public extras showcase — sellable products with "from" prices straight
 * from the catalogue (no booking needed). [] on failure → render nothing.
 */
export async function extrasShowcase(): Promise<ExtraShowcaseItem[]> {
  "use cache";
  cacheLife("hours");
  cacheTag("extras");
  try {
    const r = await get<{ data: ExtraShowcaseItem[] }>(`/extras`);
    return r.data;
  } catch {
    return [];
  }
}
