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
