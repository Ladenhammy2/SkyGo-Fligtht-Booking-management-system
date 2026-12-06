import { useState } from "react";
import { Link } from "react-router-dom";
import type { ColumnDef } from "@tanstack/react-table";
import { DataTable, DateTimeText, StatusBadge } from "@skygo/ui";
import {
  useOpsBoard,
  useOpsChannel,
  useSetOpsStatus,
} from "@/api/hooks";
import type { FlightStatus, OpsBoardRow } from "@/api/types";
import { ApiError } from "@/api/client";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";

const WINDOWS = [
  { value: "24h", label: "Next 24h" },
  { value: "48h", label: "48h" },
  { value: "7d", label: "7 days" },
];

const STATUS_OPTS: { value: "" | FlightStatus; label: string }[] = [
  { value: "", label: "All statuses" },
  { value: "scheduled", label: "Scheduled" },
  { value: "delayed", label: "Delayed" },
  { value: "boarding", label: "Boarding" },
  { value: "departed", label: "Departed" },
  { value: "arrived", label: "Arrived" },
  { value: "cancelled", label: "Cancelled" },
  { value: "diverted", label: "Diverted" },
];

const TRANSITIONS: { value: FlightStatus; label: string }[] = [
  { value: "delayed", label: "Delay" },
  { value: "boarding", label: "Boarding" },
  { value: "departed", label: "Departed" },
  { value: "arrived", label: "Arrived" },
  { value: "cancelled", label: "Cancel" },
];

function Ready({ ok, label }: { ok: boolean; label: string }) {
  return (
    <span
      title={label}
      className={`inline-flex h-5 w-5 items-center justify-center rounded-full text-[10px] font-bold ${
        ok
          ? "bg-emerald-100 text-emerald-700"
          : "bg-slate-100 text-slate-400"
      }`}
    >
      {ok ? "✓" : "·"}
    </span>
  );
}

function StatusEditor({ row, onDone }: { row: OpsBoardRow; onDone: () => void }) {
  const [to, setTo] = useState<FlightStatus | "">("");
  const [reason, setReason] = useState("");
  const [delay, setDelay] = useState("");
  const mut = useSetOpsStatus();
  const [err, setErr] = useState<string | null>(null);

  return (
    <form
      className="flex flex-wrap items-end gap-2 rounded-(--radius-md) border border-(--color-border) bg-(--color-bg-muted) p-3"
      onSubmit={(e) => {
        e.preventDefault();
        if (to === "") return;
        mut.mutate(
          {
            flight: row.id,
            status: to,
            reason: reason || undefined,
            delay_minutes: delay === "" ? undefined : Number(delay),
          },
          {
            onSuccess: onDone,
            onError: (e2) => {
              setErr(e2 instanceof ApiError ? e2.message : "Failed to update status.");
            },
          },
        );
      }}
    >
      <Field label="Set status">
        <Select value={to} onChange={(e) => { setTo(e.target.value as FlightStatus); }}>
          <option value="">—</option>
          {TRANSITIONS.map((t) => (
            <option key={t.value} value={t.value}>{t.label}</option>
          ))}
        </Select>
      </Field>
      {to === "delayed" && (
        <Field label="Delay (min)">
          <Input
            type="number"
            min={1}
            value={delay}
            onChange={(e) => { setDelay(e.target.value); }}
            className="w-24"
          />
        </Field>
      )}
      <Field label="Reason">
        <Input
          value={reason}
          onChange={(e) => { setReason(e.target.value); }}
          placeholder="optional"
        />
      </Field>
      <Button type="submit" disabled={mut.isPending || to === ""}>
        {mut.isPending ? "…" : "Apply"}
      </Button>
      {err !== null && <ErrorText>{err}</ErrorText>}
    </form>
  );
}

