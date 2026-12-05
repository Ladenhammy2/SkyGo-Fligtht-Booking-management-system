import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { City, Country } from "@/api/types";

const pick = z.object({ id: z.number(), label: z.string() });

const schema = z.object({
  country: pick.nullable(),
  name: z.string().min(1, "Name is required"),
  timezone: z.string().nullable().optional(),
  latitude: z.union([z.literal(""), z.coerce.number().min(-90).max(90)]).optional(),
  longitude: z.union([z.literal(""), z.coerce.number().min(-180).max(180)]).optional(),
  status: z.enum(["active", "inactive"]),
});

const columns: ColumnDef<City>[] = [
  { accessorKey: "name", header: "City" },
  {
    accessorKey: "country",
    header: "Country",
    enableSorting: false,
    cell: ({ row }) => row.original.country?.name ?? "—",
  },
  { accessorKey: "timezone", header: "Timezone", cell: ({ row }) => row.original.timezone ?? "—" },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const config: CrudConfig<City> = {
  resource: "/admin/cities",
  columns,
  schema,
  empty: { country: null, name: "", timezone: "", latitude: "", longitude: "", status: "active" },
  fields: [
    {
      name: "country",
      label: "Country",
      type: "search",
      endpoint: "/admin/countries",
      getLabel: (c: Country) => `${c.name} (${c.iso2})`,
      getHint: (c: Country) => c.phone_code ?? undefined,
      required: true,
    },
    { name: "name", label: "City name", type: "text", required: true, placeholder: "Juba" },
    { name: "timezone", label: "IANA timezone", type: "text", half: true, placeholder: "Africa/Juba" },
    { name: "latitude", label: "Latitude", type: "number", half: true, placeholder: "4.8594" },
    { name: "longitude", label: "Longitude", type: "number", half: true, placeholder: "31.5712" },
    {
      name: "status",
      label: "Status",
      type: "select",
      half: true,
      options: [
        { value: "active", label: "Active" },
        { value: "inactive", label: "Inactive" },
      ],
    },
  ],
  toForm: (c) => ({
    country: c.country ? { id: c.country.id, label: c.country.name } : null,
    name: c.name,
    timezone: c.timezone ?? "",
    latitude: c.latitude ?? "",
    longitude: c.longitude ?? "",
    status: c.status,
  }),
  toPayload: (v) => ({
    country_id: (v.country as { id: number } | null)?.id ?? null,
    name: v.name,
    timezone: v.timezone ?? null,
    latitude: v.latitude,
    longitude: v.longitude,
    status: v.status,
  }),
};

export default function CitiesPage() {
  return <CrudPage title="Cities" config={config} />;
}
