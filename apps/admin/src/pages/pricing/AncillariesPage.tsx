import { useState, type SyntheticEvent } from "react";
import type { ColumnDef, SortingState, Updater } from "@tanstack/react-table";
import { DataTable, MoneyText, StatusBadge } from "@skygo/ui";
import { X } from "lucide-react";
import { z } from "zod";
import { ApiError } from "@/api/client";
import { useCreateResource, useDeleteResource, useResourceList, useUpdateResource } from "@/api/hooks";
import type {
  Ancillary, AncillaryCategory, AncillaryPer, AncillaryPrice,
  BookingClass, NetworkRoute,
} from "@/api/types";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";
import { SearchSelect, type SearchPick } from "@/components/SearchSelect";

const catOpts: { value: AncillaryCategory; label: string }[] = [
  { value: "seat_fee", label: "Seat fee" },
  { value: "baggage", label: "Baggage" },
  { value: "meal", label: "Meal" },
  { value: "priority", label: "Priority" },
  { value: "lounge", label: "Lounge" },
  { value: "sports", label: "Sports" },
  { value: "assistance", label: "Assistance" },
  { value: "hotel", label: "Hotel (partner)" },
  { value: "transfer", label: "Airport transfer" },
  { value: "car", label: "Car rental" },
  { value: "other", label: "Other" },
];
const perOpts: { value: AncillaryPer; label: string }[] = [
  { value: "booking", label: "Per booking" },
  { value: "passenger", label: "Per passenger" },
  { value: "segment", label: "Per flight" },
  { value: "pax_segment", label: "Per pax × flight" },
];
const statusOpts = [
  { value: "active", label: "Active" },
  { value: "inactive", label: "Inactive" },
];

interface PriceRow {
  route: SearchPick | null;
  seat_type: string;
  booking_class: SearchPick | null;
  currency_code: string;
  amount: string; // major units in the form; converted to minor on submit
}

interface AncForm {
  code: string;
  name: string;
  category: AncillaryCategory;
  per: AncillaryPer;
  status: "active" | "inactive";
  max_per_booking: string;
  max_per_pax: string;
  max_per_segment: string;
  window_open_hours: string;
  window_close_hours: string;
  priced: boolean;
  refundable: boolean;
  void_hours: string;
  description: string;
  prices: PriceRow[];
}

const schema = z.object({
  code: z.string().min(1, "Code is required").max(30).toUpperCase(),
  name: z.string().min(1, "Name is required"),
  category: z.enum(["seat_fee", "baggage", "meal", "priority", "lounge", "sports", "assistance", "hotel", "transfer", "car", "other"]),
  per: z.enum(["booking", "passenger", "segment", "pax_segment"]),
  status: z.enum(["active", "inactive"]),
});

const numOrNull = (v: string): number | null =>
  v.trim() === "" ? null : Math.max(0, Math.trunc(Number(v)));

const toForm = (a: Ancillary): AncForm => ({
  code: a.code,
  name: a.name,
  category: a.category,
  per: a.per,
  status: a.status,
  max_per_booking: a.max_per_booking?.toString() ?? "",
  max_per_pax: a.max_per_pax?.toString() ?? "",
  max_per_segment: a.max_per_segment?.toString() ?? "",
  window_open_hours: a.window_open_hours?.toString() ?? "",
  window_close_hours: a.window_close_hours?.toString() ?? "",
  priced: a.priced,
  refundable: a.refundable,
  void_hours: a.void_hours.toString(),
  description: a.description ?? "",
  prices: (a.prices ?? []).map((p: AncillaryPrice) => ({
    route: p.route_id ? { id: p.route_id, label: `#${String(p.route_id)}` } : null,
    seat_type: p.seat_type ?? "",
    booking_class: p.booking_class_id ? { id: p.booking_class_id, label: `#${String(p.booking_class_id)}` } : null,
    currency_code: p.currency_code,
    amount: (p.amount_minor / 100).toFixed(2),
  })),
});

