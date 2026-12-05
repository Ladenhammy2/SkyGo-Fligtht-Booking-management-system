import { useQuery } from "@tanstack/react-query";
import { SeatMap, StatusBadge, DateTimeText, EmptyState } from "@skygo/ui";
import { useState, type SyntheticEvent } from "react";
import { Link, useParams } from "react-router-dom";
import { api } from "@/api/client";
import type { Aircraft } from "@/api/types";

const TABS = ["Logbook", "Aircraft Layout", "Service & Maintenance", "Capability & Statistics"] as const;
type Tab = (typeof TABS)[number];

const cabinLabel: Record<string, string> = {
  first: "first",
  business: "business",
  premium_economy: "premium",
  economy: "economy",
};

export default function AircraftDetailPage() {
  const { id } = useParams<{ id: string }>();
  const [tab, setTab] = useState<Tab>("Aircraft Layout");

  const { data: aircraft, isLoading, error } = useQuery({
    queryKey: ["/admin/aircraft", id],
    queryFn: () => api.get<Aircraft>(`/admin/aircraft/${id ?? ""}`),
    enabled: id !== undefined,
  });

  if (isLoading) {
    return <div className="p-8 text-sm text-slate-500">Loading aircraft…</div>;
  }
  if (error || !aircraft) {
    return (
      <EmptyState
        title="Aircraft not found"
        description="The aircraft may have been removed."
      />
    );
  }

  const cabins = aircraft.cabin_totals ?? {};
  const totalSeats = Object.values(cabins).reduce((a, b) => a + b, 0);
  const seatSummary = Object.entries(cabins)
    .map(([cabin, n]) => `${String(n)} ${cabinLabel[cabin] ?? cabin}`)
    .join(" + ");

  return (
    <div className="space-y-5">
      {/* Dark header card — reg prominent, type/operator/base chips */}
      <div className="rounded-(--radius-lg) bg-(--color-navy-900) p-6 text-white shadow-sm">
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div>
            <div className="flex items-center gap-3">
              <h1 className="text-3xl font-bold tracking-tight">{aircraft.registration}</h1>
              <StatusBadge status={aircraft.status} />
            </div>
            <div className="mt-2 flex flex-wrap items-center gap-2 text-sm text-white/80">
              <span className="rounded-md bg-white/10 px-2 py-0.5 font-mono text-xs">
                {aircraft.aircraft_type?.iata_code ?? "—"}
              </span>
              <span>{aircraft.aircraft_type?.name ?? "Unknown type"}</span>
              <span className="text-white/40">·</span>
              <span>{aircraft.operator ?? "—"}</span>
              {aircraft.base_airport ? (
                <>
                  <span className="text-white/40">·</span>
                  <span className="rounded-md bg-white/10 px-2 py-0.5 text-xs">
                    {aircraft.base_airport.iata_code} {aircraft.base_airport.municipality ?? aircraft.base_airport.name}
                  </span>
                </>
              ) : null}
            </div>
          </div>
          {aircraft.seat_map_template ? (
            <Link
              to={`/fleet/seat-maps/${String(aircraft.seat_map_template.id)}`}
              className="rounded-md bg-white/10 px-3 py-2 text-xs font-medium text-white hover:bg-white/20"
            >
              Reconfigure → template v{String(aircraft.seat_map_template.version)}
            </Link>
          ) : null}
        </div>

        {/* KPI tiles */}
        <div className="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
          <div className="rounded-md bg-white/5 p-3">
            <div className="text-[10px] font-semibold uppercase tracking-wider text-white/50">Flight hours</div>
            <div className="mt-1 text-xl font-bold tabular-nums">
              {aircraft.flight_hours_total.toLocaleString()}
            </div>
          </div>
          <div className="rounded-md bg-white/5 p-3">
            <div className="text-[10px] font-semibold uppercase tracking-wider text-white/50">Flight cycles</div>
            <div className="mt-1 text-xl font-bold tabular-nums">
              {aircraft.flight_cycles_total.toLocaleString()}
            </div>
          </div>
          <div className="rounded-md bg-white/5 p-3">
            <div className="text-[10px] font-semibold uppercase tracking-wider text-white/50">Seat config</div>
            <div className="mt-1 text-xl font-bold tabular-nums">{totalSeats || "—"}</div>
            {seatSummary ? <div className="mt-0.5 text-[10px] text-white/50">{seatSummary}</div> : null}
          </div>
          <div className="rounded-md bg-white/5 p-3">
            <div className="text-[10px] font-semibold uppercase tracking-wider text-white/50">Manufactured</div>
            <div className="mt-1 text-xl font-bold tabular-nums">{aircraft.manufacture_year ?? "—"}</div>
            <div className="mt-0.5 text-[10px] text-white/50">{aircraft.serial_number ?? ""}</div>
          </div>
        </div>
      </div>

      {/* Tabs */}
      <div className="flex gap-1 border-b border-slate-200">
        {TABS.map((t) => (
          <button
            key={t}
            type="button"
            onClick={(e: SyntheticEvent) => {
              e.preventDefault();
              setTab(t);
            }}
            className={`border-b-2 px-3 py-2 text-sm font-medium transition-colors ${
              tab === t
                ? "border-(--color-admin-accent) text-(--color-admin-accent)"
                : "border-transparent text-slate-500 hover:text-slate-800"
            }`}
          >
            {t}
          </button>
        ))}
      </div>

      {tab === "Logbook" ? (
        <EmptyState
          title="No flights yet"
          description="Flight logbook entries appear once schedules and flights go live in Phase 4."
        />
      ) : null}

      {tab === "Aircraft Layout" ? (
        <div className="rounded-(--radius-lg) bg-white p-6 shadow-sm ring-1 ring-slate-200">
          {aircraft.seat_map_template?.seats?.length ? (
            <SeatMap seats={aircraft.seat_map_template.seats} />
          ) : (
            <EmptyState
              title="No seat map assigned"
              description="Assign an active seat-map template to see the cabin layout."
            />
          )}
        </div>
      ) : null}

      {tab === "Service & Maintenance" ? (
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="rounded-(--radius-lg) bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h3 className="text-sm font-semibold text-slate-800">Status</h3>
            <div className="mt-2"><StatusBadge status={aircraft.status} /></div>
            <dl className="mt-4 space-y-2 text-sm">
              <div className="flex justify-between">
                <dt className="text-slate-500">Base airport</dt>
                <dd>{aircraft.base_airport?.iata_code ?? "—"}</dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-slate-500">Serial number</dt>
                <dd>{aircraft.serial_number ?? "—"}</dd>
              </div>
              <div className="flex justify-between">
                <dt className="text-slate-500">Registered</dt>
                <dd>{aircraft.created_at ? <DateTimeText value={aircraft.created_at} /> : "—"}</dd>
              </div>
            </dl>
          </div>
          <div className="rounded-(--radius-lg) bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h3 className="text-sm font-semibold text-slate-800">Maintenance notes</h3>
            <p className="mt-2 whitespace-pre-wrap text-sm text-slate-600">
              {aircraft.maintenance_notes ?? "No notes recorded."}
            </p>
          </div>
        </div>
      ) : null}

      {tab === "Capability & Statistics" ? (
        <div className="rounded-(--radius-lg) bg-white p-5 shadow-sm ring-1 ring-slate-200">
          <dl className="grid gap-4 sm:grid-cols-3">
            <div>
              <dt className="text-xs uppercase tracking-wide text-slate-500">Range</dt>
              <dd className="mt-1 text-lg font-semibold tabular-nums">
                {aircraft.aircraft_type?.range_km?.toLocaleString() ?? "—"} km
              </dd>
            </div>
            <div>
              <dt className="text-xs uppercase tracking-wide text-slate-500">MTOW</dt>
              <dd className="mt-1 text-lg font-semibold tabular-nums">
                {aircraft.aircraft_type?.mtow_kg?.toLocaleString() ?? "—"} kg
              </dd>
            </div>
            <div>
              <dt className="text-xs uppercase tracking-wide text-slate-500">Cruise speed</dt>
              <dd className="mt-1 text-lg font-semibold tabular-nums">
                {aircraft.aircraft_type?.cruise_speed_kmh?.toLocaleString() ?? "—"} km/h
              </dd>
            </div>
            <div>
              <dt className="text-xs uppercase tracking-wide text-slate-500">Typical seats</dt>
              <dd className="mt-1 text-lg font-semibold tabular-nums">
                {aircraft.aircraft_type?.typical_seats ?? "—"}
              </dd>
            </div>
            <div>
              <dt className="text-xs uppercase tracking-wide text-slate-500">Configured seats</dt>
              <dd className="mt-1 text-lg font-semibold tabular-nums">{totalSeats || "—"}</dd>
            </div>
            <div>
              <dt className="text-xs uppercase tracking-wide text-slate-500">Utilization</dt>
              <dd className="mt-1 text-lg font-semibold tabular-nums">
                {aircraft.flight_cycles_total > 0
                  ? `${(aircraft.flight_hours_total / aircraft.flight_cycles_total).toFixed(1)} h/cycle`
                  : "—"}
              </dd>
            </div>
          </dl>
        </div>
      ) : null}
    </div>
  );
}
