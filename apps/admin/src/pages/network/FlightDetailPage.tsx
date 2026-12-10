import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { DateTimeText, SeatMap, StatusBadge, type SeatMapCell } from "@skygo/ui";
import {
  AlertTriangle,
  ArrowLeft,
  CheckCircle2,
  OctagonAlert,
  Send,
} from "lucide-react";
import { Link, useParams } from "react-router-dom";
import { api, ApiError } from "@/api/client";
import {
  usePublishFlight,
  useToggleSeatBlock,
  useUpdateFlightStatus,
  useUpdateResource,
} from "@/api/hooks";
import { InventoryPanel } from "./InventoryPanel";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";
import type { Aircraft, Flight, FlightConflict, FlightSeat, FlightStatus, Paginated } from "@/api/types";

const TRANSITIONS: FlightStatus[] = [
  "scheduled", "delayed", "boarding", "departed", "arrived", "cancelled", "diverted",
];

function Conflicts({ flightId }: { flightId: number }) {
  const { data } = useQuery({
    queryKey: ["/admin/flights", flightId, "conflicts"],
    queryFn: () =>
      api.get<{ conflicts: FlightConflict[]; errors: boolean }>(
        `/admin/flights/${String(flightId)}/conflicts`,
      ),
  });
  const conflicts = data?.conflicts ?? [];
  if (conflicts.length === 0) {
    return (
      <p className="flex items-center gap-2 text-sm text-emerald-700">
        <CheckCircle2 className="h-4 w-4" /> No conflicts detected.
      </p>
    );
  }
  return (
    <ul className="space-y-1.5">
      {conflicts.map((c, i) => (
        <li
          key={i}
          className={`flex items-start gap-2 rounded-lg border p-2 text-sm ${
            c.severity === "error"
              ? "border-red-300 bg-red-50 text-red-800"
              : "border-amber-300 bg-amber-50 text-amber-800"
          }`}
        >
          {c.severity === "error" ? (
            <OctagonAlert className="mt-0.5 h-4 w-4 shrink-0" />
          ) : (
            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
          )}
          <span>
            <span className="font-semibold">{c.code}</span> — {c.message}
          </span>
        </li>
      ))}
    </ul>
  );
}

function StatusPanel({ flight }: { flight: Flight }) {
  const [status, setStatus] = useState<FlightStatus>(flight.status);
  const [reason, setReason] = useState("");
  const [msg, setMsg] = useState<string | null>(null);
  const update = useUpdateFlightStatus(flight.id);

  const onSubmit = () => {
    setMsg(null);
    update.mutate(
      { status, reason: reason || undefined },
      {
        onSuccess: () => { setReason(""); },
        onError: (e) => { setMsg(e instanceof ApiError ? e.message : "Update failed"); },
      },
    );
  };

  return (
    <Card title="Status">
      <div className="flex flex-wrap items-end gap-2">
        <Field label="New status">
          <Select value={status} onChange={(e) => { setStatus(e.target.value as FlightStatus); }}>
            {TRANSITIONS.map((s) => (
              <option key={s} value={s}>{s}</option>
            ))}
          </Select>
        </Field>
        <Field label="Reason (optional)">
          <Input value={reason} onChange={(e) => { setReason(e.target.value); }} placeholder="e.g. late inbound" />
        </Field>
        <Button type="button" onClick={onSubmit} disabled={update.isPending}>
          {update.isPending ? "Updating…" : "Update status"}
        </Button>
      </div>
      {msg && <ErrorText>{msg}</ErrorText>}
      <div className="mt-4">
        <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-(--color-admin-muted)">History</p>
        <ol className="space-y-1.5 border-l-2 border-(--color-border) pl-4">
          {(flight.status_events ?? []).map((ev) => (
            <li key={ev.id} className="text-sm">
              <span className="font-medium">{ev.from_status ?? "created"}</span>
              {" → "}
              <span className="font-semibold">{ev.to_status}</span>
              {ev.reason ? <span className="text-(--color-admin-muted)"> — {ev.reason}</span> : null}
              <span className="ml-2 text-xs text-(--color-admin-muted)">
                <DateTimeText value={ev.created_at} />
              </span>
            </li>
          ))}
        </ol>
      </div>
    </Card>
  );
}

