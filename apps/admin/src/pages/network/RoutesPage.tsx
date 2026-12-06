import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { Airport, NetworkRoute } from "@/api/types";

const pick = z.object({ id: z.number(), label: z.string() });
const optNum = () => z.union([z.literal(""), z.coerce.number()]).nullable().optional();

const schema = z.object({
  origin: pick,
  destination: pick,
  distance_nm: optNum(),
  status: z.enum(["active", "inactive"]),
});

const airportLabel = (a: Airport): string => `${a.iata_code} — ${a.name}`;
const airportHint = (a: Airport): string | undefined => a.city?.name ?? a.municipality ?? undefined;

const columns: ColumnDef<NetworkRoute>[] = [
  {
    id: "route",
    header: "Route",
    cell: ({ row }) => (
      <span className="font-semibold">
        {row.original.origin?.iata_code ?? "?"} → {row.original.destination?.iata_code ?? "?"}
      </span>
    ),
  },
  { accessorKey: "origin.name", header: "Origin", cell: ({ row }) => row.original.origin?.name ?? "—" },
  { accessorKey: "destination.name", header: "Destination", cell: ({ row }) => row.original.destination?.name ?? "—" },
  { accessorKey: "distance_nm", header: "NM", cell: ({ row }) => row.original.distance_nm ?? "—" },
  { accessorKey: "schedules_count", header: "Schedules", cell: ({ row }) => row.original.schedules_count ?? 0 },
  { accessorKey: "status", header: "Status", cell: ({ row }) => <StatusBadge status={row.original.status} /> },
];

const config: CrudConfig<NetworkRoute> = {
  resource: "/admin/routes",
  columns,
  schema,
  searchPlaceholder: "IATA pair, airport name…",
  empty: { origin: null, destination: null, distance_nm: "", status: "active" },
  fields: [
    {
      name: "origin", label: "Origin airport", type: "search", required: true, half: true,
      endpoint: "/admin/airports", getLabel: airportLabel, getHint: airportHint,
    },
    {
      name: "destination", label: "Destination airport", type: "search", required: true, half: true,
      endpoint: "/admin/airports", getLabel: airportLabel, getHint: airportHint,
    },
    { name: "distance_nm", label: "Distance (NM)", type: "number", half: true },
    {
      name: "status", label: "Status", type: "select", required: true, half: true,
      options: [
        { value: "active", label: "Active" },
        { value: "inactive", label: "Inactive" },
      ],
    },
  ],
  toForm: (r) => ({
    origin: r.origin ? { id: r.origin.id, label: airportLabel(r.origin) } : { id: r.origin_airport_id, label: `#${String(r.origin_airport_id)}` },
    destination: r.destination ? { id: r.destination.id, label: airportLabel(r.destination) } : { id: r.destination_airport_id, label: `#${String(r.destination_airport_id)}` },
    distance_nm: r.distance_nm ?? "",
    status: r.status,
  }),
  toPayload: (v) => ({
    origin_airport_id: (v.origin as { id: number }).id,
    destination_airport_id: (v.destination as { id: number }).id,
    distance_nm: v.distance_nm,
    status: v.status,
  }),
};

export default function RoutesPage() {
  return <CrudPage title="Routes" config={config} />;
}
