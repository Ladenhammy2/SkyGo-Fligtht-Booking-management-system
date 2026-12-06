import { useMemo, useState } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import { DataTable, DateTimeText } from "@skygo/ui";
import {
  useAssignCheckinSeat,
  useCheckinChecklist,
  useCheckinDesk,
  useCheckinGrid,
  useCheckinPax,
  useCompleteCheckin,
  useFlightCheckinChannel,
  useIssuePass,
  useNoShowCheckin,
  useOffloadCheckin,
  useOpenCheckin,
  useOpsBoard,
} from "@/api/hooks";
import type { CheckinRow, CheckinSeatCell, PaxCheckinStatus } from "@/api/types";
import { apiDownload, ApiError } from "@/api/client";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";

const STATUS_STYLE: Record<PaxCheckinStatus, string> = {
  checked_in: "bg-emerald-100 text-emerald-700",
  boarded: "bg-blue-100 text-blue-700",
  to_process: "bg-amber-100 text-amber-700",
  docs_incomplete: "bg-orange-100 text-orange-700",
  offloaded: "bg-red-100 text-red-700",
  no_show: "bg-slate-200 text-slate-600",
};

const STATUS_LABEL: Record<PaxCheckinStatus, string> = {
  checked_in: "Checked-in",
  boarded: "Boarded",
  to_process: "To process",
  docs_incomplete: "Docs incomplete",
  offloaded: "Offloaded",
  no_show: "No-show",
};

function Chip({ status }: { status: PaxCheckinStatus }) {
  return (
    <span className={`inline-block rounded-full px-2 py-0.5 text-xs font-semibold ${STATUS_STYLE[status]}`}>
      {STATUS_LABEL[status]}
    </span>
  );
}

