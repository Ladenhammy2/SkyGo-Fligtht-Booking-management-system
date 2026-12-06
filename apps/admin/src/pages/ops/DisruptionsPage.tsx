import { useState } from "react";
import { useLocation } from "react-router-dom";
import type { ColumnDef, SortingState } from "@tanstack/react-table";
import { DataTable, DateTimeText, MoneyText, StatusBadge, useLocale } from "@skygo/ui";
import {
  useDisruption,
  useDisruptionOptions,
  useDisruptionRebook,
  useDisruptionRefund,
  useDisruptions,
  useNotifyDisruption,
  useOpsChannel,
} from "@/api/hooks";
import type { DisruptionBookingRow, DisruptionSummary } from "@/api/types";
import { ApiError } from "@/api/client";
import { Button, Card, ErrorText, Field, Select } from "@/components/ui";

const PER_PAGE = 25;

const statusOpts = [
  { value: "", label: "Open" },
  { value: "all", label: "All" },
  { value: "open", label: "Open only" },
  { value: "resolved", label: "Resolved" },
];

const kindOpts = [
  { value: "", label: "All kinds" },
  { value: "delay", label: "Delay" },
  { value: "cancel", label: "Cancellation" },
];

/** Per-row resolve actions — staff-side options, rebook, refund. */
function RowActions({ disruptionId, row }: { disruptionId: number; row: DisruptionBookingRow }) {
  const { timezone, dateStyle, locale } = useLocale();
  const resolvable = row.status === "pending" || row.status === "notified" || row.status === "pending_staff";
  const options = useDisruptionOptions(resolvable ? disruptionId : null, resolvable ? row.id : null);
  const rebook = useDisruptionRebook(disruptionId);
  const refund = useDisruptionRefund(disruptionId);
  const [flightId, setFlightId] = useState("");
  const [err, setErr] = useState<string | null>(null);

  if (!resolvable) {
    return <StatusBadge status={row.status} />;
  }
  const fmt = new Intl.DateTimeFormat(locale, {
    timeZone: timezone, dateStyle, timeStyle: "short",
  });
  const fail = (e: unknown) => {
    setErr(e instanceof ApiError ? e.message : "Action failed.");
  };

  return (
    <div className="flex flex-wrap items-center gap-2">
      <Select
        value={flightId}
        onChange={(e) => { setFlightId(e.target.value); }}
        className="w-52"
      >
        <option value="">rebook to…</option>
        {(options.data ?? []).map((o) => (
          <option key={o.flight_id} value={String(o.flight_id)}>
            {o.flight_number} · {fmt.format(new Date(o.dep_at_utc))} · {o.available} left
          </option>
        ))}
      </Select>
      <Button
        type="button"
        variant="secondary"
        disabled={flightId === "" || rebook.isPending}
        onClick={() => {
          setErr(null);
          rebook.mutate({ row: row.id, flight_id: Number(flightId) }, { onError: fail });
        }}
      >
        Rebook
      </Button>
      <Button
        type="button"
        variant="secondary"
        disabled={refund.isPending}
        onClick={() => {
          setErr(null);
          refund.mutate({ row: row.id, method: "provider" }, { onError: fail });
        }}
      >
        Refund
      </Button>
      <Button
        type="button"
        variant="secondary"
        disabled={refund.isPending}
        onClick={() => {
          setErr(null);
          refund.mutate({ row: row.id, method: "voucher" }, { onError: fail });
        }}
      >
        Voucher
      </Button>
      {err !== null && <ErrorText>{err}</ErrorText>}
    </div>
  );
}

