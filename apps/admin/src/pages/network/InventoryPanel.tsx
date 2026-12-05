import { useState } from "react";
import { ChevronDown, ChevronRight } from "lucide-react";
import { DateTimeText, StatusBadge } from "@skygo/ui";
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
import type { AvailabilityClass, Hold } from "@/api/types";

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
            <table className="w-full text-xs">
              <thead>
                <tr className="text-left text-(--color-admin-muted)">
                  <th className="py-1 font-medium">When</th>
                  <th className="py-1 font-medium">Delta</th>
                  <th className="py-1 font-medium">Reason</th>
                  <th className="py-1 font-medium">By</th>
                </tr>
              </thead>
              <tbody>
                {(history ?? []).map((a) => (
                  <tr key={a.id} className="border-t border-(--color-app-bg)">
                    <td className="py-1"><DateTimeText value={a.created_at ?? ""} /></td>
                    <td className="py-1 font-mono">{a.delta > 0 ? `+${String(a.delta)}` : a.delta}</td>
                    <td className="py-1">{a.reason}</td>
                    <td className="py-1">{a.user?.name ?? "—"}</td>
                  </tr>
                ))}
              </tbody>
            </table>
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
          <table className="w-full text-sm">
            <thead>
              <tr className="text-left text-xs text-(--color-admin-muted)">
                <th className="py-1 font-medium">Ref</th>
                <th className="py-1 font-medium">Passenger</th>
                <th className="py-1 font-medium">Units</th>
                <th className="py-1 font-medium">Status</th>
                <th className="py-1 font-medium">Expires</th>
                <th className="py-1 font-medium" />
              </tr>
            </thead>
            <tbody>
              {(holds ?? []).map((h) => (
                <tr key={h.id} className="border-t border-(--color-app-bg)">
                  <td className="py-1.5 font-mono text-xs">{h.reference ?? `#${String(h.id)}`}</td>
                  <td className="py-1.5">{h.passenger_name ?? "—"}</td>
                  <td className="py-1.5 tabular-nums">
                    {(h.items ?? []).reduce((s, i) => s + i.qty, 0)}
                  </td>
                  <td className="py-1.5"><StatusBadge status={h.status} /></td>
                  <td className="py-1.5 text-xs"><DateTimeText value={h.expires_at ?? ""} /></td>
                  <td className="py-1.5 text-right"><HoldActions hold={h} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  );
}
