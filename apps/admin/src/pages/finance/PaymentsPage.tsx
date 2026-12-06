import { useState } from "react";
import type { ColumnDef, SortingState } from "@tanstack/react-table";
import { DataTable, DateTimeText, MoneyText, StatusBadge } from "@skygo/ui";
import { ApiError } from "@/api/client";
import { usePayments, useRefundPayment } from "@/api/hooks";
import type { Payment } from "@/api/types";
import { useAuth } from "@/stores/auth";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";

const PER_PAGE = 25;

const statusOpts = [
  { value: "", label: "All statuses" },
  { value: "initiated", label: "Initiated" },
  { value: "pending", label: "Pending" },
  { value: "succeeded", label: "Succeeded" },
  { value: "failed", label: "Failed" },
  { value: "refunded", label: "Refunded" },
];

export default function PaymentsPage() {
  const { hasPermission } = useAuth();
  const [q, setQ] = useState("");
  const [status, setStatus] = useState("");
  const [provider, setProvider] = useState("");
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);
  const [error, setError] = useState<string | null>(null);
  const [selected, setSelected] = useState<Payment | null>(null);

  const payments = usePayments({
    page: page + 1,
    per_page: PER_PAGE,
    q: q || undefined,
    status: status || undefined,
    provider: provider || undefined,
  });
  const refund = useRefundPayment();
  const canRefund = hasPermission("payments.refund");

  const columns: ColumnDef<Payment>[] = [
    {
      accessorKey: "reference",
      header: "Reference",
      cell: ({ row }) => (
        <span className="font-mono text-xs">{row.original.reference}</span>
      ),
    },
    {
      id: "booking",
      header: "PNR",
      cell: ({ row }) => (
        <span className="font-mono">{row.original.booking?.pnr ?? "—"}</span>
      ),
    },
    { accessorKey: "provider", header: "Provider" },
    {
      accessorKey: "amount_minor",
      header: "Amount",
      cell: ({ row }) => (
        <MoneyText
          minor={row.original.amount_minor}
          currency={row.original.currency_code}
        />
      ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      accessorKey: "paid_at",
      header: "Paid at",
      cell: ({ row }) =>
        row.original.paid_at ? (
          <DateTimeText value={row.original.paid_at} mode="datetime" />
        ) : (
          "—"
        ),
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) => (
        <div className="flex justify-end gap-2">
          <Button
            type="button"
            variant="ghost"
            onClick={() => { setSelected(row.original); }}
          >
            View
          </Button>
          {canRefund && row.original.status === "succeeded" && (
            <Button
              type="button"
              variant="ghost"
              onClick={() => {
                const reason = window.prompt("Refund reason?") ?? "";
                refund.mutate(
                  { id: row.original.id, reason },
                  {
                    onError: (e) => { setError(
                        e instanceof ApiError ? e.message : "Refund failed.",
                      ); },
                  },
                );
              }}
            >
              Refund
            </Button>
          )}
        </div>
      ),
    },
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h1 className="mr-auto text-2xl font-bold">Payments</h1>
        <Field label="Search">
          <Input
            value={q}
            onChange={(e) => { setQ(e.target.value); }}
            placeholder="Reference or PNR"
          />
        </Field>
        <Field label="Status">
          <Select
            value={status}
            onChange={(e) => { setStatus(e.target.value); }}
          >
            {statusOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </Select>
        </Field>
        <Field label="Provider">
          <Input
            value={provider}
            onChange={(e) => { setProvider(e.target.value); }}
            placeholder="fake / offline"
          />
        </Field>
      </div>
      <ErrorText>{error}</ErrorText>
      <Card>
        <DataTable
          columns={columns}
          data={payments.data?.data ?? []}
          loading={payments.isPending}
          emptyTitle="No payments"
          emptyDescription="Payments appear here once initiated."
          serverSide={{
            sorting,
            onSortingChange: setSorting,
            pageCount: payments.data?.meta.last_page ?? 1,
            pageIndex: page,
            pageSize: PER_PAGE,
            onPageChange: setPage,
            totalRows: payments.data?.meta.total,
          }}
        />
      </Card>
      {selected && (
        <Card>
          <div className="flex items-start justify-between">
            <h2 className="text-lg font-bold">Payment {selected.reference}</h2>
            <Button
              type="button"
              variant="ghost"
              onClick={() => { setSelected(null); }}
            >
              Close
            </Button>
          </div>
          <dl className="mt-3 grid grid-cols-2 gap-2 text-sm md:grid-cols-3">
            <div>
              <dt className="text-(--color-text-muted)">Provider</dt>
              <dd>
                {selected.provider} / {selected.method}
              </dd>
            </div>
            <div>
              <dt className="text-(--color-text-muted)">Status</dt>
              <dd>
                <StatusBadge status={selected.status} />
              </dd>
            </div>
            <div>
              <dt className="text-(--color-text-muted)">Amount</dt>
              <dd>
                <MoneyText
                  minor={selected.amount_minor}
                  currency={selected.currency_code}
                />
              </dd>
            </div>
            <div>
              <dt className="text-(--color-text-muted)">Booking</dt>
              <dd className="font-mono">{selected.booking?.pnr}</dd>
            </div>
            <div>
              <dt className="text-(--color-text-muted)">Contact</dt>
              <dd>{selected.booking?.contact_email}</dd>
            </div>
            <div>
              <dt className="text-(--color-text-muted)">Provider ref</dt>
              <dd className="font-mono text-xs">
                {selected.provider_ref ?? "—"}
              </dd>
            </div>
            {selected.failure_reason && (
              <div>
                <dt className="text-(--color-text-muted)">Failure</dt>
                <dd>{selected.failure_reason}</dd>
              </div>
            )}
          </dl>
          {selected.fraud_reviews && selected.fraud_reviews.length > 0 && (
            <p className="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">
              {selected.fraud_reviews.length} open fraud review(s) — see Fraud
              queue.
            </p>
          )}
        </Card>
      )}
    </div>
  );
}