function CaseDetail({ id }: { id: number }) {
  const detail = useDisruption(id);
  const notify = useNotifyDisruption();
  const [sorting, setSorting] = useState<SortingState>([]);

  const columns: ColumnDef<DisruptionBookingRow>[] = [
    {
      accessorKey: "pnr",
      header: "PNR",
      cell: ({ row }) => (
        <span className="font-mono font-bold">{row.original.pnr ?? "—"}</span>
      ),
    },
    {
      id: "contact",
      header: "Contact",
      cell: ({ row }) => (
        <div className="text-xs">
          {row.original.contact}
          <div className="text-(--color-text-muted)">{row.original.phone}</div>
        </div>
      ),
    },
    {
      id: "pax",
      header: "Pax",
      cell: ({ row }) => {
        const p = row.original.pax ?? {};
        return <span className="text-sm">{`${String(p.ADT ?? 0)}A ${String(p.CHD ?? 0)}C ${String(p.INF ?? 0)}I`}</span>;
      },
    },
    {
      accessorKey: "total_minor",
      header: "Value",
      cell: ({ row }) =>
        row.original.total_minor !== null && row.original.currency_code !== null ? (
          <MoneyText minor={row.original.total_minor} currency={row.original.currency_code} />
        ) : (
          "—"
        ),
    },
    {
      accessorKey: "status",
      header: "Resolution",
      cell: ({ row }) => (
        <div>
          <StatusBadge status={row.original.status} />
          {row.original.notified_at !== null && (
            <div className="text-xs text-(--color-text-muted)">
              notified <DateTimeText value={row.original.notified_at} mode="time" />
            </div>
          )}
        </div>
      ),
    },
    {
      id: "actions",
      header: "Resolve",
      cell: ({ row }) => <RowActions disruptionId={id} row={row.original} />,
    },
  ];

  const d = detail.data;
  return (
    <Card
      title={d ? `Case #${String(d.id)} — ${d.kind}${d.delay_minutes !== null ? ` ${String(d.delay_minutes)}min` : ""}` : "Case"}
      actions={
        d?.status === "open" ? (
          <Button
            type="button"
            variant="secondary"
            disabled={notify.isPending}
            onClick={() => { notify.mutate(id); }}
          >
            Re-notify pending
          </Button>
        ) : undefined
      }
    >
      {d && (
        <p className="mb-3 text-sm text-(--color-text-muted)">
          {d.flight?.flight_number} · {d.flight?.flight_date} · {d.reason ?? "no reason recorded"} ·{" "}
          <StatusBadge status={d.status} />
        </p>
      )}
      <DataTable
        columns={columns}
        data={d?.bookings ?? []}
        loading={detail.isPending}
        emptyTitle="No affected bookings"
        emptyDescription="Rows appear when confirmed bookings sit on the disrupted flight."
        serverSide={{
          sorting,
          onSortingChange: setSorting,
          pageCount: 1,
          pageIndex: 0,
          pageSize: (d?.bookings ?? []).length || 1,
          onPageChange: () => { /* single page — inline detail rows */ },
          totalRows: d?.bookings.length,
        }}
      />
    </Card>
  );
}

export default function DisruptionsPage() {
  useOpsChannel();
  const location = useLocation();
  const openFromBoard = (location.state as { open?: number } | null)?.open ?? null;
  const [status, setStatus] = useState("");
  const [kind, setKind] = useState("");
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);
  const [open, setOpen] = useState<number | null>(openFromBoard);

  const list = useDisruptions({
    page: String(page + 1),
    per_page: String(PER_PAGE),
    status: status === "all" ? undefined : status || undefined,
    kind: kind || undefined,
  });

  const columns: ColumnDef<DisruptionSummary>[] = [
    {
      accessorKey: "flight_number",
      header: "Flight",
      cell: ({ row }) => (
        <button
          type="button"
          className="font-mono font-bold text-(--color-admin-accent) hover:underline"
          onClick={() => { setOpen((o) => (o === row.original.id ? null : row.original.id)); }}
        >
          {row.original.flight_number}
        </button>
      ),
    },
    { accessorKey: "route", header: "Route" },
    {
      accessorKey: "flight_date",
      header: "Date",
      cell: ({ row }) =>
        row.original.flight_date
          ? <DateTimeText value={row.original.flight_date} mode="date" />
          : "—",
    },
    {
      accessorKey: "kind",
      header: "Kind",
      cell: ({ row }) => (
        <StatusBadge status={row.original.kind} />
      ),
    },
    {
      accessorKey: "reason",
      header: "Reason",
      cell: ({ row }) => <span className="text-sm">{row.original.reason ?? "—"}</span>,
    },
    {
      accessorKey: "unresolved",
      header: "Unresolved",
      cell: ({ row }) => (
        <span className={row.original.unresolved > 0 ? "font-bold text-red-600" : "text-sm"}>
          {row.original.unresolved}/{row.original.total_bookings}
        </span>
      ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      accessorKey: "created_at",
      header: "Opened",
      cell: ({ row }) =>
        row.original.created_at
          ? <DateTimeText value={row.original.created_at} mode="datetime" />
          : "—",
    },
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h1 className="mr-auto text-2xl font-bold">Disruptions</h1>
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
          data={list.data?.data ?? []}
          loading={list.isPending}
          emptyTitle="No disruptions"
          emptyDescription="Cases open when a flight is cancelled or delayed past threshold."
          serverSide={{
            sorting,
            onSortingChange: setSorting,
            pageCount: list.data?.meta.last_page ?? 1,
            pageIndex: page,
            pageSize: PER_PAGE,
            onPageChange: setPage,
            totalRows: list.data?.meta.total,
          }}
          expandedRow={(row) =>
            open === row.id ? <CaseDetail id={row.id} /> : null
          }
        />
      </Card>
    </div>
  );
}
