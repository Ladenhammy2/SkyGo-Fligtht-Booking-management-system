import { cacheLife, cacheTag } from "next/cache";
import { get, type Destination } from "./api";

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