const toPayload = (v: AncForm): Record<string, unknown> => ({
  code: v.code,
  name: v.name,
  category: v.category,
  per: v.per,
  status: v.status,
  max_per_booking: numOrNull(v.max_per_booking),
  max_per_pax: numOrNull(v.max_per_pax),
  max_per_segment: numOrNull(v.max_per_segment),
  window_open_hours: numOrNull(v.window_open_hours),
  window_close_hours: numOrNull(v.window_close_hours),
  priced: v.priced,
  refundable: v.refundable,
  void_hours: numOrNull(v.void_hours) ?? 24,
  description: v.description.trim() !== "" ? v.description.trim() : null,
  prices: v.prices
    .filter((p) => p.amount !== "" && p.currency_code.length === 3)
    .map((p) => ({
      route_id: p.route?.id ?? null,
      seat_type: p.seat_type || null,
      booking_class_id: p.booking_class?.id ?? null,
      currency_code: p.currency_code.toUpperCase(),
      amount_minor: Math.round(Number(p.amount) * 100),
    })),
});

const emptyRow: PriceRow = { route: null, seat_type: "", booking_class: null, currency_code: "USD", amount: "" };
const emptyForm: AncForm = {
  code: "", name: "", category: "other", per: "booking", status: "active",
  max_per_booking: "", max_per_pax: "", max_per_segment: "",
  window_open_hours: "", window_close_hours: "",
  priced: true, refundable: true, void_hours: "24", description: "",
  prices: [],
};