/** Mini seat grid + manual override — the panel under an expanded pax row. */
function SeatPanel({ row, flightId, onDone }: { row: CheckinRow; flightId: number; onDone: () => void }) {
  const grid = useCheckinGrid(flightId, row.booking_segment_id);
  const assign = useAssignCheckinSeat(flightId);
  const checkinMut = useCheckinPax(flightId);
  const check = useCheckinChecklist(flightId);
  const issuePass = useIssuePass(flightId);
  const offload = useOffloadCheckin(flightId);
  const noShow = useNoShowCheckin(flightId);
  const [picked, setPicked] = useState<number | null>(null);
  const [reason, setReason] = useState("");
  const [err, setErr] = useState<string | null>(null);

  const rows = useMemo(() => {
    const byRow = new Map<number, CheckinSeatCell[]>();
    for (const c of grid.data ?? []) {
      const list = byRow.get(c.row) ?? [];
      list.push(c);
      byRow.set(c.row, list);
    }
    return [...byRow.entries()].sort(([a], [b]) => a - b);
  }, [grid.data]);

  const fail = (e: unknown) => {
    setErr(e instanceof ApiError ? e.message : "Action failed.");
  };

  const actionable = row.status === "checked_in" || row.status === "docs_incomplete";

  return (
    <div className="grid gap-4 rounded-(--radius-md) border border-(--color-border) bg-(--color-bg-muted) p-4 md:grid-cols-[1fr_auto]">
      <div>
        <div className="mb-2 flex items-center gap-3 text-xs text-(--color-text-muted)">
          <span>
            {row.status === "to_process"
              ? "Assign a seat to check in (blank = auto-assign)"
              : `Seat ${row.seat ?? "—"} · change below`}
          </span>
          <span className="ml-auto flex gap-3">
            <i className="inline-block h-3 w-3 rounded-sm bg-emerald-500" /> assigned
            <i className="inline-block h-3 w-3 rounded-sm bg-(--color-admin-accent)" /> held for booking
            <i className="inline-block h-3 w-3 rounded-sm border border-(--color-border) bg-white" /> free
            <i className="inline-block h-3 w-3 rounded-sm bg-slate-300" /> taken
          </span>
        </div>
        {grid.isPending && <p className="text-sm text-(--color-text-muted)">Loading seat map…</p>}
        <div className="space-y-1">
          {rows.map(([rn, cells]) => (
            <div key={rn} className="flex items-center gap-1">
              <span className="w-6 text-right text-[10px] text-(--color-text-muted)">{rn}</span>
              {cells.map((c) => {
                const selectable = c.state === "available" || c.state === "held_own";
                const mine = row.flight_seat_id === c.id;
                return (
                  <button
                    key={c.id}
                    type="button"
                    disabled={!selectable && !mine}
                    title={`${c.label ?? "—"} ${c.state}`}
                    onClick={() => { setPicked(mine ? null : c.id); }}
                    className={`h-6 w-6 rounded-sm text-[9px] font-semibold ${
                      mine
                        ? "bg-emerald-500 text-white"
                        : picked === c.id
                          ? "bg-(--color-admin-accent) text-white"
                          : c.state === "held_own"
                            ? "border border-(--color-admin-accent) text-(--color-admin-accent)"
                            : c.state === "available"
                              ? "border border-(--color-border) bg-white hover:border-(--color-admin-accent)"
                              : "bg-slate-300 text-slate-500"
                    }`}
                  >
                    {c.label?.replace(String(rn), "")}
                  </button>
                );
              })}
            </div>
          ))}
        </div>
        {row.pax_checkin_id === null && (
          <div className="mt-3">
            <Button
              type="button"
              disabled={checkinMut.isPending}
              onClick={() => {
                checkinMut.mutate(
                  {
                    booking_segment_id: row.booking_segment_id,
                    booking_passenger_id: row.booking_passenger_id,
                    flight_seat_id: picked ?? undefined,
                  },
                  {
                    onSuccess: () => { setPicked(null); onDone(); },
                    onError: fail,
                  },
                );
              }}
            >
              {checkinMut.isPending ? "…" : picked === null ? "Auto-assign & check in" : `Check in to ${grid.data?.find((c) => c.id === picked)?.label ?? String(picked)}`}
            </Button>
          </div>
        )}
        {picked !== null && (
          <div className="mt-3 flex flex-wrap items-end gap-2">
            <Field label="Override reason">
              <Input
                value={reason}
                onChange={(e) => { setReason(e.target.value); }}
                placeholder="audited — why the change"
              />
            </Field>
            <Button
              type="button"
              disabled={assign.isPending || checkinMut.isPending}
              onClick={() => {
                if (row.pax_checkin_id === null) {
                  // handled by the check-in button above
                  return;
                }
                assign.mutate(
                  { checkin: row.pax_checkin_id, flight_seat_id: picked, reason: reason || undefined },
                  {
                    onSuccess: () => { setPicked(null); onDone(); },
                    onError: fail,
                  },
                );
              }}
            >
              {assign.isPending || checkinMut.isPending ? "…" : "Apply change"}
            </Button>
          </div>
        )}
        {err !== null && <ErrorText>{err}</ErrorText>}
      </div>

      {/* Counter checklist + row actions */}
      <div className="min-w-52 space-y-2 border-l border-(--color-border) pl-4">
        <h4 className="text-xs font-semibold uppercase tracking-wide text-(--color-text-muted)">Counter</h4>
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={row.id_verified}
            disabled={row.pax_checkin_id === null || check.isPending}
            onChange={(e) => {
              check.mutate(
                { checkin: row.pax_checkin_id ?? 0, id_verified: e.target.checked },
                { onError: fail },
              );
            }}
          />
          ID verified
        </label>
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={row.bag_added}
            disabled={row.pax_checkin_id === null || check.isPending}
            onChange={(e) => {
              check.mutate(
                { checkin: row.pax_checkin_id ?? 0, bag_added: e.target.checked },
                { onError: fail },
              );
            }}
          />
          Baggage added
        </label>
        <div className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={row.pass_issued}
            readOnly
            disabled
          />
          Boarding pass issued
          {!row.pass_issued && row.status === "checked_in" && (
            <Button
              type="button"
              variant="secondary"
              className="px-2 py-0.5 text-xs"
              disabled={issuePass.isPending}
              onClick={() => {
                issuePass.mutate(row.pax_checkin_id ?? 0, { onError: fail });
              }}
            >
              Issue
            </Button>
          )}
        </div>
        {actionable && row.pax_checkin_id !== null && (
          <div className="flex gap-2 pt-2">
            <Button
              type="button"
              variant="secondary"
              className="px-2 py-0.5 text-xs"
              disabled={offload.isPending}
              onClick={() => { offload.mutate(row.pax_checkin_id ?? 0, { onError: fail, onSuccess: onDone }); }}
            >
              Offload
            </Button>
            <Button
              type="button"
              variant="secondary"
              className="px-2 py-0.5 text-xs"
              disabled={noShow.isPending}
              onClick={() => { noShow.mutate(row.pax_checkin_id ?? 0, { onError: fail, onSuccess: onDone }); }}
            >
              No-show
            </Button>
          </div>
        )}
        {row.status === "docs_incomplete" && (
          <p className="text-xs text-orange-600">Document required — verify ID to issue the pass.</p>
        )}
        {row.seat_override_reason !== null && (
          <p className="text-xs text-(--color-text-muted)">Override: {row.seat_override_reason}</p>
        )}
      </div>
    </div>
  );
}

