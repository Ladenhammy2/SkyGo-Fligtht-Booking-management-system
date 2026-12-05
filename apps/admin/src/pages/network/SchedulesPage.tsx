import { useState } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { CalendarClock, Eye, RefreshCw } from "lucide-react";
import { z } from "zod";
import { ApiError } from "@/api/client";
import {
  useGenerateFlights,
  usePreviewRegenerate,
  useRegenerateSchedule,
} from "@/api/hooks";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import { Button } from "@/components/ui";
import type { Aircraft, AircraftType, NetworkRoute, RegenPreview, Schedule } from "@/api/types";

const pick = z.object({ id: z.number(), label: z.string() });
const optNum = () => z.union([z.literal(""), z.coerce.number()]).nullable().optional();

const schema = z.object({
  route: pick,
  aircraft_type: pick,
  aircraft: pick.nullable(),
  flight_number: z.string().min(2).max(8).toUpperCase(),
  days_of_week: z.string().min(1, "Comma-separated ISO days, e.g. 1,3,5"),
  valid_from: z.string().min(8),
  valid_to: z.string().min(8),
  dep_time_local: z.string().min(4),
  arr_time_local: z.string().min(4),
  arr_day_offset: z.union([z.literal(""), z.coerce.number().int().min(0).max(2)]),
  turnaround_minutes: optNum(),
  status: z.enum(["draft", "active", "suspended"]),
});

