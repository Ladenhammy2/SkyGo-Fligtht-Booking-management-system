import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { Link } from "react-router-dom";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { Aircraft, AircraftType, Airport, Branch, SeatMapTemplate } from "@/api/types";

const pick = z.object({ id: z.number(), label: z.string() });
const optPick = pick.nullable().optional();
const optNum = () => z.union([z.literal(""), z.coerce.number()]).nullable().optional();

const schema = z.object({
  registration: z.string().min(3).max(12).regex(/^[A-Z0-9-]+$/i, "Letters, digits and hyphens"),
  name: z.string().nullable().optional(),
  operator: z.string().nullable().optional(),
  aircraft_type: pick,
  seat_map_template: optPick,
  base_airport: optPick,
  branch: optPick,
  status: z.enum(["active", "maintenance", "stored"]),
  serial_number: z.string().nullable().optional(),
  manufacture_year: optNum(),
  flight_hours_total: optNum(),
  flight_cycles_total: optNum(),
});

const columns: ColumnDef<Aircraft>[] = [
  {
    accessorKey: "registration",
    header: "Registration",
    cell: ({ row }) => (
      <Link
        to={`/fleet/aircraft/${String(row.original.id)}`}
        className="font-semibold text-(--color-admin-accent) hover:underline"
      >
        {row.original.registration}
      </Link>
    ),
  },
  { accessorKey: "name", header: "Name", cell: ({ row }) => row.original.name ?? "—" },
  {
    accessorKey: "aircraft_type",
    header: "Type",
    cell: ({ row }) => row.original.aircraft_type?.iata_code ?? "—",
  },
  {
    accessorKey: "base_airport",
    header: "Base",
    cell: ({ row }) => row.original.base_airport?.iata_code ?? "—",
  },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const config: CrudConfig<Aircraft> = {
  resource: "/admin/aircraft",
  columns,
  schema,
  searchPlaceholder: "Registration, name, operator…",
  empty: {
    registration: "", name: "", operator: "SkyGo Airways",
    aircraft_type: null, seat_map_template: null, base_airport: null, branch: null,
    status: "active", serial_number: "", manufacture_year: "",
    flight_hours_total: "", flight_cycles_total: "",
  },
  toForm: (row) => ({
    registration: row.registration,
    name: row.name ?? "",
    operator: row.operator ?? "",
    aircraft_type: row.aircraft_type
      ? { id: row.aircraft_type.id, label: `${row.aircraft_type.iata_code} — ${row.aircraft_type.name}` }
      : (row.aircraft_type_id ? { id: row.aircraft_type_id, label: `#${String(row.aircraft_type_id)}` } : null),
    seat_map_template: row.seat_map_template
      ? { id: row.seat_map_template.id, label: `${row.seat_map_template.name} v${String(row.seat_map_template.version)}` }
      : null,
    base_airport: row.base_airport
      ? { id: row.base_airport.id, label: `${row.base_airport.iata_code} — ${row.base_airport.name}` }
      : null,
    branch: row.branch_id ? { id: row.branch_id, label: `Branch #${String(row.branch_id)}` } : null,
    status: row.status,
    serial_number: row.serial_number ?? "",
    manufacture_year: row.manufacture_year ?? "",
    flight_hours_total: row.flight_hours_total,
    flight_cycles_total: row.flight_cycles_total,
  }),
  toPayload: (v) => {
    const pick2id = (key: string): number | null => {
      const val = v[key] as { id: number } | null | undefined;
      return val?.id ?? null;
    };
    return {
      registration: typeof v.registration === "string" ? v.registration.toUpperCase() : "",
      name: v.name ?? null,
      operator: v.operator ?? null,
      aircraft_type_id: pick2id("aircraft_type"),
      seat_map_template_id: pick2id("seat_map_template"),
      base_airport_id: pick2id("base_airport"),
      branch_id: pick2id("branch"),
      status: v.status,
      serial_number: v.serial_number ?? null,
      manufacture_year: v.manufacture_year === "" ? null : v.manufacture_year,
      flight_hours_total: v.flight_hours_total === "" ? 0 : v.flight_hours_total,
      flight_cycles_total: v.flight_cycles_total === "" ? 0 : v.flight_cycles_total,
    };
  },
  fields: [
    { name: "registration", label: "Registration", type: "text", required: true, half: true, placeholder: "5X-SKY" },
    { name: "name", label: "Name", type: "text", half: true, placeholder: "Spirit of Juba" },
    {
      name: "aircraft_type", label: "Aircraft type", type: "search", required: true,
      endpoint: "/admin/aircraft-types",
      getLabel: (t: AircraftType) => `${t.iata_code} — ${t.name}`,
      getHint: (t: AircraftType) => t.manufacturer,
    },
    {
      name: "seat_map_template", label: "Seat map template", type: "search",
      endpoint: "/admin/seat-map-templates?status=active",
      getLabel: (t: SeatMapTemplate) => `${t.name} v${String(t.version)}`,
      getHint: (t: SeatMapTemplate) => t.aircraft_type?.iata_code,
    },
    {
      name: "base_airport", label: "Base airport", type: "search",
      endpoint: "/airports/autocomplete", endpointIsAutocomplete: true,
      getLabel: (a: Airport) => `${a.iata_code} — ${a.name}`,
      getHint: (a: Airport) => a.municipality ?? undefined,
    },
    {
      name: "branch", label: "Branch", type: "search",
      endpoint: "/branches",
      getLabel: (b: Branch) => b.name,
      getHint: (b: Branch) => b.code,
    },
    { name: "operator", label: "Operator", type: "text", half: true },
    {
      name: "status", label: "Status", type: "select", required: true, half: true,
      options: [
        { value: "active", label: "Active" },
        { value: "maintenance", label: "Maintenance" },
        { value: "stored", label: "Stored" },
      ],
    },
    { name: "serial_number", label: "Serial number", type: "text", half: true },
    { name: "manufacture_year", label: "Manufacture year", type: "number", half: true },
    { name: "flight_hours_total", label: "Flight hours", type: "number", half: true },
    { name: "flight_cycles_total", label: "Flight cycles", type: "number", half: true },
  ],
};

export default function FleetPage() {
  return <CrudPage title="Fleet" config={config} />;
}
