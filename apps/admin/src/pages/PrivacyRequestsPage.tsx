import { useState } from "react";
import type { ColumnDef, SortingState } from "@tanstack/react-table";
import { DataTable, StatusBadge } from "@skygo/ui";
import { ApiError } from "@/api/client";
import { usePrivacyRequests, useUpdatePrivacyRequest } from "@/api/hooks";
import type { PrivacyRequest } from "@/api/types";
import { useAuth } from "@/stores/auth";
import { Button, Card, ErrorText, Field, Select } from "@/components/ui";

const PER_PAGE = 25;

const NEXT: Record<string, { status: string; label: string }[]> = {
  pending: [
    { status: "processing", label: "Start processing" },
    { status: "completed", label: "Complete (scrub identity)" },
    { status: "rejected", label: "Reject" },
  ],
  processing: [
    { status: "completed", label: "Complete (scrub identity)" },
    { status: "rejected", label: "Reject" },
  ],
};

export default function PrivacyRequestsPage() {
  const { hasPermission } = useAuth();
  const [status, setStatus] = useState("");
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const queue = usePrivacyRequests(status || undefined, page + 1);
  const update = useUpdatePrivacyRequest();
  const canAct = hasPermission("users.update");

  const act = (row: PrivacyRequest, next: string) => {
    setError(null);
    setNotice(null);
    if (
      next === "completed" &&
      row.type === "erasure" &&
      !window.confirm(
        `Complete erasure for ${row.user?.email ?? `user #${String(row.user_id)}`}? This anonymizes their identity, revokes sessions, and deletes saved travellers.`,
      )
    ) {
      return;
    }
    update.mutate(
      { id: row.id, status: next },
      {
        onSuccess: () => { setNotice(`Request #${String(row.id)} → ${next}.`); },
        onError: (e) => { setError(e instanceof ApiError ? e.message : "Update failed."); },
      },
    );
  };

  const columns: ColumnDef<PrivacyRequest>[] = [
    { accessorKey: "id", header: "#", cell: ({ row }) => <span className="font-mono text-xs">{row.original.id}</span> },
    {
      id: "user",
      header: "User",
      cell: ({ row }) => (
        <div className="text-sm">
          <div>{row.original.user?.name ?? `#${String(row.original.user_id)}`}</div>
          <div className="text-xs text-(--color-text-muted)">{row.original.user?.email ?? ""}</div>
        </div>
      ),
    },
    { accessorKey: "type", header: "Type" },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      id: "note",
      header: "Note",
      cell: ({ row }) => (
        <span className="block max-w-56 truncate text-xs">{row.original.note ?? "—"}</span>
      ),
    },
    {
      accessorKey: "created_at",
      header: "Requested",
      cell: ({ row }) => (
        <span className="text-xs">
          {row.original.created_at ? new Date(row.original.created_at).toLocaleDateString() : "—"}
        </span>
      ),
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) => {
        const steps = NEXT[row.original.status] ?? [];
        if (!canAct || steps.length === 0) return null;
        return (
          <div className="flex justify-end gap-2">
            {steps.map((s) => (
              <Button
                key={s.status}
                type="button"
                variant="ghost"
                className={s.status === "rejected" ? "text-red-600" : undefined}
                disabled={update.isPending}
                onClick={() => { act(row.original, s.status); }}
              >
                {s.label}
              </Button>
            ))}
          </div>
        );
      },
    },
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h1 className="mr-auto text-2xl font-bold">Privacy requests</h1>
        <Field label="Status">
          <Select
            value={status}
            onChange={(e) => { setStatus(e.target.value); setPage(0); }}
          >
            {[
              { value: "", label: "All" },
              { value: "pending", label: "Pending" },
              { value: "processing", label: "Processing" },
              { value: "completed", label: "Completed" },
              { value: "rejected", label: "Rejected" },
            ].map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </Select>
        </Field>
      </div>
      <p className="text-xs text-(--color-text-muted)">
        Erasure requests anonymize identity fields and revoke sessions on
        completion; bookings and financial records are retained as required.
      </p>
      {notice && <p className="text-sm text-(--color-success)">{notice}</p>}
      <ErrorText>{error}</ErrorText>
      <Card>
        <DataTable
          columns={columns}
          data={queue.data?.data ?? []}
          loading={queue.isPending}
          emptyTitle="No requests"
          emptyDescription="Customer privacy requests (export / erasure) appear here."
          serverSide={{
            sorting,
            onSortingChange: setSorting,
            pageCount: queue.data?.meta.last_page ?? 1,
            pageIndex: page,
            pageSize: PER_PAGE,
            onPageChange: setPage,
            totalRows: queue.data?.meta.total,
          }}
        />
      </Card>
    </div>
  );
}
