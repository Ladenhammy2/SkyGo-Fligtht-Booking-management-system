import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { Airport, City, Destination } from "@/api/types";

const pick = z.object({ id: z.number(), label: z.string() });
const mediaPick = z.object({ id: z.number(), url: z.string() }).nullable();

const schema = z.object({
  airport: pick,
  city: pick.nullable(),
  slug: z.string().regex(/^[a-z0-9]+(?:-[a-z0-9]+)*$/, "lowercase-slug-only"),
  name: z.string().min(1, "Name is required"),
  summary: z.string().nullable().optional(),
  hero: mediaPick.optional(),
  seo_title: z.string().max(160).nullable().optional(),
  seo_description: z.string().max(255).nullable().optional(),
  published: z.boolean(),
  featured_order: z.coerce.number().int().min(0),
  visible_from: z.string().nullable().optional(),
  visible_until: z.string().nullable().optional(),
});

const columns: ColumnDef<Destination>[] = [
  {
    id: "hero",
    header: "",
    enableSorting: false,
    cell: ({ row }) =>
      row.original.hero ? (
        <img src={row.original.hero.urls.sm} alt={row.original.name} className="h-10 w-16 rounded object-cover" />
      ) : (
        <span className="flex h-10 w-16 items-center justify-center rounded bg-(--color-app-bg) text-xs text-(--color-text-muted)">
          no img
        </span>
      ),
  },
  { accessorKey: "name", header: "Destination" },
  { accessorKey: "slug", header: "Slug" },
  {
    accessorKey: "airport",
    header: "Airport",
    enableSorting: false,
    cell: ({ row }) => (row.original.airport ? row.original.airport.iata_code : "—"),
  },
  { accessorKey: "featured_order", header: "Order" },
  {
    accessorKey: "published",
    header: "Published",
    cell: ({ row }) => <StatusBadge status={row.original.published ? "active" : "inactive"} />,
  },
  {
    id: "window",
    header: "Window",
    enableSorting: false,
    cell: ({ row }) => {
      const f = row.original.visible_from, u = row.original.visible_until;
      if (!f && !u) return <span className="text-xs text-(--color-text-muted)">always</span>;
      return (
        <span className="text-xs text-(--color-text-muted)">
          {f ? f.slice(0, 10) : "…"} → {u ? u.slice(0, 10) : "…"}
        </span>
      );
    },
  },
];

const config: CrudConfig<Destination> = {
  resource: "/admin/destinations",
  columns,
  schema,
  empty: {
    airport: null, city: null, slug: "", name: "", summary: "",
    hero: null, seo_title: "", seo_description: "", published: false, featured_order: 0,
    visible_from: "", visible_until: "",
  },
  fields: [
    {
      name: "airport",
      label: "Airport",
      type: "search",
      endpoint: "/admin/airports",
      getLabel: (a: Airport) => `${a.iata_code} — ${a.name}`,
      getHint: (a: Airport) => a.municipality ?? undefined,
      required: true,
      half: true,
    },
    {
      name: "city",
      label: "City",
      type: "search",
      endpoint: "/admin/cities",
      getLabel: (c: City) => c.name,
      getHint: (c: City) => c.country?.name,
      half: true,
    },
    { name: "name", label: "Name", type: "text", required: true, placeholder: "Nairobi" },
    { name: "slug", label: "Slug", type: "text", required: true, placeholder: "nairobi" },
    { name: "summary", label: "Summary", type: "textarea" },
    { name: "hero", label: "Hero image", type: "media" },
    { name: "seo_title", label: "SEO title", type: "text" },
    { name: "seo_description", label: "SEO description", type: "textarea" },
    { name: "published", label: "Published", type: "checkbox", half: true },
    { name: "featured_order", label: "Featured order", type: "number", half: true },
    { name: "visible_from", label: "Visible from (UTC)", type: "datetime", half: true },
    { name: "visible_until", label: "Visible until (UTC)", type: "datetime", half: true },
  ],
  toForm: (d) => ({
    airport: d.airport ? { id: d.airport.id, label: `${d.airport.iata_code} — ${d.airport.name}` } : null,
    city: d.city ? { id: d.city.id, label: d.city.name } : null,
    slug: d.slug,
    name: d.name,
    summary: d.summary ?? "",
    hero: d.hero ? { id: d.hero.id, url: d.hero.urls.sm } : null,
    seo_title: d.seo_title ?? "",
    seo_description: d.seo_description ?? "",
    published: d.published,
    featured_order: d.featured_order,
    visible_from: d.visible_from ? d.visible_from.slice(0, 16) : "",
    visible_until: d.visible_until ? d.visible_until.slice(0, 16) : "",
  }),
  toPayload: (v) => ({
    airport_id: (v.airport as { id: number }).id,
    city_id: (v.city as { id: number } | null)?.id ?? null,
    slug: v.slug,
    name: v.name,
    summary: v.summary ?? null,
    hero_media_id: (v.hero as { id: number } | null)?.id ?? null,
    seo_title: v.seo_title ?? null,
    seo_description: v.seo_description ?? null,
    published: v.published,
    featured_order: v.featured_order,
    visible_from: typeof v.visible_from === "string" && v.visible_from ? new Date(v.visible_from).toISOString() : null,
    visible_until: typeof v.visible_until === "string" && v.visible_until ? new Date(v.visible_until).toISOString() : null,
  }),
};

export default function DestinationsPage() {
  return <CrudPage title="Destinations" config={config} />;
}
