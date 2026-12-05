import { useState } from "react";
import type { ColumnDef, SortingState } from "@tanstack/react-table";
import { DataTable, DateTimeText, StatusBadge } from "@skygo/ui";
import { ApiError } from "@/api/client";
import { useReconRuns, useRunRecon } from "@/api/hooks";
import type { ReconciliationRun } from "@/api/types";
import { Button, Card, ErrorText } from "@/components/ui";

const PER_PAGE = 31;

const money = (minor: number) => (minor / 100).toFixed(2);

export default function ReconciliationPage() {
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);
  const [error, setError] = useState<string | null>(null);
  const runs = useReconRuns(page + 1);
  const run = useRunRecon();

  const columns: ColumnDef<ReconciliationRun>[] = [
    { accessorKey: "day", header: "Day" },
    { accessorKey: "company_id", header: "Company" },
    {
      accessorKey: "expected_minor",
      header: "Settled payments",
      cell: ({ row }) => money(row.original.expected_minor),
    },
    {
      accessorKey: "posted_minor",
      header: "Ledger cash",
      cell: ({ row }) => money(row.original.posted_minor),
    },
    {
      accessorKey: "diff_minor",
      header: "Diff",
      cell: ({ row }) => (
        <span
          className={
            row.original.diff_minor !== 0 ? "font-bold text-red-600" : ""
          }
        >
          {money(row.original.diff_minor)}
        </span>
      ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      accessorKey: "ran_at",
      header: "Ran at",
      cell: ({ row }) =>
        row.original.ran_at ? (
          <DateTimeText value={row.original.ran_at} mode="datetime" />
        ) : (
          "—"
        ),
    },
    {
      id: "detail",
      header: "Mismatches",
      cell: ({ row }) =>
        row.original.detail?.unposted_payment_ids?.length ? (
          <span className="font-mono text-xs text-red-600">
            unposted: {row.original.detail.unposted_payment_ids.join(", ")}
          </span>
        ) : (
          "—"
        ),
    },
  ];

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h1 className="text-2xl font-bold">Daily reconciliation</h1>
        <Button
          type="button"
          onClick={() => { run.mutate(undefined, {
              onError: (e) => { setError(e instanceof ApiError ? e.message : "Run failed."); },
            }); }
          }
          disabled={run.isPending}
        >
          {run.isPending ? "Running…" : "Run now (yesterday)"}
        </Button>
      </div>
      <ErrorText>{error}</ErrorText>
      <Card>
        <DataTable
          columns={columns}
          data={runs.data?.data ?? []}
          loading={runs.isPending}
          emptyTitle="No reconciliation runs"
          emptyDescription="Run reconciliation to compare settlements to the ledger."
          serverSide={{
            sorting,
            onSortingChange: setSorting,
            pageCount: runs.data?.meta.last_page ?? 1,
            pageIndex: page,
            pageSize: PER_PAGE,
            onPageChange: setPage,
            totalRows: runs.data?.meta.total,
          }}
        />
      </Card>
    </div>
  );
}
