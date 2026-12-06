import { useState } from "react";
import { ChevronDown, ChevronRight } from "lucide-react";
import type { ColumnDef } from "@tanstack/react-table";
import { DataTable, DateTimeText, StatusBadge } from "@skygo/ui";
import { Button, Card, ErrorText, Field, Input } from "@/components/ui";
import { ApiError } from "@/api/client";
import {
  useAdjustInventory,
  useConfirmHold,
  useFlightAvailability,
  useFlightHolds,
  useInventoryAdjustments,
  usePaymentReceived,
  useReleaseHold,
} from "@/api/hooks";
import type { AvailabilityClass, Hold, InventoryAdjustment } from "@/api/types";

const adjustmentColumns: ColumnDef<InventoryAdjustment>[] = [
  {
    accessorKey: "created_at",
    header: "When",
    cell: ({ row }) => <DateTimeText value={row.original.created_at ?? ""} />,
  },
  {
    accessorKey: "delta",
    header: "Delta",
    cell: ({ row }) => (
      <span className="font-mono">
        {row.original.delta > 0 ? `+${String(row.original.delta)}` : row.original.delta}
      </span>
    ),
  },
  { accessorKey: "reason", header: "Reason" },
  {
    id: "by",
    header: "By",
    cell: ({ row }) => row.original.user?.name ?? "—",
  },
];

const holdColumns: ColumnDef<Hold>[] = [
  {
    accessorKey: "reference",
    header: "Ref",
    cell: ({ row }) => (
      <span className="font-mono text-xs">
        {row.original.reference ?? `#${String(row.original.id)}`}
      </span>
    ),
  },
  {
    accessorKey: "passenger_name",
    header: "Passenger",
    cell: ({ row }) => row.original.passenger_name ?? "—",
  },
  {
    id: "units",
    header: "Units",
    cell: ({ row }) => (
      <span className="tabular-nums">
        {(row.original.items ?? []).reduce((s, i) => s + i.qty, 0)}
      </span>
    ),
  },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
  {
    accessorKey: "expires_at",
    header: "Expires",
    cell: ({ row }) => (
      <span className="text-xs"><DateTimeText value={row.original.expires_at ?? ""} /></span>
    ),
  },
  {
    id: "actions",
    header: "",
    cell: ({ row }) => (
      <div className="text-right"><HoldActions hold={row.original} /></div>
    ),
  },
];

