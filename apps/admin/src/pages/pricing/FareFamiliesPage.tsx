import { useState, type ReactNode, type SyntheticEvent } from "react";
import { useForm } from "react-hook-form";
import type { ColumnDef, SortingState, Updater } from "@tanstack/react-table";
import { DataTable, DateTimeText, MoneyText, StatusBadge } from "@skygo/ui";
import { X } from "lucide-react";
import { z } from "zod";
import { ApiError } from "@/api/client";
import { useCreateResource, useDeleteResource, useResourceList, useUpdateResource } from "@/api/hooks";
import type { BookingClass, FareFamily, FareFamilyRules } from "@/api/types";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";
import { SearchSelect } from "@/components/SearchSelect";
import { cn } from "@/lib/utils";

const cabinOpts = [
  { value: "first", label: "First" },
  { value: "business", label: "Business" },
  { value: "premium_economy", label: "Premium Economy" },
  { value: "economy", label: "Economy" },
];
const seatOpts = [
  { value: "free", label: "Free selection" },
  { value: "paid", label: "Paid selection" },
  { value: "none", label: "Not available" },
];
const statusOpts = [
  { value: "active", label: "Active" },
  { value: "inactive", label: "Inactive" },
];

interface FamilyForm {
  code: string;
  name: string;
  cabin: string;
  booking_class: { id: number; label: string } | null;
  sort_order: number;
  status: "active" | "inactive";
  refundable: boolean;
  change_fee_minor: number | null;
  baggage_pieces: number | null;
  baggage_weight_kg: number | null;
  seat_selection: "free" | "paid" | "none";
  mileage_pct: number | null;
  priority_boarding: boolean;
}

const schema = z.object({
  code: z.string().min(1, "Code is required").max(20).toUpperCase(),
  name: z.string().min(1, "Name is required"),
  cabin: z.enum(["first", "business", "premium_economy", "economy"]),
  sort_order: z.coerce.number().int().min(0),
  status: z.enum(["active", "inactive"]),
  mileage_pct: z.coerce.number().int().min(0).max(300).nullable(),
  baggage_pieces: z.coerce.number().int().min(0).max(9).nullable(),
  baggage_weight_kg: z.coerce.number().int().min(0).max(64).nullable(),
  change_fee_minor: z.coerce.number().int().min(0).nullable(),
});

const empty: FamilyForm = {
  code: "", name: "", cabin: "economy", booking_class: null,
  sort_order: 0, status: "active",
  refundable: false, change_fee_minor: null,
  baggage_pieces: 1, baggage_weight_kg: 23,
  seat_selection: "paid", mileage_pct: 100, priority_boarding: false,
};

const toForm = (f: FareFamily): FamilyForm => ({
  code: f.code,
  name: f.name,
  cabin: f.cabin,
  booking_class: f.booking_class_id ? { id: f.booking_class_id, label: `#${String(f.booking_class_id)}` } : null,
  sort_order: f.sort_order,
  status: f.status,
  refundable: f.rules.refundable ?? false,
  change_fee_minor: f.rules.change_fee_minor ?? null,
  baggage_pieces: f.rules.baggage_pieces ?? null,
  baggage_weight_kg: f.rules.baggage_weight_kg ?? null,
  seat_selection: f.rules.seat_selection ?? "paid",
  mileage_pct: f.rules.mileage_pct ?? null,
  priority_boarding: f.rules.priority_boarding ?? false,
});

const toPayload = (v: FamilyForm): Record<string, unknown> => ({
  code: v.code,
  name: v.name,
  cabin: v.cabin,
  booking_class_id: v.booking_class?.id ?? null,
  sort_order: v.sort_order,
  status: v.status,
  rules: {
    refundable: v.refundable,
    change_fee_minor: v.change_fee_minor,
    baggage_pieces: v.baggage_pieces,
    baggage_weight_kg: v.baggage_weight_kg,
    seat_selection: v.seat_selection,
    mileage_pct: v.mileage_pct,
    priority_boarding: v.priority_boarding,
  } satisfies FareFamilyRules,
});

function rulesSummary(r: FareFamilyRules): string {
  const parts: string[] = [];
  if (r.baggage_pieces) parts.push(`${String(r.baggage_pieces)}×${String(r.baggage_weight_kg ?? "?")}kg`);
  if (r.seat_selection === "free") parts.push("free seat");
  if (r.refundable) parts.push("refundable");
  if (r.priority_boarding) parts.push("priority");
  if (r.mileage_pct) parts.push(`${String(r.mileage_pct)}% miles`);
  return parts.join(" · ") || "—";
}

