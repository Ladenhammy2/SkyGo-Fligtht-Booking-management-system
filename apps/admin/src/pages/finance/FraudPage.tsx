import { useState } from "react";
import type { ColumnDef, SortingState } from "@tanstack/react-table";
import { DataTable, MoneyText, StatusBadge } from "@skygo/ui";
import { ApiError } from "@/api/client";
import { useFraudQueue, useResolveFraud } from "@/api/hooks";
import type { FraudReview } from "@/api/types";
import { useAuth } from "@/stores/auth";
import { Button, Card, ErrorText, Field, Select } from "@/components/ui";

const PER_PAGE = 25;

export default function FraudPage() {
  const { hasPermission } = useAuth();
  const [status, setStatus] = useState("open");
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);
  const [error, setError] = useState<string | null>(null);

  const queue = useFraudQueue(status, page + 1);
  const resolve = useResolveFraud();
  const canAct = hasPermission("payments.capture");

  const act = (id: number, decision: "cleared" | "confirmed") => {
    setError(null);
    resolve.mutate(
      { id, decision },
      {
        onError: (e) => { setError(e instanceof ApiError ? e.message : "Action failed."); },
      },
    );
  };

  const columns: ColumnDef<FraudReview>[] = [
    {
      id: "payment",
      header: "Payment",
      cell: ({ row }) => (
        <span className="font-mono text-xs">
          {row.original.payment?.reference ?? `#${String(row.original.payment_id)}`}
        </span>
      ),
    },
    { accessorKey: "rule", header: "Rule" },
    {
      id: "amount",
      header: "Amount",
      cell: ({ row }) =>
        row.original.payment ? (
          <MoneyText minor={row.original.payment.amount_minor} currency="USD" />
        ) : (
          "—"
        ),
    },
    {
      id: "detail",
      header: "Detail",
      cell: ({ row }) => (
        <span className="block max-w-xs truncate font-mono text-xs text-(--color-text-muted)">
          {JSON.stringify(row.original.detail)}
        </span>
      ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) =>
        row.original.status === "open" && canAct ? (
          <div className="flex justify-end gap-2">
            <Button
              type="button"
              variant="ghost"
              onClick={() => { act(row.original.id, "cleared"); }}
            >
              Clear
            </Button>
            <Button
              type="button"
              variant="ghost"
              className="text-red-600"
              onClick={() => { act(row.original.id, "confirmed"); }}
            >
              Confirm fraud
            </Button>
          </div>
        ) : null,
    },
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h1 className="mr-auto text-2xl font-bold">Fraud review queue</h1>
        <Field label="Status">
          <Select
            value={status}
            onChange={(e) => { setStatus(e.target.value); }}
          >
            {[
              { value: "open", label: "Open" },
              { value: "cleared", label: "Cleared" },
              { value: "confirmed", label: "Confirmed" },
            ].map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </Select>
        </Field>
      </div>
      <ErrorText>{error}</ErrorText>
      <Card>
        <DataTable
          columns={columns}
          data={queue.data?.data ?? []}
          loading={queue.isPending}
          emptyTitle="Queue clear"
          emptyDescription="Flagged payments awaiting review appear here."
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
