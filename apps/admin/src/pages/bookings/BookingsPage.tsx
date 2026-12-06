import { useState } from "react";
import { Link } from "react-router-dom";
import type { ColumnDef, SortingState } from "@tanstack/react-table";
import { DataTable, DateTimeText, MoneyText, StatusBadge } from "@skygo/ui";
import { useAdminBookings } from "@/api/hooks";
import type { AdminBooking } from "@/api/types";
import { Card, Field, Input, Select } from "@/components/ui";

const PER_PAGE = 25;

const statusOpts = [
  { value: "", label: "All statuses" },
  { value: "draft", label: "Draft" },
  { value: "held", label: "Held" },
  { value: "payment_pending", label: "Payment pending" },
  { value: "confirmed", label: "Confirmed" },
  { value: "expired", label: "Expired" },
  { value: "cancelled", label: "Cancelled" },
];

const payOpts = [
  { value: "", label: "Any payment" },
  { value: "unpaid", label: "Unpaid" },
  { value: "pending", label: "Pending" },
  { value: "paid", label: "Paid" },
  { value: "partially_refunded", label: "Partially refunded" },
  { value: "refunded", label: "Refunded" },
];

export default function BookingsPage() {
  const [q, setQ] = useState("");
  const [status, setStatus] = useState("");
  const [payStatus, setPayStatus] = useState("");
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);

  const bookings = useAdminBookings({
    page: String(page + 1),
    per_page: String(PER_PAGE),
    search: q || undefined,
    status: status || undefined,
    payment_status: payStatus || undefined,
  });

  const columns: ColumnDef<AdminBooking>[] = [
    {
      accessorKey: "pnr",
      header: "PNR",
      cell: ({ row }) => (
        <Link
          to={`/bookings/${String(row.original.id)}`}
          className="font-mono font-bold text-(--color-admin-accent) hover:underline"
        >
          {row.original.pnr}
        </Link>
      ),
    },
    {
      id: "route",
      header: "Itinerary",
      cell: ({ row }) => {
        const segs = row.original.segments ?? [];
        return (
          <span className="text-sm">
            {segs.map((s) =>
              `${s.flight.route.origin.iata_code}→${s.flight.route.destination.iata_code}`,
            ).join(" · ") || "—"}
          </span>
        );
      },
    },
    {
      id: "passengers",
      header: "Travellers",
      cell: ({ row }) => (
        <span className="text-sm">
          {(row.original.passengers ?? []).map((p) => p.last_name).join(", ")}
        </span>
      ),
    },
    {
      accessorKey: "contact_email",
      header: "Contact",
      cell: ({ row }) => (
        <span className="text-xs">{row.original.contact_email}</span>
      ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      accessorKey: "payment_status",
      header: "Payment",
      cell: ({ row }) => <StatusBadge status={row.original.payment_status} />,
    },
    {
      accessorKey: "total_minor",
      header: "Total",
      cell: ({ row }) => (
        <MoneyText
          minor={row.original.total_minor}
          currency={row.original.currency_code}
        />
      ),
    },
    {
      accessorKey: "created_at",
      header: "Created",
      cell: ({ row }) =>
        row.original.created_at
          ? <DateTimeText value={row.original.created_at} mode="datetime" />
          : "—",
    },
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h1 className="mr-auto text-2xl font-bold">Bookings</h1>
        <Field label="Search">
          <Input
            value={q}
            onChange={(e) => { setQ(e.target.value); setPage(0); }}
            placeholder="PNR, name, email, flight…"
          />
        </Field>
        <Field label="Status">
          <Select
            value={status}
            onChange={(e) => { setStatus(e.target.value); setPage(0); }}
          >
            {statusOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </Select>
        </Field>
        <Field label="Payment">
          <Select
            value={payStatus}
            onChange={(e) => { setPayStatus(e.target.value); setPage(0); }}
          >
            {payOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </Select>
        </Field>
      </div>
      <Card>
        <DataTable
          columns={columns}
          data={bookings.data?.data ?? []}
          loading={bookings.isPending}
          emptyTitle="No bookings"
          emptyDescription="Bookings appear here once created."
          serverSide={{
            sorting,
            onSortingChange: setSorting,
            pageCount: bookings.data?.meta.last_page ?? 1,
            pageIndex: page,
            pageSize: PER_PAGE,
            onPageChange: setPage,
            totalRows: bookings.data?.meta.total,
          }}
        />
      </Card>
    </div>
  );
}