/* Live render of the fare card exactly as customers will see it. */
function CustomerPreview({ v }: { v: FamilyForm }) {
  const feature = (label: string, ok: boolean | null, detail?: ReactNode) => (
    <div className="flex items-start justify-between gap-3 py-2 text-sm">
      <span className="text-(--color-text-muted)">{label}</span>
      <span className={cn("text-right font-medium", ok === false ? "text-(--color-text-muted) line-through" : "text-(--color-text)")}>
        {ok === false ? "Not included" : (detail ?? "Included")}
      </span>
    </div>
  );

  return (
    <div className="rounded-(--radius-md) border border-(--color-border) bg-(--color-app-bg) p-4">
      <p className="mb-2 text-[11px] font-semibold uppercase tracking-wide text-(--color-text-muted)">
        Customer preview
      </p>
      <div className="rounded-(--radius-md) border-2 border-(--color-brand) bg-(--color-surface) p-4 shadow-sm">
        <div className="mb-1 flex items-center justify-between">
          <h3 className="text-base font-bold text-(--color-text)">{v.name || "Fare family"}</h3>
          <span className="rounded-full bg-(--color-brand)/10 px-2 py-0.5 text-[11px] font-semibold uppercase text-(--color-brand)">
            {v.cabin.replace("_", " ")}
          </span>
        </div>
        <p className="mb-2 font-mono text-xs text-(--color-text-muted)">{v.code || "CODE"}</p>
        <div className="divide-y divide-(--color-border)">
          {feature("Checked baggage", (v.baggage_pieces ?? 0) > 0 ? true : false,
            `${String(v.baggage_pieces ?? 0)} pc × ${String(v.baggage_weight_kg ?? 0)} kg`)}
          {feature("Seat selection", v.seat_selection !== "none",
            v.seat_selection === "free" ? "Free" : "Available for a fee")}
          {feature("Changes", null,
            v.change_fee_minor
              ? <>Fee <MoneyText minor={v.change_fee_minor} /></>
              : "Free changes")}
          {feature("Refundable", v.refundable ? true : false)}
          {feature("Mileage accrual", (v.mileage_pct ?? 0) > 0 ? true : false, `${String(v.mileage_pct ?? 0)}%`)}
          {feature("Priority boarding", v.priority_boarding ? true : false)}
        </div>
      </div>
      <p className="mt-2 text-[11px] leading-snug text-(--color-text-muted)">
        This card appears in the fare-comparison grid on the results page.
      </p>
    </div>
  );
}

