import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { AircraftType } from "@/api/types";

const optNum = () => z.union([z.literal(""), z.coerce.number()]).nullable().optional();

const schema = z.object({
  iata_code: z.string().min(1).max(3).toUpperCase(),
  icao_code: z.union([z.literal(""), z.string().max(4).toUpperCase()]).optional(),
  manufacturer: z.string().min(1, "Manufacturer is required"),
  name: z.string().min(1, "Name is required"),
  typical_seats: optNum(),
  mtow_kg: optNum(),
  range_km: optNum(),
  cruise_speed_kmh: optNum(),
  status: z.enum(["active", "inactive"]),
});

const columns: ColumnDef<AircraftType>[] = [
  { accessorKey: "iata_code", header: "IATA" },
  { accessorKey: "icao_code", header: "ICAO", cell: ({ row }) => row.original.icao_code ?? "—" },
  { accessorKey: "manufacturer", header: "Manufacturer" },
  { accessorKey: "name", header: "Type" },
  { accessorKey: "typical_seats", header: "Seats", cell: ({ row }) => row.original.typical_seats ?? "—" },
  { accessorKey: "aircraft_count", header: "In fleet", cell: ({ row }) => row.original.aircraft_count ?? 0 },
  { accessorKey: "status", header: "Status", cell: ({ row }) => <StatusBadge status={row.original.status} /> },
];

const config: CrudConfig<AircraftType> = {
  resource: "/admin/aircraft-types",
  columns,
  schema,
  searchPlaceholder: "IATA, name, manufacturer…",
  empty: {
    iata_code: "", icao_code: "", manufacturer: "", name: "",
    typical_seats: "", mtow_kg: "", range_km: "", cruise_speed_kmh: "", status: "active",
  },
  fields: [
    { name: "iata_code", label: "IATA code", type: "text", required: true, half: true, placeholder: "738" },
    { name: "icao_code", label: "ICAO code", type: "text", half: true, placeholder: "B738" },
    { name: "manufacturer", label: "Manufacturer", type: "text", required: true, half: true, placeholder: "Boeing" },
    { name: "name", label: "Type name", type: "text", required: true, half: true, placeholder: "Boeing 737-800" },
    { name: "typical_seats", label: "Typical seats", type: "number", half: true },
    { name: "mtow_kg", label: "MTOW (kg)", type: "number", half: true },
    { name: "range_km", label: "Range (km)", type: "number", half: true },
    { name: "cruise_speed_kmh", label: "Cruise (km/h)", type: "number", half: true },
    {
      name: "status", label: "Status", type: "select", required: true,
      options: [
        { value: "active", label: "Active" },
        { value: "inactive", label: "Inactive" },
      ],
    },
  ],
};

export default function AircraftTypesPage() {
  return <CrudPage title="Aircraft Types" config={config} />;
}
