import { useState } from "react";
import type { ColumnDef, SortingState } from "@tanstack/react-table";
import { DataTable, DateTimeText, StatusBadge } from "@skygo/ui";
import { useAckAlert, useOpsAlerts, useOpsChannel } from "@/api/hooks";
import type { OpsAlert } from "@/api/types";
import { Button, Card, Field, Select } from "@/components/ui";

const PER_PAGE = 50;

const statusOpts = [
  { value: "", label: "All" },
  { value: "open", label: "Open" },
  { value: "acked", label: "Acknowledged" },
];

const kindOpts = [
  { value: "", label: "All kinds" },
  { value: "payment_failure_spike", label: "Payment failure spike" },
  { value: "queue_backlog", label: "Queue backlog" },
  { value: "hold_expiry_backlog", label: "Hold expiry backlog" },
  { value: "no_aircraft", label: "No aircraft assigned" },
];

function detailLine(a: OpsAlert): string {
  const d = a.detail ?? {};
  return Object.entries(d)
    .map(([k, v]) => `${k}: ${typeof v === "string" ? v : JSON.stringify(v)}`)
    .join(" · ");
}

export default function AlertsPage() {
  useOpsChannel();
  const [status, setStatus] = useState("");
  const [kind, setKind] = useState("");
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);
  const ack = useAckAlert();

  const alerts = useOpsAlerts({
    page: String(page + 1),
    per_page: String(PER_PAGE),
    status: status || undefined,
    kind: kind || undefined,
  });

  const columns: ColumnDef<OpsAlert>[] = [
    {
      accessorKey: "severity",
      header: "Sev",
      cell: ({ row }) => (
        <StatusBadge status={row.original.severity} />
      ),
    },
    {
      accessorKey: "kind",
      header: "Kind",
      cell: ({ row }) => (
        <div>
          <span className="font-medium">{row.original.kind}</span>
          <div className="max-w-md truncate text-xs text-(--color-text-muted)">
            {detailLine(row.original)}
          </div>
        </div>
      ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => (
        <div>
          <StatusBadge status={row.original.status} />
          {row.original.acked_by !== null && (
            <div className="text-xs text-(--color-text-muted)">
              {row.original.acked_by}
              {row.original.acked_at !== null && (
                <> · <DateTimeText value={row.original.acked_at} mode="time" /></>
              )}
            </div>
          )}
        </div>
      ),
    },
    {
      accessorKey: "created_at",
      header: "Raised",
      cell: ({ row }) =>
        row.original.created_at
          ? <DateTimeText value={row.original.created_at} mode="datetime" />
          : "—",
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) =>
        row.original.status === "open" ? (
          <Button
            type="button"
            variant="secondary"
            disabled={ack.isPending}
            onClick={() => { ack.mutate(row.original.id); }}
          >
            Ack
          </Button>
        ) : null,
    },
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h1 className="mr-auto text-2xl font-bold">Ops alerts</h1>
        <Field label="Status">
          <Select value={status} onChange={(e) => { setStatus(e.target.value); setPage(0); }}>
            {statusOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </Select>
        </Field>
        <Field label="Kind">
          <Select value={kind} onChange={(e) => { setKind(e.target.value); setPage(0); }}>
            {kindOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </Select>
        </Field>
      </div>
      <Card>
        <DataTable
          columns={columns}
          data={alerts.data?.data ?? []}
          loading={alerts.isPending}
          emptyTitle="No alerts"
          emptyDescription="The ops:check-alerts sweep raises alerts here — one open row per fingerprint."
          serverSide={{
            sorting,
            onSortingChange: setSorting,
            pageCount: alerts.data?.meta.last_page ?? 1,
            pageIndex: page,
            pageSize: PER_PAGE,
            onPageChange: setPage,
            totalRows: alerts.data?.meta.total,
          }}
        />
      </Card>
    </div>
  );
}