export default function FareFamiliesPage() {
  const [params, setParams] = useState<Record<string, string | number | boolean | undefined>>({
    page: 1, per_page: 20,
  });
  const [sorting, setSorting] = useState<SortingState>([]);
  const [editing, setEditing] = useState<FareFamily | null>(null);
  const [open, setOpen] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const list = useResourceList<FareFamily>("/admin/fare-families", params);
  const create = useCreateResource<FareFamily>("/admin/fare-families");
  const update = useUpdateResource<FareFamily>("/admin/fare-families");
  const remove = useDeleteResource("/admin/fare-families");

  const form = useForm<FamilyForm>({ defaultValues: empty });
  const watched = form.watch();

  const openCreate = () => {
    form.reset(empty);
    setEditing(null);
    setError(null);
    setOpen(true);
  };
  const openEdit = (row: FareFamily) => {
    form.reset(toForm(row));
    setEditing(row);
    setError(null);
    setOpen(true);
  };

  const onSubmit = async (e: SyntheticEvent) => {
    e.preventDefault();
    setError(null);
    const values = form.getValues();
    const parsed = schema.safeParse(values);
    if (!parsed.success) {
      parsed.error.issues.forEach((issue) => {
        form.setError(String(issue.path[0]) as keyof FamilyForm, { message: issue.message });
      });
      return;
    }
    const payload = toPayload({ ...values, ...parsed.data });
    try {
      if (editing) {
        await update.mutateAsync({ id: editing.id, ...payload });
      } else {
        await create.mutateAsync(payload);
      }
      setOpen(false);
      setNotice("Staged for approval — it applies once a checker approves the request.");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Save failed");
    }
  };

  const columns: ColumnDef<FareFamily>[] = [
    {
      accessorKey: "code",
      header: "Code",
      cell: ({ row }) => <span className="font-mono font-semibold">{row.original.code}</span>,
    },
    { accessorKey: "name", header: "Name" },
    {
      accessorKey: "cabin",
      header: "Cabin",
      cell: ({ row }) => <span className="capitalize">{row.original.cabin.replace("_", " ")}</span>,
    },
    {
      id: "rules",
      header: "Rules",
      cell: ({ row }) => <span className="text-xs">{rulesSummary(row.original.rules)}</span>,
    },
    { accessorKey: "sort_order", header: "Sort" },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      accessorKey: "created_at",
      header: "Created",
      cell: ({ row }) => <DateTimeText value={row.original.created_at ?? ""} />,
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) => (
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={() => { openEdit(row.original); }}>Edit</Button>
          <Button
            variant="ghost"
            className="text-(--color-danger)"
            onClick={() => {
              if (confirm(`Stage deletion of ${row.original.code} for approval?`)) {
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
        Fare families are maker-checker — creates, edits and deletes apply after approval.
      </p>
      {notice && <p className="text-sm text-(--color-text-muted)">{notice}</p>}
      <Card
        title="Fare families"
        actions={<Button onClick={openCreate}>New family</Button>}
      >
        <DataTable<FareFamily>
          columns={columns}
          data={rows}
          loading={list.isLoading}
          emptyTitle="No fare families"
          emptyDescription="Create the fare brands customers compare (Saver, Flex, Premium…)."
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
          <div className="absolute right-0 top-0 flex h-full w-full max-w-3xl flex-col bg-(--color-surface) shadow-xl">
            <div className="flex items-center justify-between border-b border-(--color-border) px-5 py-4">
              <h2 className="text-sm font-semibold">
                {editing ? `Edit ${editing.name}` : "New fare family"}
              </h2>
              <button type="button" aria-label="Close" onClick={() => { setOpen(false); }}
                className="text-(--color-text-muted) hover:text-(--color-text)">
                <X className="h-4 w-4" />
              </button>
            </div>

            <form onSubmit={(e) => { void onSubmit(e); }} className="flex flex-1 overflow-hidden">
              <div className="grid flex-1 grid-cols-2 content-start gap-4 overflow-y-auto p-5">
                <Field label="Code" error={form.formState.errors.code?.message}>
                  <Input {...form.register("code")} placeholder="SAVER" />
                </Field>
                <Field label="Sort order">
                  <Input type="number" {...form.register("sort_order")} />
                </Field>
                <div className="col-span-2">
                  <Field label="Name" error={form.formState.errors.name?.message}>
                    <Input {...form.register("name")} placeholder="Economy Saver" />
                  </Field>
                </div>
                <Field label="Cabin" error={form.formState.errors.cabin?.message}>
                  <Select {...form.register("cabin")}>
                    {cabinOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                  </Select>
                </Field>
                <Field label="Primary booking class (optional)">
                  <SearchSelect<BookingClass>
                    endpoint="/admin/booking-classes"
                    value={watched.booking_class}
                    onChange={(v) => { form.setValue("booking_class", v); }}
                    getLabel={(b) => `${b.code} — ${b.name}`}
                    getHint={(b) => b.cabin.replace("_", " ")}
                  />
                </Field>

                <div className="col-span-2 mt-2 border-t border-(--color-border) pt-3">
                  <p className="mb-3 text-xs font-semibold uppercase tracking-wide text-(--color-text-muted)">
                    Customer-facing rules
                  </p>
                </div>
                <Field label="Baggage pieces">
                  <Input type="number" min={0} max={9} {...form.register("baggage_pieces")} />
                </Field>
                <Field label="Baggage weight (kg / piece)">
                  <Input type="number" min={0} max={64} {...form.register("baggage_weight_kg")} />
                </Field>
                <Field label="Seat selection">
                  <Select {...form.register("seat_selection")}>
                    {seatOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                  </Select>
                </Field>
                <Field label="Change fee (minor units, blank = free)">
                  <Input type="number" min={0} {...form.register("change_fee_minor")} />
                </Field>
                <Field label="Mileage accrual (%)">
                  <Input type="number" min={0} max={300} {...form.register("mileage_pct")} />
                </Field>
                <Field label="Status">
                  <Select {...form.register("status")}>
                    {statusOpts.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                  </Select>
                </Field>
                <label className="flex items-center gap-2 text-sm">
                  <input type="checkbox" {...form.register("refundable")} /> Refundable
                </label>
                <label className="flex items-center gap-2 text-sm">
                  <input type="checkbox" {...form.register("priority_boarding")} /> Priority boarding
                </label>

                {error && <div className="col-span-2"><ErrorText>{error}</ErrorText></div>}
              </div>

              <div className="flex w-80 flex-col justify-between overflow-y-auto border-l border-(--color-border) p-5">
                <CustomerPreview v={watched} />
                <div className="mt-4 flex gap-2">
                  <Button type="submit" disabled={create.isPending || update.isPending} className="flex-1">
                    {editing ? "Stage update" : "Stage for approval"}
                  </Button>
                  <Button variant="secondary" onClick={() => { setOpen(false); }}>Cancel</Button>
                </div>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
