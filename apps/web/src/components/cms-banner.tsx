import { cmsList } from "@/lib/api-server";
import Link from "next/link";

/**
 * Live CMS banner strip — renders the highest-priority published banner,
 * or nothing at all when no banner is live. Server-cached; publishes land
 * on the next cache window (CMS writes bump the API cache immediately).
 */
export default async function CmsBanner() {
  const banners = await cmsList("banner");
  const top = banners[0];
  if (top === undefined) return null;

  const p = top.payload ?? {};

  return (
    <section className="px-3 pt-3 md:px-5">
      <div className="mx-auto flex max-w-6xl items-center gap-4 rounded-2xl bg-navy-900 px-6 py-4 text-white">
        {p.tag !== undefined && p.tag !== "" && (
          <span className="shrink-0 rounded-full bg-gold-500 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-navy-950">
            {p.tag}
          </span>
        )}
        <div className="min-w-0 flex-1">
          <p className="truncate text-sm font-bold">{top.title}</p>
          {p.subtitle !== undefined && p.subtitle !== "" && (
            <p className="truncate text-xs text-white/70">{p.subtitle}</p>
          )}
        </div>
        {p.cta_url !== undefined && p.cta_url !== "" && (
          <Link
            href={p.cta_url}
            className="shrink-0 rounded-lg bg-white px-4 py-2 text-xs font-bold text-navy-950"
          >
            {p.cta_label ?? "Learn more"}
          </Link>
        )}
      </div>
    </section>
  );
}
