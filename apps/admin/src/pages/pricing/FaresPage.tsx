import { useState } from "react";
import type { ColumnDef, SortingState, Updater } from "@tanstack/react-table";
import { DataTable, DateTimeText, MoneyText, StatusBadge } from "@skygo/ui";
import { useBulkFares, useResourceList } from "@/api/hooks";
import type { BookingClass, Fare, FareFamily, NetworkRoute, PaxTypeCode, TripTypeCode } from "@/api/types";
import { ApiError } from "@/api/client";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";
import { SearchSelect, type SearchPick } from "@/components/SearchSelect";

const paxOpts: { value: PaxTypeCode; label: string }[] = [
  { value: "ADT", label: "Adult" },
  { value: "CHD", label: "Child" },
  { value: "INF", label: "Infant" },
];
const tripOpts: { value: TripTypeCode; label: string }[] = [
  { value: "one_way", label: "One way" },
  { value: "round_trip", label: "Round trip" },
];

const routeLabel = (r: NetworkRoute): string =>
  `${r.origin?.iata_code ?? "?"} → ${r.destination?.iata_code ?? "?"}`;

const columns: ColumnDef<Fare>[] = [
  {
    id: "route",
    header: "Route",
    cell: ({ row }) => {
      const r = row.original.route;
      return r ? (
        <span className="font-mono">
          {r.origin?.iata_code} → {r.destination?.iata_code}
        </span>
      ) : (
        `#${String(row.original.route_id)}`
      );
    },
  },
  {
    id: "family",
    header: "Family",
    cell: ({ row }) => row.original.fare_family?.code ?? `#${String(row.original.fare_family_id)}`,
  },
  { accessorKey: "pax_type", header: "Pax" },
  {
    accessorKey: "trip_type",
    header: "Trip",
    cell: ({ row }) => (row.original.trip_type === "round_trip" ? "Return" : "One way"),
  },
  {
    accessorKey: "amount_minor",
    header: "Amount",
    cell: ({ row }) => <MoneyText minor={row.original.amount_minor} currency={row.original.currency_code} />,
  },
  {
    accessorKey: "travel_from",
    header: "Valid from",
    cell: ({ row }) => <DateTimeText value={row.original.travel_from} mode="date" />,
  },
  {
    accessorKey: "travel_to",
    header: "Valid to",
    cell: ({ row }) => <DateTimeText value={row.original.travel_to} mode="date" />,
  },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

export default function FaresPage() {
  const [sorting, setSorting] = useState<SortingState>([]);
  const [routeFilter, setRouteFilter] = useState<SearchPick | null>(null);
  const [params, setParams] = useState<Record<string, string | number | boolean | undefined>>({
    page: 1, per_page: 50,
  });
  const list = useResourceList<Fare>("/admin/fares", {
    ...params,
    route_id: routeFilter?.id,
  });

  /* bulk editor state */
  const [routes, setRoutes] = useState<SearchPick[]>([]);
  const [family, setFamily] = useState<SearchPick | null>(null);
  const [bookingClass, setBookingClass] = useState<SearchPick | null>(null);
  const [pax, setPax] = useState<PaxTypeCode>("ADT");
  const [trip, setTrip] = useState<TripTypeCode>("one_way");
  const [amount, setAmount] = useState<string>("");
  const [currency, setCurrency] = useState<string>("USD");
  const [from, setFrom] = useState<string>("");
  const [to, setTo] = useState<string>("");
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const bulk = useBulkFares();

  const submitBulk = async () => {
    setError(null);
    setNotice(null);
    if (routes.length === 0 || !family || !bookingClass || amount === "" || !from || !to) {
      setError("Pick at least one route plus family, class, amount and validity window.");
      return;
    }
    try {
      await bulk.mutateAsync({
        route_ids: routes.map((r) => r.id),
        fare_family_id: family.id,
        booking_class_id: bookingClass.id,
        pax_type: pax,
        trip_type: trip,
        currency_code: currency.toUpperCase(),
        amount_minor: Math.round(Number(amount) * 100),
        travel_from: from,
        travel_to: to,
      });
      setNotice("Bulk fare update staged for approval — applies once a checker approves.");
      setRoutes([]);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Bulk update failed");
    }
  };

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;

  return (
    <div className="space-y-4">
      <p className="text-xs text-(--color-text-muted)">
        Fare writes are maker-checker — staged requests apply after a second user approves.
      </p>
      {notice && <p className="text-sm text-(--color-text-muted)">{notice}</p>}

      {/* Fare calendar bulk editor */}
      <Card title="Bulk fare editor">
        <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
          <div className="col-span-2">
            <Field label="Routes (multi)">
              <div className="space-y-2">
                <SearchSelect<NetworkRoute>
                  endpoint="/admin/routes?status=active"
                  value={null}
                  onChange={(v) => {
                    if (v && !routes.some((r) => r.id === v.id)) {
                      setRoutes((rs) => [...rs, v]);
                    }
                  }}
                  getLabel={routeLabel}
                  getHint={(r) => r.distance_nm ? `${String(r.distance_nm)} nm` : undefined}
                  placeholder="Add route…"
                />
                {routes.length > 0 && (
                  <div className="flex flex-wrap gap-1">
                    {routes.map((r) => (
                      <button
                        key={r.id}
                        type="button"
                        onClick={() => { setRoutes((rs) => rs.filter((x) => x.id !== r.id)); }}
                        className="rounded-full border border-(--color-border) px-2 py-0.5 text-xs hover:bg-(--color-app-bg)"
                        title="Remove"
                      >
                        {r.label} ×
                      </button>
                    ))}
                  </div>
                )}
              </div>
            </Field>
          </div>
          <Field label="Fare family">
            <SearchSelect<FareFamily>
              endpoint="/admin/fare-families?status=active"
              value={family}
              onChange={setFamily}
              getLabel={(f) => `${f.code} — ${f.name}`}
              getHint={(f) => f.cabin.replace("_", " ")}
            />
          </Field>
          <Field label="Booking class">
            <SearchSelect<BookingClass>
              endpoint="/admin/booking-classes"
              value={bookingClass}
              onChange={setBookingClass}
              getLabel={(b) => `${b.code} — ${b.name}`}
              getHint={(b) => b.cabin.replace("_", " ")}
            />
          </Field>
          <Field label="Pax type">
            <Select value={pax} onChange={(e) => { setPax(e.target.value as PaxTypeCode); }}>
              {paxOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </Select>
          </Field>
          <Field label="Trip type">
            <Select value={trip} onChange={(e) => { setTrip(e.target.value as TripTypeCode); }}>
              {tripOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
            </Select>
          </Field>
          <Field label="Amount">
            <Input type="number" min="0" step="0.01" value={amount}
              onChange={(e) => { setAmount(e.target.value); }} placeholder="289.00" />
          </Field>
          <Field label="Currency">
            <Input value={currency} maxLength={3}
              onChange={(e) => { setCurrency(e.target.value.toUpperCase()); }} placeholder="USD" />
          </Field>
          <Field label="Travel from">
            <Input type="date" value={from} onChange={(e) => { setFrom(e.target.value); }} />
          </Field>
          <Field label="Travel to">
            <Input type="date" value={to} onChange={(e) => { setTo(e.target.value); }} />
          </Field>
        </div>
        <div className="mt-4 flex items-center gap-3">
          <Button onClick={() => { void submitBulk(); }} disabled={bulk.isPending}>
            Stage {routes.length > 0 ? `${String(routes.length)} fare row${routes.length > 1 ? "s" : ""}` : "bulk update"}
          </Button>
          {error && <ErrorText>{error}</ErrorText>}
        </div>
      </Card>

      {/* Filter + list */}
      <Card
        title="Fares"
        actions={
          <div className="w-64">
            <SearchSelect<NetworkRoute>
              endpoint="/admin/routes"
              value={routeFilter}
              onChange={setRouteFilter}
              getLabel={routeLabel}
              placeholder="Filter by route…"
            />
          </div>
        }
      >
        <DataTable<Fare>
          columns={columns}
          data={rows}
          loading={list.isLoading}
          emptyTitle="No fares"
          emptyDescription="Stage fares via the bulk editor above or the fares API."
          serverSide={{
            sorting,
            onSortingChange: (u: Updater<SortingState>) => { setSorting(typeof u === "function" ? u(sorting) : u); },
            pageCount: meta?.last_page ?? 1,
            pageIndex: (meta?.current_page ?? 1) - 1,
            pageSize: meta?.per_page ?? 50,
            totalRows: meta?.total,
            onPageChange: (index, size) => { setParams((p) => ({ ...p, page: index + 1, per_page: size })); },
          }}
        />
      </Card>
    </div>
  );
}
