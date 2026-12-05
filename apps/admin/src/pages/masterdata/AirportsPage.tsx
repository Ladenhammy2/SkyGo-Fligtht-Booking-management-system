import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { Airport, City } from "@/api/types";

const pick = z.object({ id: z.number(), label: z.string() });
const optNum = () => z.union([z.literal(""), z.coerce.number()]).nullable().optional();

const schema = z.object({
  city: pick.nullable(),
  municipality: z.string().nullable().optional(),
  iata_code: z.string().length(3).toUpperCase(),
  icao_code: z.union([z.literal(""), z.string().length(4).toUpperCase()]).optional(),
  name: z.string().min(1, "Name is required"),
  timezone: z.string().nullable().optional(),
  latitude: z.union([z.literal(""), z.coerce.number().min(-90).max(90)]).optional(),
  longitude: z.union([z.literal(""), z.coerce.number().min(-180).max(180)]).optional(),
  elevation_ft: optNum(),
  terminals: optNum(),
  status: z.enum(["active", "inactive"]),
});

const columns: ColumnDef<Airport>[] = [
  { accessorKey: "iata_code", header: "IATA" },
  { accessorKey: "icao_code", header: "ICAO", cell: ({ row }) => row.original.icao_code ?? "—" },
  { accessorKey: "name", header: "Airport" },
  { accessorKey: "municipality", header: "City", cell: ({ row }) => row.original.municipality ?? row.original.city?.name ?? "—" },
  { accessorKey: "timezone", header: "Timezone", cell: ({ row }) => row.original.timezone ?? "—" },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const config: CrudConfig<Airport> = {
  resource: "/admin/airports",
  columns,
  schema,
  searchPlaceholder: "IATA, name, city…",
  empty: {
    city: null, municipality: "", iata_code: "", icao_code: "", name: "",
    timezone: "", latitude: "", longitude: "", elevation_ft: "", terminals: "", status: "active",
  },
  fields: [
    { name: "iata_code", label: "IATA code", type: "text", required: true, half: true, placeholder: "JUB" },
    { name: "icao_code", label: "ICAO code", type: "text", half: true, placeholder: "HJJJ" },
    { name: "name", label: "Airport name", type: "text", required: true, placeholder: "Juba International Airport" },
    {
      name: "city",
      label: "City",
      type: "search",
      endpoint: "/admin/cities",
      getLabel: (c: City) => c.name,
      getHint: (c: City) => c.country?.name,
      half: true,
    },
    { name: "municipality", label: "Municipality", type: "text", half: true, placeholder: "Juba" },
    { name: "timezone", label: "IANA timezone", type: "text", half: true, placeholder: "Africa/Juba" },
    { name: "elevation_ft", label: "Elevation (ft)", type: "number", half: true },
    { name: "latitude", label: "Latitude", type: "number", half: true },
    { name: "longitude", label: "Longitude", type: "number", half: true },
    { name: "terminals", label: "Terminals", type: "number", half: true },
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
  toForm: (a) => ({
    city: a.city ? { id: a.city.id, label: a.city.name } : null,
    municipality: a.municipality ?? "",
    iata_code: a.iata_code,
    icao_code: a.icao_code ?? "",
    name: a.name,
    timezone: a.timezone ?? "",
    latitude: a.latitude ?? "",
    longitude: a.longitude ?? "",
    elevation_ft: a.elevation_ft ?? "",
    terminals: a.terminals ?? "",
    status: a.status,
  }),
  toPayload: (v) => ({
    ...v,
    city_id: (v.city as { id: number } | null)?.id ?? null,
    city: undefined,
    municipality: v.municipality ?? null,
    icao_code: v.icao_code ?? null,
    timezone: v.timezone ?? null,
    latitude: v.latitude,
    longitude: v.longitude,
    elevation_ft: v.elevation_ft,
    terminals: v.terminals,
  }),
};

export default function AirportsPage() {
  return <CrudPage title="Airports" config={config} />;
}