export default function OpsBoardPage() {
  useOpsChannel();
  const [window_, setWindow] = useState("24h");
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const [openRow, setOpenRow] = useState<number | null>(null);

  const board = useOpsBoard({
    window: window_,
    search: search || undefined,
    status: status || undefined,
  });

  const columns: ColumnDef<OpsBoardRow>[] = [
    {
      id: "flight",
      header: "Flight",
      cell: ({ row }) => (
        <div>
          <Link
            to={`/network/flights/${String(row.original.id)}`}
            className="font-mono font-bold text-(--color-admin-accent) hover:underline"
          >
            {row.original.flight_number}
          </Link>
          <div className="text-xs text-(--color-text-muted)">
            {row.original.origin}→{row.original.destination}
          </div>
        </div>
      ),
    },
    {
      id: "dep",
      header: "Departure",
      cell: ({ row }) => (
        <div className="text-sm">
          <DateTimeText value={row.original.dep_at_utc} mode="datetime" />
          {row.original.est_dep_at_utc !== null && (
            <div className="text-xs text-amber-600">
              est <DateTimeText value={row.original.est_dep_at_utc} mode="time" />
            </div>
          )}
        </div>
      ),
    },
    {
      id: "gate",
      header: "T/G",
      cell: ({ row }) => (
        <span className="text-sm">
          {row.original.dep_terminal ?? "—"}/{row.original.dep_gate ?? "—"}
        </span>
      ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      id: "aircraft",
      header: "Aircraft",
      cell: ({ row }) => (
        <div className="text-sm">
          {row.original.aircraft ?? <span className="text-red-600">none</span>}
          <div className="text-xs text-(--color-text-muted)">{row.original.aircraft_type}</div>
        </div>
      ),
    },
    {
      id: "load",
      header: "Load",
      cell: ({ row }) => (
        <div className="text-sm">
          {row.original.sold}/{row.original.capacity}
          <span className="ml-1 text-xs text-(--color-text-muted)">
            {row.original.load_factor !== null ? `${String(row.original.load_factor)}%` : ""}
          </span>
          <div className="text-xs text-(--color-text-muted)">
            {row.original.pax} pax booked
          </div>
        </div>
      ),
    },
    {
      id: "ready",
      header: "Ready",
      cell: ({ row }) => {
        const r = row.original.readiness;
        return (
          <div className="flex gap-1">
            <Ready ok={r.aircraft} label="Aircraft assigned" />
            <Ready ok={r.checkin_open} label="Check-in window (24h)" />
            <Ready ok={r.boarding} label="Boarding" />
            <Ready ok={r.ticketed} label="All pax ticketed" />
          </div>
        );
      },
    },
    {
      id: "disruption",
      header: "Case",
      cell: ({ row }) =>
        row.original.disruption !== null ? (
          <Link
            to="/ops/disruptions"
            state={{ open: row.original.disruption.id }}
            className="inline-flex items-center gap-1 rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700 hover:bg-red-200"
            title={`${String(row.original.disruption.unresolved)} unresolved bookings`}
          >
            ⚠ {row.original.disruption.kind} · {row.original.disruption.unresolved}
          </Link>
        ) : null,
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) => (
        <Button
          type="button"
          variant="secondary"
          onClick={() => {
            setOpenRow((o) => (o === row.original.id ? null : row.original.id));
          }}
        >
          {openRow === row.original.id ? "Close" : "Status"}
        </Button>
      ),
    },
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h1 className="mr-auto text-2xl font-bold">Ops board</h1>
        <div className="flex gap-1 rounded-(--radius-md) border border-(--color-border) p-0.5">
          {WINDOWS.map((w) => (
            <button
              key={w.value}
              type="button"
              onClick={() => { setWindow(w.value); }}
              className={`rounded-(--radius-sm) px-3 py-1 text-sm font-medium ${
                window_ === w.value
                  ? "bg-(--color-admin-accent) text-white"
                  : "text-(--color-text-muted)"
              }`}
            >
              {w.label}
            </button>
          ))}
        </div>
        <Field label="Search">
          <Input
            value={search}
            onChange={(e) => { setSearch(e.target.value); }}
            placeholder="flight no…"
          />
        </Field>
        <Field label="Status">
          <Select
            value={status}
            onChange={(e) => { setStatus(e.target.value); }}
          >
            {STATUS_OPTS.map((o) => (
              <option key={o.value} value={o.value}>{o.label}</option>
            ))}
          </Select>
        </Field>
      </div>
      <Card>
        <DataTable
          columns={columns}
          data={board.data?.data ?? []}
          loading={board.isPending}
          emptyTitle="No flights in window"
          emptyDescription="Nothing departs in the selected window."
          expandedRow={(row) =>
            openRow === row.id ? (
              <StatusEditor row={row} onDone={() => { setOpenRow(null); }} />
            ) : null
          }
        />
      </Card>
      {board.data !== undefined && (
        <p className="text-xs text-(--color-text-muted)">
          {board.data.data.length} flights · window{" "}
          <DateTimeText value={board.data.meta.window.from} mode="datetime" /> →{" "}
          <DateTimeText value={board.data.meta.window.to} mode="datetime" /> · live
          via ops channel (polls 60s as fallback)
        </p>
      )}
    </div>
  );
}
