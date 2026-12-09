import { cacheLife, cacheTag } from "next/cache";
import {
  get,
  searchFlights,
  type Destination,
  type ExtraShowcaseItem,
  type FareFamilyOffer,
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

export type FareFamilySummary = {
  code: string;
  name: string;
  rules: FareFamilyOffer["family"]["rules"];
  fromMinor: number;
  currency: string;
};

/**
 * Distinct fare families with their cheapest offer, lifted from a real
 * /search on JUB→DXB — the flagship route whose 738 carries all three
 * cabins (single-cabin routes return only Saver/Flex). Returns [] when
 * nothing is bookable — callers render nothing rather than fake families.
 */
export async function fareFamilies(): Promise<FareFamilySummary[]> {
  "use cache";
  cacheLife("hours");
  cacheTag("fare-families");
  try {
    const date = new Date(Date.now() + 9 * 864e5).toISOString().slice(0, 10);
    const r = await searchFlights({
      origin: "JUB",
      destination: "DXB",
      date,
      pax: { ADT: 1, CHD: 0, INF: 0 },
    });
    const byCode = new Map<string, FareFamilySummary>();
    for (const leg of r.data.outbound) {
      for (const o of leg.offers) {
        const cur = byCode.get(o.family.code);
        if (!cur || o.total_minor < cur.fromMinor) {
          byCode.set(o.family.code, {
            code: o.family.code,
            name: o.family.name,
            rules: o.family.rules,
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