export default function AncillariesPage() {
  const [params, setParams] = useState<Record<string, string | number | boolean | undefined>>({
    page: 1, per_page: 20,
  });
  const [sorting, setSorting] = useState<SortingState>([]);
  const [editing, setEditing] = useState<Ancillary | null>(null);
  const [open, setOpen] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [form, setForm] = useState<AncForm>({ ...emptyForm, prices: [] });

  const list = useResourceList<Ancillary>("/admin/ancillaries", params);
  const create = useCreateResource<Ancillary>("/admin/ancillaries");
  const update = useUpdateResource<Ancillary>("/admin/ancillaries");
  const remove = useDeleteResource("/admin/ancillaries");

  const setPrice = (i: number, patch: Partial<PriceRow>) => {
    setForm((f) => ({
      ...f,
      prices: f.prices.map((p, idx) => (idx === i ? { ...p, ...patch } : p)),
    }));
  };

  const onSubmit = async (e: SyntheticEvent) => {
    e.preventDefault();
    setError(null);
    const parsed = schema.safeParse(form);
    if (!parsed.success) {
      setError(parsed.error.issues[0]?.message ?? "Check the form");
      return;
    }
    try {
      if (editing) {
        await update.mutateAsync({ id: editing.id, ...toPayload(form) });
      } else {
        await create.mutateAsync(toPayload(form));
      }
      setOpen(false);
      setNotice("Staged for approval — it applies once a checker approves the request.");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Save failed");
    }
  };

  const columns: ColumnDef<Ancillary>[] = [
    {
      accessorKey: "code",
      header: "Code",
      cell: ({ row }) => <span className="font-mono font-semibold">{row.original.code}</span>,
    },
    { accessorKey: "name", header: "Name" },
    {
      accessorKey: "category",
      header: "Category",
      cell: ({ row }) => <span className="capitalize">{row.original.category.replace("_", " ")}</span>,
    },
    {
      accessorKey: "per",
      header: "Scope",
      cell: ({ row }) => perOpts.find((o) => o.value === row.original.per)?.label ?? row.original.per,
    },
    {
      id: "prices",
      header: "Prices",
      cell: ({ row }) =>
        (row.original.prices ?? []).length === 0 ? "—" : (
          <span className="text-xs">
            {(row.original.prices ?? []).map((p, i) => (
              <span key={p.id ?? i} className="mr-2 inline-block">
                <MoneyText minor={p.amount_minor} currency={p.currency_code} />
                {([
                  p.seat_type,
                  p.route_id ? `R${String(p.route_id)}` : null,
                  p.booking_class_id ? `C${String(p.booking_class_id)}` : null,
                ].filter((d): d is string => d !== null && d !== "").map((d) => ` · ${d}`).join("") || " · all routes")}
              </span>
            ))}
          </span>
        ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) => (
        <div className="flex justify-end gap-2">
          <Button
            variant="ghost"
            onClick={() => {
              setForm(toForm(row.original));
              setEditing(row.original);
              setError(null);
              setOpen(true);
            }}
          >
            Edit
          </Button>
          <Button
            variant="ghost"
            className="text-(--color-danger)"
            onClick={() => {
              if (confirm(`Stage deletion of ${row.original.code}?`)) {
                void remove.mutateAsync(row.original.id)
                  .then(() => { setNotice("Deletion staged for approval."); })
                  .catch(() => { setNotice("Could not stage the delete request."); });
              }
            }}
          >
            Delete
          </Button>
        </div>
      ),
    },
  ];

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;

  return (
    <div className="space-y-4">
      <p className="text-xs text-(--color-text-muted)">
        Ancillaries are maker-checker — writes apply after approval.
      </p>
      {notice && <p className="text-sm text-(--color-text-muted)">{notice}</p>}
      <Card
        title="Ancillaries"
        actions={
          <Button
            onClick={() => {
              setForm({ ...emptyForm, prices: [{ ...emptyRow }] });
              setEditing(null);
              setError(null);
              setOpen(true);
            }}
          >
            New ancillary
          </Button>
        }
      >
        <DataTable<Ancillary>
          columns={columns}
          data={rows}
          loading={list.isLoading}
          emptyTitle="No ancillaries"
          emptyDescription="Seat fees, baggage, meals — priced per route or globally."
          serverSide={{
            sorting,
            onSortingChange: (u: Updater<SortingState>) => { setSorting(typeof u === "function" ? u(sorting) : u); },
            pageCount: meta?.last_page ?? 1,
            pageIndex: (meta?.current_page ?? 1) - 1,
            pageSize: meta?.per_page ?? 20,
            totalRows: meta?.total,
            onPageChange: (index, size) => { setParams((p) => ({ ...p, page: index + 1, per_page: size })); },
          }}
        />
      </Card>

      {open && (
        <div className="fixed inset-0 z-40">
          <div className="absolute inset-0 bg-black/30" onClick={() => { setOpen(false); }} />
          <div className="absolute right-0 top-0 flex h-full w-full max-w-xl flex-col bg-(--color-surface) shadow-xl">
            <div className="flex items-center justify-between border-b border-(--color-border) px-5 py-4">
              <h2 className="text-sm font-semibold">{editing ? `Edit ${editing.name}` : "New ancillary"}</h2>
              <button type="button" aria-label="Close" onClick={() => { setOpen(false); }}
                className="text-(--color-text-muted) hover:text-(--color-text)">
                <X className="h-4 w-4" />
              </button>
            </div>
            <form onSubmit={(e) => { void onSubmit(e); }} className="flex flex-1 flex-col overflow-hidden">
              <div className="grid flex-1 grid-cols-2 content-start gap-4 overflow-y-auto p-5">
                <Field label="Code" error={error && !form.code ? "Required" : undefined}>
                  <Input value={form.code} onChange={(e) => { setForm((f) => ({ ...f, code: e.target.value })); }} placeholder="XBAG20" />
                </Field>
                <Field label="Status">
                  <Select value={form.status} onChange={(e) => { setForm((f) => ({ ...f, status: e.target.value as "active" | "inactive" })); }}>
                    {statusOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                  </Select>
                </Field>
                <div className="col-span-2">
                  <Field label="Name" error={error && !form.name ? "Required" : undefined}>
                    <Input value={form.name} onChange={(e) => { setForm((f) => ({ ...f, name: e.target.value })); }} placeholder="Extra bag 20kg" />
                  </Field>
                </div>
                <Field label="Category">
                  <Select value={form.category} onChange={(e) => { setForm((f) => ({ ...f, category: e.target.value as AncillaryCategory })); }}>
                    {catOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                  </Select>
                </Field>
                <Field label="Sold per">
                  <Select value={form.per} onChange={(e) => { setForm((f) => ({ ...f, per: e.target.value as AncillaryPer })); }}>
                    {perOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                  </Select>
                </Field>
                <div className="col-span-2">
                  <Field label="Description">
                    <Input value={form.description} onChange={(e) => { setForm((f) => ({ ...f, description: e.target.value })); }} placeholder="Shown to customers" />
                  </Field>
                </div>

                <Field label="Max / booking">
                  <Input type="number" min="0" value={form.max_per_booking} onChange={(e) => { setForm((f) => ({ ...f, max_per_booking: e.target.value })); }} placeholder="∞" />
                </Field>
                <Field label="Max / passenger">
                  <Input type="number" min="0" value={form.max_per_pax} onChange={(e) => { setForm((f) => ({ ...f, max_per_pax: e.target.value })); }} placeholder="∞" />
                </Field>
                <Field label="Max / flight">
                  <Input type="number" min="0" value={form.max_per_segment} onChange={(e) => { setForm((f) => ({ ...f, max_per_segment: e.target.value })); }} placeholder="∞" />
                </Field>
                <Field label="Void window (h)">
                  <Input type="number" min="0" value={form.void_hours} onChange={(e) => { setForm((f) => ({ ...f, void_hours: e.target.value })); }} />
                </Field>
                <Field label="Sale opens (h before dep)">
                  <Input type="number" min="0" value={form.window_open_hours} onChange={(e) => { setForm((f) => ({ ...f, window_open_hours: e.target.value })); }} placeholder="Always" />
                </Field>
                <Field label="Sale closes (h before dep)">
                  <Input type="number" min="0" value={form.window_close_hours} onChange={(e) => { setForm((f) => ({ ...f, window_close_hours: e.target.value })); }} placeholder="Always" />
                </Field>

                <div className="col-span-2 flex gap-6">
                  <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.priced}
                      onChange={(e) => { setForm((f) => ({ ...f, priced: e.target.checked })); }} />
                    Priced (uncheck for free assistance)
                  </label>
                  <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={form.refundable}
                      onChange={(e) => { setForm((f) => ({ ...f, refundable: e.target.checked })); }} />
                    Refundable
                  </label>
                </div>

                <div className="col-span-2 mt-1 border-t border-(--color-border) pt-3">
                  <div className="mb-3 flex items-center justify-between">
                    <p className="text-xs font-semibold uppercase tracking-wide text-(--color-text-muted)">
                      Price list
                    </p>
                    <Button variant="secondary" onClick={() => { setForm((f) => ({ ...f, prices: [...f.prices, { ...emptyRow }] })); }}>
                      Add price
                    </Button>
                  </div>
                  <div className="space-y-3">
                    {form.prices.map((p, i) => (
                      <div key={i} className="grid grid-cols-12 items-end gap-2 rounded-(--radius-md) border border-(--color-border) p-3">
                        <div className="col-span-4">
                          <Field label="Route (blank = all)">
                            <SearchSelect<NetworkRoute>
                              endpoint="/admin/routes"
                              value={p.route}
                              onChange={(v) => { setPrice(i, { route: v }); }}
                              getLabel={(r) => `${r.origin?.iata_code ?? "?"} → ${r.destination?.iata_code ?? "?"}`}
                              placeholder="All routes"
                            />
                          </Field>
                        </div>
                        <div className="col-span-4">
                          <Field label="Booking class (opt)">
                            <SearchSelect<BookingClass>
                              endpoint="/admin/booking-classes"
                              value={p.booking_class}
                              onChange={(v) => { setPrice(i, { booking_class: v }); }}
                              getLabel={(r) => `${r.code} — ${r.name}`}
                              placeholder="All classes"
                            />
                          </Field>
                        </div>
                        <div className="col-span-4">
                          <Field label="Seat type (opt)">
                            <Input value={p.seat_type} onChange={(e) => { setPrice(i, { seat_type: e.target.value }); }} placeholder="extra_legroom" />
                          </Field>
                        </div>
                        <div className="col-span-4">
                          <Field label="CCY">
                            <Input value={p.currency_code} maxLength={3}
                              onChange={(e) => { setPrice(i, { currency_code: e.target.value.toUpperCase() }); }} />
                          </Field>
                        </div>
                        <div className="col-span-4">
                          <Field label="Amount (0 = included)">
                            <Input type="number" min="0" step="0.01" value={p.amount}
                              onChange={(e) => { setPrice(i, { amount: e.target.value }); }} />
                          </Field>
                        </div>
                        <div className="col-span-12 text-right">
                          <button type="button" className="text-xs text-(--color-danger)"
                            onClick={() => { setForm((f) => ({ ...f, prices: f.prices.filter((_, idx) => idx !== i) })); }}>
                            Remove row
                          </button>
                        </div>
                      </div>
                    ))}
                    {form.prices.length === 0 && (
                      <p className="text-xs text-(--color-text-muted)">No prices — the ancillary cannot be sold yet.</p>
                    )}
                  </div>
                </div>
                {error && <div className="col-span-2"><ErrorText>{error}</ErrorText></div>}
              </div>
              <div className="flex gap-2 border-t border-(--color-border) p-5">
                <Button type="submit" disabled={create.isPending || update.isPending} className="flex-1">
                  {editing ? "Stage update" : "Stage for approval"}
                </Button>
                <Button variant="secondary" onClick={() => { setOpen(false); }}>Cancel</Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