function AssignAircraft({ flight }: { flight: Flight }) {
  const { data: aircraftList } = useQuery({
    queryKey: ["/admin/aircraft", "for-flight", flight.aircraft_type_id],
    queryFn: () =>
      api.get<Paginated<Aircraft>>(
        `/admin/aircraft?aircraft_type_id=${String(flight.aircraft_type_id)}&per_page=100`,
      ),
  });
  const update = useUpdateResource<Flight>("/admin/flights");
  const [msg, setMsg] = useState<string | null>(null);

  const onAssign = (value: string) => {
    setMsg(null);
    update.mutate(
      { id: flight.id, ...(value === "" ? { aircraft_id: null } : { aircraft_id: Number(value) }) },
      {
        onError: (e) => { setMsg(e instanceof ApiError ? e.message : "Assignment failed"); },
      },
    );
  };

  return (
    <Field label="Assigned aircraft">
      <Select
        value={flight.aircraft_id ?? ""}
        onChange={(e) => { onAssign(e.target.value); }}
        disabled={update.isPending}
      >
        <option value="">Unassigned</option>
        {(aircraftList?.data ?? []).map((a) => (
          <option key={a.id} value={a.id}>
            {a.registration} ({a.status})
          </option>
        ))}
      </Select>
      {msg && <ErrorText>{msg}</ErrorText>}
    </Field>
  );
}

