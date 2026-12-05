import { useState } from "react";
import type { ColumnDef, SortingState, Updater } from "@tanstack/react-table";
import { DataTable, DateTimeText, StatusBadge } from "@skygo/ui";
import { ApiError } from "@/api/client";
import { useApprovalAction, useApprovals } from "@/api/hooks";
import type { ApprovalRequest } from "@/api/types";
import { useAuth } from "@/stores/auth";
import { Button, Card, ErrorText, Field, Select } from "@/components/ui";

const PER_PAGE = 25;

export default function ApprovalsPage() {
  const { user, hasPermission } = useAuth();
  const [status, setStatus] = useState("pending");
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);
  const [error, setError] = useState<string | null>(null);

  const approvals = useApprovals({ page: page + 1, per_page: PER_PAGE, status: status || undefined });
  const act = useApprovalAction();

  const canAct = hasPermission("approvals.act");

  const run = async (id: number, action: "approve" | "reject" | "cancel") => {
    setError(null);
    try {
      let reason: string | undefined;
      if (action === "reject") {
        reason = window.prompt("Reason for rejection?") ?? undefined;
        if (reason === undefined) return;
      }
      await act.mutateAsync({ id, action, reason });
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Action failed.");
    }
  };

  const columns: ColumnDef<ApprovalRequest>[] = [
    {
      accessorKey: "created_at",
      header: "Requested",
      cell: ({ row }) =>
        row.original.created_at ? <DateTimeText value={row.original.created_at} mode="datetime" /> : "—",
    },
    { accessorKey: "action", header: "Action" },
    {
      id: "requester",
      header: "Requested by",
      cell: ({ row }) =>
        row.original.requester?.name ?? `#${String(row.original.requested_by ?? "?")}`,
    },
    {
      id: "payload",
      header: "Detail",
      cell: ({ row }) => (
        <span className="block max-w-xs truncate font-mono text-xs text-(--color-text-muted)">
          {JSON.stringify(row.original.payload)}
        </span>
      ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      id: "resolver",
      header: "Resolved by",
      cell: ({ row }) =>
        row.original.status === "pending"
          ? "—"
          : (row.original.approver?.name ?? row.original.resolution_note ?? "—"),
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) => {
        const r = row.original;
        if (r.status !== "pending") return null;
        const own = r.requested_by === user?.id;
        return (
          <span className="flex gap-1">
            {canAct && !own && (
              <>
                <Button variant="secondary" disabled={act.isPending} onClick={() => void run(r.id, "approve")}>
                  Approve
                </Button>
                <Button variant="danger" disabled={act.isPending} onClick={() => void run(r.id, "reject")}>
                  Reject
                </Button>
              </>
            )}
            {own && (
              <Button variant="ghost" disabled={act.isPending} onClick={() => void run(r.id, "cancel")}>
                Cancel
              </Button>
            )}
          </span>
        );
      },
    },
  ];

  const onSortingChange = (updater: Updater<SortingState>) => {
    setSorting((prev) => (typeof updater === "function" ? updater(prev) : updater));
  };

  return (
    <Card title="Approval Requests">
      <div className="mb-4 flex items-end gap-3">
        <Field label="Status">
          <Select
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              setPage(0);
            }}
            className="bg-(--color-app-bg)"
          >
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
            <option value="cancelled">Cancelled</option>
            <option value="">All</option>
          </Select>
        </Field>
      </div>
      <ErrorText>{error}</ErrorText>

      <DataTable
        columns={columns}
        data={approvals.data?.data ?? []}
        loading={approvals.isPending}
        emptyTitle="No approval requests"
        emptyDescription="Maker-checker requests appear here."
        serverSide={{
          sorting,
          onSortingChange,
          pageCount: approvals.data?.meta.last_page ?? 1,
          pageIndex: page,
          pageSize: PER_PAGE,
          onPageChange: setPage,
          totalRows: approvals.data?.meta.total,
        }}
      />
    </Card>
  );
}