function AdjustRow({ inv }: { inv: AvailabilityClass }) {
  const [open, setOpen] = useState(false);
  const [delta, setDelta] = useState("");
  const [reason, setReason] = useState("");
  const [overbooking, setOverbooking] = useState(false);
  const [msg, setMsg] = useState<string | null>(null);
  const adjust = useAdjustInventory(inv.id);
  const { data: history } = useInventoryAdjustments(open ? inv.id : null);

  const submit = () => {
    setMsg(null);
    adjust.mutate(
      { delta: Number(delta), reason, overbooking },
      {
        onSuccess: () => {
          setDelta("");
          setReason("");
          setOverbooking(false);
        },
        onError: (e) => { setMsg(e instanceof ApiError ? e.message : "Adjustment failed"); },
      },
    );
  };

  return (
    <div className="border-t border-(--color-app-bg) first:border-t-0">
      <button
        type="button"
        className="flex w-full items-center gap-3 px-3 py-2.5 text-left hover:bg-(--color-app-bg)/60"
        onClick={() => { setOpen(!open); }}
      >
        {open ? <ChevronDown className="h-4 w-4 text-(--color-admin-muted)" />
          : <ChevronRight className="h-4 w-4 text-(--color-admin-muted)" />}
        <span className="w-10 font-mono font-semibold">
          {inv.code ?? "—"}
        </span>
        <span className="min-w-24 capitalize text-(--color-admin-muted)">
          {inv.cabin.replace("_", " ")}
        </span>
        <span className="ml-auto flex items-center gap-4 text-sm tabular-nums">
          <span title="Authorized">auth <b>{inv.authorized}</b></span>
          <span title="Sold">sold <b>{inv.sold}</b></span>
          <span title="Held">held <b>{inv.held}</b></span>
          <span title="Available" className={inv.available <= 0 ? "font-bold text-red-600" : "font-bold text-emerald-700"}>
            avail {inv.available}
          </span>
          {inv.overbooking_allowed && (
            <span className="rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-medium text-amber-800">OB</span>
          )}

        </span>
      </button>
      {open && (
        <div className="space-y-3 bg-(--color-app-bg)/40 px-4 py-3">
          <div className="flex flex-wrap items-end gap-3">
            <Field label="Delta">
              <Input type="number" className="w-24"
                value={delta} onChange={(e) => { setDelta(e.target.value); }} placeholder="-2 / +5" />
            </Field>
            <div className="min-w-48 flex-1">
              <Field label="Reason (audited)">
                <Input value={reason}
                  onChange={(e) => { setReason(e.target.value); }} placeholder="e.g. crew rest seats released" />
              </Field>
            </div>
            <label className="flex items-center gap-1.5 pb-2 text-xs">
              <input type="checkbox" checked={overbooking}
                onChange={(e) => { setOverbooking(e.target.checked); }} />
              Allow overbooking
            </label>
            <Button type="button" disabled={delta === "" || reason.trim() === "" || adjust.isPending}
              onClick={submit}>
              {adjust.isPending ? "Saving…" : "Apply"}
            </Button>
          </div>
          {msg && <ErrorText>{msg}</ErrorText>}
          {(history ?? []).length > 0 && (
            <DataTable
              columns={adjustmentColumns}
              data={history ?? []}
              emptyTitle="No adjustments"
              emptyDescription="Inventory changes appear here."
            />
          )}
        </div>
      )}
    </div>
  );
}

function HoldActions({ hold }: { hold: Hold }) {
  const confirm = useConfirmHold();
  const release = useReleaseHold();
  const paid = usePaymentReceived();
  const busy = confirm.isPending || release.isPending || paid.isPending;

  if (hold.status !== "active" && hold.status !== "expired") return null;

  return (
    <span className="flex gap-1.5">
      {hold.status === "active" && (
        <>
          <Button type="button" variant="secondary" disabled={busy}
            onClick={() => { confirm.mutate(hold.id); }}>Confirm</Button>
          <Button type="button" variant="secondary" disabled={busy}
            onClick={() => { release.mutate(hold.id); }}>Release</Button>
        </>
      )}
      {hold.status === "expired" && (
        <Button type="button" variant="secondary" disabled={busy}
          onClick={() => { paid.mutate(hold.id); }}>Payment received</Button>
      )}
    </span>
  );
}

export function InventoryPanel({ flightId }: { flightId: number }) {
  const { data: availability } = useFlightAvailability(flightId);
  const { data: holds } = useFlightHolds(flightId);

  return (
    <Card title="Inventory">
      <div className="rounded-lg border border-(--color-app-bg)">
        {(availability?.classes ?? []).map((inv) => (
          <AdjustRow key={inv.id} inv={inv} />
        ))}
        {(availability?.classes ?? []).length === 0 && (
          <p className="px-3 py-4 text-sm text-(--color-admin-muted)">
            Publish the flight to seed per-class inventory.
          </p>
        )}
      </div>
      {availability !== undefined && (
        <p className="mt-2 text-xs text-(--color-admin-muted)">
          Seats — available {availability.seats.available} · held {availability.seats.held} ·
          sold {availability.seats.sold} · blocked {availability.seats.blocked}
        </p>
      )}

      {(holds ?? []).length > 0 && (
        <div className="mt-5">
          <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-(--color-admin-muted)">
            Holds
          </p>
          <DataTable
            columns={holdColumns}
            data={holds ?? []}
            emptyTitle="No holds"
            emptyDescription="Active and expired holds appear here."
          />
        </div>
      )}
    </Card>
  );
}
