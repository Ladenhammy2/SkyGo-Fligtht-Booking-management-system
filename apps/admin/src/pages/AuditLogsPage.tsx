import { useState } from "react";
import type { ColumnDef, SortingState, Updater } from "@tanstack/react-table";
import { DataTable, DateTimeText, StatusBadge } from "@skygo/ui";
import { useAuditLogs } from "@/api/hooks";
import type { AuditLog } from "@/api/types";
import { Card, Field, Input } from "@/components/ui";

const PER_PAGE = 50;

export default function AuditLogsPage() {
  const [event, setEvent] = useState("");
  const [auditableType, setAuditableType] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);

  const logs = useAuditLogs({
    page: page + 1,
    per_page: PER_PAGE,
    event: event || undefined,
    auditable_type: auditableType || undefined,
    from: from || undefined,
    to: to || undefined,
  });

  const columns: ColumnDef<AuditLog>[] = [
    {
      accessorKey: "created_at",
      header: "When",
      cell: ({ row }) => <DateTimeText value={row.original.created_at} mode="datetime" />,
    },
    {
      accessorKey: "event",
      header: "Event",
      cell: ({ row }) => <StatusBadge status={row.original.event}>{row.original.event}</StatusBadge>,
    },
    {
      id: "subject",
      header: "Subject",
      cell: ({ row }) =>
        row.original.auditable_type ? (
          <span className="font-mono text-xs">
            {row.original.auditable_type.split("\\").pop()}#{row.original.auditable_id}
          </span>
        ) : (
          "—"
        ),
    },
    {
      id: "actor",
      header: "Actor",
      cell: ({ row }) =>
        row.original.user?.name ?? (row.original.user_id ? `#${String(row.original.user_id)}` : "system"),
    },
    { accessorKey: "ip_address", header: "IP" },
    {
      id: "changes",
      header: "Changes",
      cell: ({ row }) => {
        const keys = Object.keys(row.original.new_values ?? {});
        return keys.length > 0 ? (
          <span className="text-xs text-(--color-text-muted)">{keys.join(", ")}</span>
        ) : (
          "—"
        );
      },
    },
  ];

  const onSortingChange = (updater: Updater<SortingState>) => {
    setSorting((prev) => (typeof updater === "function" ? updater(prev) : updater));
  };

  return (
    <Card title="Audit Log">
      <div className="mb-4 flex flex-wrap items-end gap-3">
        <Field label="Event">
          <Input value={event} onChange={(e) => { setEvent(e.target.value); setPage(0); }} placeholder="e.g. user.updated" className="w-56 bg-(--color-app-bg)" />
        </Field>
        <Field label="Subject type">
          <Input value={auditableType} onChange={(e) => { setAuditableType(e.target.value); setPage(0); }} placeholder="e.g. User" className="w-44 bg-(--color-app-bg)" />
        </Field>
        <Field label="From">
          <Input type="date" value={from} onChange={(e) => { setFrom(e.target.value); setPage(0); }} className="bg-(--color-app-bg)" />
        </Field>
        <Field label="To">
          <Input type="date" value={to} onChange={(e) => { setTo(e.target.value); setPage(0); }} className="bg-(--color-app-bg)" />
        </Field>
      </div>

      <DataTable
        columns={columns}
        data={logs.data?.data ?? []}
        loading={logs.isPending}
        emptyTitle="No audit events"
        emptyDescription="Nothing recorded for these filters yet."
        serverSide={{
          sorting,
          onSortingChange,
          pageCount: logs.data?.meta.last_page ?? 1,
          pageIndex: page,
          pageSize: PER_PAGE,
          onPageChange: setPage,
          totalRows: logs.data?.meta.total,
        }}
      />
    </Card>
  );
}
