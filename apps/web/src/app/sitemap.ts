import { destinations } from "@/lib/api-server";
import type { MetadataRoute } from "next";

const BASE = process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3001";

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const staticRoutes: MetadataRoute.Sitemap = [
    "",
    "/destinations",
    "/timetable",
    "/status",
    "/offers",
    "/route-map",
    "/manage",
    "/checkin",
    "/matrix",
  ].map((p) => ({
    url: `${BASE}${p}`,
    changeFrequency: p === "" ? "daily" : "weekly",
    priority: p === "" ? 1 : 0.7,
  }));

  let destRoutes: MetadataRoute.Sitemap = [];
  try {
    destRoutes = (await destinations())
      .filter((d) => d.published)
      .map((d) => ({
        url: `${BASE}/destinations/${d.slug}`,
        changeFrequency: "weekly" as const,
        priority: 0.8,
      }));
  } catch {
    destRoutes = [];
  }

  return [...staticRoutes, ...destRoutes];
}