const DOW_NAMES = ["", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
const dowLabel = (days: number[]): string => days.map((d) => DOW_NAMES[d] ?? String(d)).join(" ");

const routeLabel = (r: NetworkRoute): string =>
  `${r.origin?.iata_code ?? "?"} → ${r.destination?.iata_code ?? "?"}`;
const routeHint = (r: NetworkRoute): string | undefined =>
  r.destination?.name ?? undefined;
const typeLabel = (t: AircraftType): string => `${t.iata_code} — ${t.name}`;
const acLabel = (a: Aircraft): string => a.registration;

function ScheduleActions({ schedule }: { schedule: Schedule }) {
  const [preview, setPreview] = useState<RegenPreview | null>(null);
  const [msg, setMsg] = useState<string | null>(null);
  const generate = useGenerateFlights(schedule.id);
  const previewRegen = usePreviewRegenerate(schedule.id);
  const regenerate = useRegenerateSchedule(schedule.id);

  const onGenerate = () => {
    setMsg(null);
    generate.mutate(
      {},
      {
        onSuccess: (r) => { setMsg(`+${String(r.created)} flights (${String(r.skipped)} skipped)`); },
        onError: (e) => { setMsg(e instanceof ApiError ? e.message : "Generation failed"); },
      },
    );
  };

  const onPreview = () => {
    setMsg(null);
    previewRegen.mutate(undefined, {
      onSuccess: setPreview,
      onError: (e) => { setMsg(e instanceof ApiError ? e.message : "Preview failed"); },
    });
  };

  const onRegenerate = () => {
    regenerate.mutate(undefined, {
      onSuccess: () => { setPreview(null); },
      onError: (e) => { setMsg(e instanceof ApiError ? e.message : "Regeneration failed"); },
    });
  };

  return (
    <div className="space-y-2 text-xs">
      <div className="flex gap-1">
        <Button type="button" variant="ghost" onClick={onGenerate}
          disabled={generate.isPending || schedule.status !== "active"}
          title="Generate flights over the horizon">
          <CalendarClock className="mr-1 h-3 w-3" />Generate
        </Button>
        <Button type="button" variant="ghost" onClick={onPreview}
          disabled={previewRegen.isPending} title="Preview regeneration impact">
          <Eye className="mr-1 h-3 w-3" />Preview
        </Button>
      </div>
      {msg && <p className="text-(--color-admin-muted)">{msg}</p>}
      {preview && (
        <div className="rounded-lg border border-amber-300 bg-amber-50 p-2 text-amber-800">
          <p>
            +{String(preview.to_create.length)} create · −{String(preview.to_remove.length)} remove ·{" "}
            {String(preview.protected.length)} protected
          </p>
          <Button type="button" className="mt-1" onClick={onRegenerate}
            disabled={regenerate.isPending}>
            <RefreshCw className="mr-1 h-3 w-3" />
            {regenerate.isPending ? "Applying…" : "Apply regenerate"}
          </Button>
        </div>
      )}
    </div>
  );
}

const columns: ColumnDef<Schedule>[] = [
  { accessorKey: "flight_number", header: "Flight #" },
  {
    id: "route",
    header: "Route",
    cell: ({ row }) => routeLabel(row.original.route ?? {
      id: 0, origin_airport_id: 0, destination_airport_id: 0,
      origin: null, destination: null, distance_nm: null,
      status: "active", created_at: null,
    }),
  },
  {
    id: "days",
    header: "Days",
    cell: ({ row }) => dowLabel(row.original.days_of_week),
  },
  {
    id: "times",
    header: "Local times",
    cell: ({ row }) =>
      `${row.original.dep_time_local} → ${row.original.arr_time_local}${row.original.arr_day_offset > 0 ? `+${String(row.original.arr_day_offset)}` : ""}`,
  },
  {
    id: "validity",
    header: "Validity",
    cell: ({ row }) => `${row.original.valid_from} → ${row.original.valid_to}`,
  },
  { accessorKey: "aircraft_type.iata_code", header: "Type", cell: ({ row }) => row.original.aircraft_type?.iata_code ?? "—" },
  { accessorKey: "flights_count", header: "Flights", cell: ({ row }) => row.original.flights_count ?? 0 },
  { accessorKey: "status", header: "Status", cell: ({ row }) => <StatusBadge status={row.original.status} /> },
  { id: "actions", header: "", cell: ({ row }) => <ScheduleActions schedule={row.original} /> },
];

const config: CrudConfig<Schedule> = {
  resource: "/admin/schedules",
  columns,
  schema,
  searchPlaceholder: "Flight number, route…",
  empty: {
    route: null, aircraft_type: null, aircraft: null, flight_number: "",
    days_of_week: "1,2,3,4,5,6,7", valid_from: "", valid_to: "",
    dep_time_local: "09:00", arr_time_local: "10:00", arr_day_offset: 0,
    turnaround_minutes: 45, status: "active",
  },
  fields: [
    {
      name: "flight_number", label: "Flight number", type: "text", required: true, half: true, placeholder: "SK101",
    },
    {
      name: "route", label: "Route", type: "search", required: true, half: true,
      endpoint: "/admin/routes", getLabel: routeLabel, getHint: routeHint,
    },
    {
      name: "aircraft_type", label: "Aircraft type", type: "search", required: true, half: true,
      endpoint: "/admin/aircraft-types", getLabel: typeLabel,
    },
    {
      name: "aircraft", label: "Assigned aircraft (optional)", type: "search", half: true,
      endpoint: "/admin/aircraft", getLabel: acLabel,
    },
    {
      name: "days_of_week", label: "Days of week (1=Mon … 7=Sun)", type: "text", required: true,
      placeholder: "1,3,5",
    },
    { name: "valid_from", label: "Valid from", type: "text", required: true, half: true, placeholder: "2026-01-01" },
    { name: "valid_to", label: "Valid to", type: "text", required: true, half: true, placeholder: "2026-12-31" },
    { name: "dep_time_local", label: "Departure (local)", type: "text", required: true, half: true, placeholder: "09:00" },
    { name: "arr_time_local", label: "Arrival (local)", type: "text", required: true, half: true, placeholder: "11:15" },
    { name: "arr_day_offset", label: "Arrival day offset", type: "number", half: true },
    { name: "turnaround_minutes", label: "Turnaround (min)", type: "number", half: true },
    {
      name: "status", label: "Status", type: "select", required: true, half: true,
      options: [
        { value: "draft", label: "Draft" },
        { value: "active", label: "Active" },
        { value: "suspended", label: "Suspended" },
      ],
    },
  ],
  toForm: (s) => ({
    route: s.route ? { id: s.route.id, label: routeLabel(s.route) } : { id: s.route_id, label: `#${String(s.route_id)}` },
    aircraft_type: s.aircraft_type
      ? { id: s.aircraft_type.id, label: typeLabel(s.aircraft_type) }
      : { id: s.aircraft_type_id, label: `#${String(s.aircraft_type_id)}` },
    aircraft: s.aircraft ? { id: s.aircraft.id, label: s.aircraft.registration } : null,
    flight_number: s.flight_number,
    days_of_week: s.days_of_week.join(","),
    valid_from: s.valid_from,
    valid_to: s.valid_to,
    dep_time_local: s.dep_time_local,
    arr_time_local: s.arr_time_local,
    arr_day_offset: s.arr_day_offset,
    turnaround_minutes: s.turnaround_minutes,
    status: s.status,
  }),
  toPayload: (v) => ({
    route_id: (v.route as { id: number }).id,
    aircraft_type_id: (v.aircraft_type as { id: number }).id,
    aircraft_id: (v.aircraft as { id: number } | null)?.id ?? null,
    flight_number: String(v.flight_number).toUpperCase(),
    days_of_week: String(v.days_of_week)
      .split(",")
      .map((d) => Number.parseInt(d.trim(), 10))
      .filter((d) => d >= 1 && d <= 7),
    valid_from: v.valid_from,
    valid_to: v.valid_to,
    dep_time_local: v.dep_time_local,
    arr_time_local: v.arr_time_local,
    arr_day_offset: v.arr_day_offset === "" ? 0 : v.arr_day_offset,
    turnaround_minutes: v.turnaround_minutes === "" ? null : v.turnaround_minutes,
    status: v.status,
  }),
};

export default function SchedulesPage() {
  return <CrudPage title="Schedules" config={config} />;
}