export default function FlightDetailPage() {
  const { id } = useParams<{ id: string }>();
  const flightId = Number(id);
  const { data: flight, isLoading, error } = useQuery({
    queryKey: ["/admin/flights", flightId],
    queryFn: () => api.get<Flight>(`/admin/flights/${String(flightId)}`),
  });
  const { data: seatsData } = useQuery({
    queryKey: ["/admin/flights", flightId, "seats"],
    queryFn: () => api.get<FlightSeat[]>(`/admin/flights/${String(flightId)}/seats`),
    enabled: flight?.published_at != null,
  });
  const publish = usePublishFlight(flightId);
  const [publishMsg, setPublishMsg] = useState<string | null>(null);
  const toggleBlock = useToggleSeatBlock(flightId);
  const [blockMsg, setBlockMsg] = useState<string | null>(null);

  if (isLoading) return <p className="p-6 text-sm text-(--color-admin-muted)">Loading…</p>;
  if (error !== null || flight == null) {
    return <p className="p-6 text-sm text-red-600">Flight not found.</p>;
  }

  const seats: SeatMapCell[] = (seatsData ?? []).map((s) => ({
    row_number: s.row_number,
    column_index: s.column_index,
    seat_letter: s.seat_letter,
    kind: s.kind,
    cabin: s.cabin,
    seat_type: s.seat_type,
    is_exit: s.is_exit,
    is_accessible: s.is_accessible,
    is_bassinet: s.is_bassinet,
    block_label: s.block_label,
  }));
  const seatState = (cell: SeatMapCell): "available" | "held" | "occupied" => {
    const fs = seatsData?.find(
      (s) => s.row_number === cell.row_number && s.column_index === cell.column_index,
    );
    if (fs?.status === "held" || fs?.status === "blocked") return "held";
    if (fs?.status === "sold" || fs?.status === "occupied") return "occupied";
    return "available";
  };

  const onPublish = () => {
    setPublishMsg(null);
    publish.mutate(undefined, {
      onError: (e) => {
        if (e instanceof ApiError) {
          const msgs = e.fields ? Object.values(e.fields).flat() : [];
          setPublishMsg(msgs.length > 0 ? msgs.join(" ") : e.message);
        } else {
          setPublishMsg("Publish failed");
        }
      },
    });
  };

  return (
    <div className="space-y-4">
      <div className="flex items-center gap-3">
        <Link to="/network/flights" className="text-(--color-admin-muted) hover:text-(--color-admin-accent)">
          <ArrowLeft className="h-5 w-5" />
        </Link>
        <h1 className="text-xl font-bold">{flight.flight_number}</h1>
        <span className="text-sm text-(--color-admin-muted)">{flight.flight_date}</span>
        <StatusBadge status={flight.status} />
        {flight.published_at !== null && (
          <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-800">
            published
          </span>
        )}
        {flight.is_manual && (
          <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
            manual
          </span>
        )}
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card title="Route & times">
          <p className="mb-3 text-lg font-semibold">
            {flight.route?.origin?.iata_code ?? "?"} → {flight.route?.destination?.iata_code ?? "?"}
          </p>
          <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
            <dt className="text-(--color-admin-muted)">Departure</dt>
            <dd>
              <DateTimeText value={flight.dep_at_utc} timezone={flight.route?.origin?.timezone ?? undefined} />
              <span className="ml-1 text-xs text-(--color-admin-muted)">
                {flight.route?.origin?.timezone ?? "UTC"}
              </span>
            </dd>
            <dt className="text-(--color-admin-muted)">Arrival</dt>
            <dd>
              <DateTimeText value={flight.arr_at_utc} timezone={flight.route?.destination?.timezone ?? undefined} />
              <span className="ml-1 text-xs text-(--color-admin-muted)">
                {flight.route?.destination?.timezone ?? "UTC"}
              </span>
            </dd>
            <dt className="text-(--color-admin-muted)">Dep gate</dt>
            <dd>{flight.dep_terminal ?? "—"}{flight.dep_gate !== null ? ` / ${flight.dep_gate}` : ""}</dd>
            <dt className="text-(--color-admin-muted)">Arr gate</dt>
            <dd>{flight.arr_terminal ?? "—"}{flight.arr_gate !== null ? ` / ${flight.arr_gate}` : ""}</dd>
            <dt className="text-(--color-admin-muted)">Schedule</dt>
            <dd>{flight.schedule !== null ? `#${String(flight.schedule_id ?? "")}` : "manual"}</dd>
            <dt className="text-(--color-admin-muted)">Aircraft type</dt>
            <dd>{flight.aircraft_type?.iata_code ?? "—"}</dd>
          </dl>
          <div className="mt-4">
            <AssignAircraft flight={flight} />
          </div>
        </Card>

        <Card
          title="Conflicts"
          actions={
            flight.published_at === null ? (
              <Button type="button" onClick={onPublish} disabled={publish.isPending}>
                <Send className="mr-1.5 h-3.5 w-3.5" />
                {publish.isPending ? "Publishing…" : "Publish"}
              </Button>
            ) : undefined
          }
        >
          <Conflicts flightId={flight.id} />
          {publishMsg && <div className="mt-2"><ErrorText>{publishMsg}</ErrorText></div>}
        </Card>
      </div>

      <StatusPanel flight={flight} />

      {flight.published_at !== null && <InventoryPanel flightId={flight.id} />}

      {flight.published_at !== null && seats.length > 0 && (
        <Card title="Seat map">
          <p className="mb-2 text-xs text-(--color-admin-muted)">
            Click a seat to block/unblock it.
          </p>
          <SeatMap
            seats={seats}
            seatState={seatState}
            onSeatClick={(cell) => {
              const fs = seatsData?.find(
                (s) => s.row_number === cell.row_number && s.column_index === cell.column_index,
              );
              if (fs !== undefined) {
                setBlockMsg(null);
                toggleBlock.mutate(fs.id, {
                  onError: (e) => {
                    setBlockMsg(e instanceof ApiError ? e.message : "Block toggle failed");
                  },
                });
              }
            }}
          />
          {blockMsg && <div className="mt-2"><ErrorText>{blockMsg}</ErrorText></div>}
        </Card>
      )}
    </div>
  );
}
