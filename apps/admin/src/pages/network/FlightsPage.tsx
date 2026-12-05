import { useMemo, useState } from "react";
import type { ColumnDef, SortingState, Updater } from "@tanstack/react-table";
import { DateTimeText, StatusBadge } from "@skygo/ui";
import { CalendarClock, CheckCircle2 } from "lucide-react";
import { useNavigate } from "react-router-dom";
import { ApiError } from "@/api/client";
import { useGenerateAll, useResourceList } from "@/api/hooks";
import { Button, Card, Input, Select } from "@/components/ui";
import { DataTable } from "@skygo/ui";
import type { Flight } from "@/api/types";

const STATUSES = ["scheduled", "delayed", "boarding", "departed", "arrived", "cancelled", "diverted"];

const columns = (
  navigate: ReturnType<typeof useNavigate>,
): ColumnDef<Flight>[] => [
  {
    accessorKey: "flight_number",
    header: "Flight",
    cell: ({ row }) => (
      <button
        type="button"
        className="font-semibold text-(--color-admin-accent) hover:underline"
        onClick={() => void navigate(`/network/flights/${String(row.original.id)}`)}
      >
        {row.original.flight_number}
      </button>
    ),
  },
  { accessorKey: "flight_date", header: "Date" },
  {
    id: "route",
    header: "Route",
    cell: ({ row }) =>
      `${row.original.route?.origin?.iata_code ?? "?"} → ${row.original.route?.destination?.iata_code ?? "?"}`,
  },
  {
    accessorKey: "dep_at_utc",
    header: "Departure",
    cell: ({ row }) => <DateTimeText value={row.original.dep_at_utc} />,
  },
  {
    accessorKey: "arr_at_utc",
    header: "Arrival",
    cell: ({ row }) => <DateTimeText value={row.original.arr_at_utc} />,
  },
  {
    id: "aircraft",
    header: "Aircraft",
    cell: ({ row }) => row.original.aircraft?.registration ?? row.original.aircraft_type?.iata_code ?? "—",
  },
  {
    id: "published",
    header: "Published",
    cell: ({ row }) =>
      row.original.published_at !== null ? (
        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
      ) : (
        <span className="text-xs text-(--color-admin-muted)">draft</span>
      ),
  },
  { accessorKey: "status", header: "Status", cell: ({ row }) => <StatusBadge status={row.original.status} /> },
];

export default function FlightsPage() {
  const navigate = useNavigate();
  const [params, setParams] = useState<Record<string, string | number | boolean | undefined>>({
    page: 1,
    per_page: 25,
  });
  const [filters, setFilters] = useState({ search: "", status: "", from: "", to: "" });
  const [sorting, setSorting] = useState<SortingState>([{ id: "dep_at_utc", desc: false }]);
  const [msg, setMsg] = useState<string | null>(null);

  const list = useResourceList<Flight>("/admin/flights", {
    ...params,
    search: filters.search || undefined,
    status: filters.status || undefined,
    from: filters.from || undefined,
    to: filters.to || undefined,
    sort: sorting[0] ? (sorting[0].desc ? `-${sorting[0].id}` : sorting[0].id) : undefined,
  });
  const generateAll = useGenerateAll();

  const rows = useMemo(() => list.data?.data ?? [], [list.data]);
  const meta = list.data?.meta;

  const onGenerateAll = () => {
    setMsg(null);
    generateAll.mutate(
      {},
      {
        onSuccess: (r) => { setMsg(`Generated ${String(r.created)} flights across ${String(r.schedules ?? 0)} schedules (${String(r.skipped)} skipped).`); },
        onError: (e) => { setMsg(e instanceof ApiError ? e.message : "Generation failed"); },
      },
    );
  };

  return (
    <div className="space-y-4">
      <Card
        title="Flights"
        actions={
          <Button type="button" onClick={onGenerateAll} disabled={generateAll.isPending}>
            <CalendarClock className="mr-2 h-4 w-4" />
            {generateAll.isPending ? "Generating…" : "Generate from schedules"}
          </Button>
        }
      >
        <div className="mb-4 flex flex-wrap items-center gap-2">
          <Input
            className="w-44"
            placeholder="Flight number…"
            value={filters.search}
            onChange={(e) => { setFilters((f) => ({ ...f, search: e.target.value })); }}
          />
          <Select
            className="w-40"
            value={filters.status}
            onChange={(e) => { setFilters((f) => ({ ...f, status: e.target.value })); }}
          >
            <option value="">All statuses</option>
            {STATUSES.map((s) => (
              <option key={s} value={s}>{s}</option>
            ))}
          </Select>
          <Input
            className="w-40" type="date" aria-label="From"
            value={filters.from}
            onChange={(e) => { setFilters((f) => ({ ...f, from: e.target.value })); }}
          />
          <span className="text-xs text-(--color-admin-muted)">to</span>
          <Input
            className="w-40" type="date" aria-label="To"
            value={filters.to}
            onChange={(e) => { setFilters((f) => ({ ...f, to: e.target.value })); }}
          />
        </div>
        {msg && <p className="mb-3 text-sm text-(--color-admin-muted)">{msg}</p>}
        <DataTable<Flight>
          columns={columns(navigate)}
          data={rows}
          loading={list.isLoading}
          emptyTitle="No flights"
          emptyDescription="Generate flights from active schedules or create one manually."
          serverSide={{
            sorting,
            onSortingChange: (u: Updater<SortingState>) => { setSorting(typeof u === "function" ? u(sorting) : u); },
            pageCount: meta?.last_page ?? 1,
            pageIndex: (meta?.current_page ?? 1) - 1,
            pageSize: meta?.per_page ?? 25,
            totalRows: meta?.total,
            onPageChange: (index, size) => { setParams((p) => ({ ...p, page: index + 1, per_page: size })); },
          }}
        />
      </Card>
    </div>
  );
}