export default function CheckinPage() {
  const [flightId, setFlightId] = useState<number | null>(null);
  const [openRow, setOpenRow] = useState<number | null>(null);
  const [err, setErr] = useState<string | null>(null);

  const board = useOpsBoard({ window: "7d" });
  const desk = useCheckinDesk(flightId);
  const open = useOpenCheckin(flightId ?? 0);
  const complete = useCompleteCheckin(flightId ?? 0);
  useFlightCheckinChannel(flightId);

  const flights = board.data?.data ?? [];
  const data = desk.data;
  const sessionOpen = data?.session?.status === "open";

  const columns: ColumnDef<CheckinRow>[] = [
    {
      id: "name",
      header: "Name",
      cell: ({ row }) => (
        <div className="text-sm">
          <span className="font-semibold">{row.original.last_name}</span>, {row.original.first_name}
          <div className="text-xs text-(--color-text-muted)">{row.original.pnr}</div>
        </div>
      ),
    },
    {
      accessorKey: "type",
      header: "Type",
      cell: ({ row }) => (
        <span className="text-sm">
          {row.original.type}
          {row.original.type === "INF" && row.original.linked_adult !== null && (
            <div className="text-xs text-(--color-text-muted)">w/ {row.original.linked_adult}</div>
          )}
        </span>
      ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <Chip status={row.original.status} />,
    },
    {
      id: "bags",
      header: "Bags",
      cell: ({ row }) => <span className="text-sm">{row.original.baggage_count || "—"}</span>,
    },
    {
      id: "seat",
      header: "Seat",
      cell: ({ row }) => (
        <span className="font-mono text-sm font-semibold">{row.original.seat ?? "—"}</span>
      ),
    },
    {
      id: "pass",
      header: "Pass",
      cell: ({ row }) =>
        row.original.pass_issued ? (
          <span className="font-mono text-xs text-(--color-text-muted)">{row.original.pass_no}</span>
        ) : (
          <span className="text-xs text-(--color-text-muted)">—</span>
        ),
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) => (
        <Button
          type="button"
          variant="secondary"
          className="px-2 py-0.5 text-xs"
          onClick={() => {
            setOpenRow((o) => (o === row.original.booking_passenger_id ? null : row.original.booking_passenger_id));
          }}
        >
          {openRow === row.original.booking_passenger_id ? "Close" : row.original.status === "to_process" ? "Check in" : "Manage"}
        </Button>
      ),
    },
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h1 className="mr-auto text-2xl font-bold">Check-in desk</h1>
        <Field label="Flight">
          <Select
            value={flightId === null ? "" : String(flightId)}
            onChange={(e) => { setFlightId(e.target.value === "" ? null : Number(e.target.value)); setOpenRow(null); }}
          >
            <option value="">pick a departure…</option>
            {flights.map((f) => (
              <option key={f.id} value={f.id}>
                {f.flight_number} · {f.origin}→{f.destination}
              </option>
            ))}
          </Select>
        </Field>
        {data !== undefined && (
          <div className="flex gap-2">
            <Button
              type="button"
              variant="secondary"
              onClick={() => {
                void apiDownload(
                  `/admin/flights/${String(flightId)}/manifest?format=pdf`,
                  `manifest-${data.flight.flight_number}.pdf`,
                ).catch((e: unknown) => { setErr(e instanceof ApiError ? e.message : "Download failed."); });
              }}
            >
              Manifest PDF
            </Button>
            <Button
              type="button"
              variant="secondary"
              onClick={() => {
                void apiDownload(
                  `/admin/flights/${String(flightId)}/manifest?format=csv`,
                  `manifest-${data.flight.flight_number}.csv`,
                ).catch((e: unknown) => { setErr(e instanceof ApiError ? e.message : "Download failed."); });
              }}
            >
              CSV
            </Button>
          </div>
        )}
      </div>

      {data !== undefined && (
        <Card className="flex flex-wrap items-center gap-4 p-4">
          <div>
            <div className="text-xl font-bold">
              {data.flight.origin} → {data.flight.destination}
              <span className="ml-2 font-mono text-(--color-admin-accent)">{data.flight.flight_number}</span>
            </div>
            <div className="text-sm text-(--color-text-muted)">
              dep <DateTimeText value={data.flight.dep_at_utc} mode="datetime" />
              {" · "}gate {data.flight.terminal ?? "—"}/{data.flight.gate ?? "—"}
              {" · "}window <DateTimeText value={data.window.opens_at} mode="datetime" /> →{" "}
              <DateTimeText value={data.window.closes_at} mode="datetime" />
            </div>
          </div>
          <span className={`ml-auto rounded-full px-3 py-1 text-sm font-semibold ${
            data.session === null
              ? data.window.open ? "bg-amber-100 text-amber-700" : "bg-slate-200 text-slate-600"
              : sessionOpen ? "bg-emerald-100 text-emerald-700" : "bg-slate-200 text-slate-600"
          }`}>
            {data.session === null
              ? data.window.open ? "Not opened" : "Outside window"
              : sessionOpen ? "Check-in in progress" : "Check-in complete"}
          </span>
          {data.session === null && data.window.open && (
            <Button
              type="button"
              disabled={open.isPending}
              onClick={() => { open.mutate(undefined, { onError: (e) => { setErr(e instanceof ApiError ? e.message : "Failed."); } }); }}
            >
              {open.isPending ? "…" : "Open check-in"}
            </Button>
          )}
          {sessionOpen && (
            <Button
              type="button"
              disabled={complete.isPending}
              onClick={() => {
                complete.mutate(data.session?.id ?? 0, {
                  onError: (e) => { setErr(e instanceof ApiError ? e.message : "Failed."); },
                });
              }}
            >
              {complete.isPending ? "…" : "Complete"}
            </Button>
          )}
        </Card>
      )}
      {err !== null && <ErrorText>{err}</ErrorText>}

      {flightId !== null && desk.isPending && (
        <Card><p className="p-6 text-sm text-(--color-text-muted)">Loading passengers…</p></Card>
      )}

      {data !== undefined && (
        <Card>
          <DataTable
            columns={columns}
            data={data.rows}
            loading={desk.isFetching}
            emptyTitle="No passengers"
            emptyDescription="No confirmed bookings on this flight."
            expandedRow={(row) =>
              openRow === row.booking_passenger_id ? (
                <SeatPanel
                  row={row}
                  flightId={flightId ?? 0}
                  onDone={() => { setOpenRow(null); }}
                />
              ) : null
            }
          />
        </Card>
      )}

      {data !== undefined && (
        <Card className="flex flex-wrap items-center gap-6 p-4">
          <div className="flex items-center gap-2">
            <span className={`inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold ${
              data.summary.to_process === 0 ? "bg-emerald-100 text-emerald-700" : "bg-amber-100 text-amber-700"
            }`}>
              {data.summary.to_process === 0 ? "✓" : "!"}
            </span>
            <span className="text-sm font-semibold">
              {data.summary.to_process === 0
                ? "Check-in complete — passengers are ready to board"
                : `${String(data.summary.to_process)} to process`}
            </span>
          </div>
          <div className="ml-auto flex gap-6 text-sm">
            <span><strong>{data.summary.checked_in}</strong> checked-in</span>
            <span><strong>{data.summary.boarded}</strong> boarded</span>
            <span><strong>{data.summary.to_process}</strong> to-process</span>
            <span><strong>{data.summary.passes}</strong> passes issued</span>
            {data.summary.no_show > 0 && <span className="text-red-600"><strong>{data.summary.no_show}</strong> no-show</span>}
            {data.summary.offloaded > 0 && <span className="text-red-600"><strong>{data.summary.offloaded}</strong> offloaded</span>}
          </div>
        </Card>
      )}
    </div>
  );
}
