import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { BookingClass, BookingClassRules } from "@/api/types";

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

const schema = z.object({
  code: z.string().min(1, "Code is required").max(4, "1–4 letters").toUpperCase(),
  name: z.string().min(1, "Name is required"),
  cabin: z.enum(["first", "business", "premium_economy", "economy"]),
  sort_order: z.coerce.number().int().min(0),
  is_primary: z.boolean(),
  status: z.enum(["active", "inactive"]),
  refundable: z.boolean(),
  refund_fee_minor: z.coerce.number().int().min(0),
  changeable: z.boolean(),
  change_fee_minor: z.coerce.number().int().min(0),
  baggage_pieces: z.coerce.number().int().min(0).max(9),
  baggage_weight_kg: z.coerce.number().int().min(0).max(64),
  seat_selection: z.enum(["free", "paid", "none"]).or(z.literal("")),
  mileage_pct: z.coerce.number().int().min(0).max(300),
  priority_boarding: z.boolean(),
});

function rulesSummary(r: BookingClassRules | null): string {
  if (!r) return "—";
  const parts: string[] = [];
  if (r.baggage_pieces) parts.push(`${String(r.baggage_pieces)}×${String(r.baggage_weight_kg ?? "?")}kg`);
  if (r.seat_selection === "free") parts.push("free seat");
  if (r.changeable === false) parts.push("no changes");
  else if (r.change_fee_minor) parts.push("change fee");
  if (r.refundable) parts.push("refundable");
  if (r.priority_boarding) parts.push("priority");
  if (r.mileage_pct) parts.push(`${String(r.mileage_pct)}% miles`);
  return parts.join(" · ") || "—";
}

const columns: ColumnDef<BookingClass>[] = [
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
    accessorKey: "is_primary",
    header: "Primary",
    cell: ({ row }) => (row.original.is_primary ? "Yes" : "—"),
  },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const config: CrudConfig<BookingClass> = {
  resource: "/admin/booking-classes",
  columns,
  schema,
  empty: {
    code: "", name: "", cabin: "economy", sort_order: 0, is_primary: false, status: "active",
    refundable: false, refund_fee_minor: 0, changeable: true, change_fee_minor: 0,
    baggage_pieces: 1, baggage_weight_kg: 23, seat_selection: "paid",
    mileage_pct: 100, priority_boarding: false,
  },
  fields: [
    { name: "code", label: "Booking class code", type: "text", required: true, half: true, placeholder: "Y" },
    { name: "sort_order", label: "Sort order", type: "number", half: true },
    { name: "name", label: "Name", type: "text", required: true, placeholder: "Economy Flex" },
    { name: "cabin", label: "Cabin", type: "select", options: cabinOpts, required: true },
    { name: "is_primary", label: "Primary class (gets full cabin allocation)", type: "checkbox", half: true },
    {
      name: "status", label: "Status", type: "select", required: true, half: true,
      options: [
        { value: "active", label: "Active" },
        { value: "inactive", label: "Inactive" },
      ],
    },
    { name: "baggage_pieces", label: "Baggage pieces", type: "number", half: true },
    { name: "baggage_weight_kg", label: "Baggage weight (kg / piece)", type: "number", half: true },
    { name: "seat_selection", label: "Seat selection", type: "select", options: seatOpts, half: true },
    { name: "mileage_pct", label: "Mileage accrual (%)", type: "number", half: true },
    { name: "change_fee_minor", label: "Change fee (minor, 0 = free)", type: "number", half: true },
    { name: "refund_fee_minor", label: "Refund fee (minor, 0 = free)", type: "number", half: true },
    { name: "changeable", label: "Changes allowed", type: "checkbox", half: true },
    { name: "refundable", label: "Refundable", type: "checkbox", half: true },
    { name: "priority_boarding", label: "Priority boarding", type: "checkbox", half: true },
  ],
  toForm: (b) => ({
    code: b.code,
    name: b.name,
    cabin: b.cabin,
    sort_order: b.sort_order,
    is_primary: b.is_primary,
    status: b.status,
    refundable: b.rules?.refundable ?? false,
    refund_fee_minor: b.rules?.refund_fee_minor ?? 0,
    changeable: b.rules?.changeable ?? true,
    change_fee_minor: b.rules?.change_fee_minor ?? 0,
    baggage_pieces: b.rules?.baggage_pieces ?? 0,
    baggage_weight_kg: b.rules?.baggage_weight_kg ?? 0,
    seat_selection: b.rules?.seat_selection ?? "paid",
    mileage_pct: b.rules?.mileage_pct ?? 0,
    priority_boarding: b.rules?.priority_boarding ?? false,
  }),
  toPayload: (v) => ({
    code: v.code,
    name: v.name,
    cabin: v.cabin,
    sort_order: v.sort_order,
    is_primary: v.is_primary,
    status: v.status,
    rules: {
      refundable: Boolean(v.refundable),
      refund_fee_minor: Number(v.refund_fee_minor ?? 0),
      changeable: Boolean(v.changeable),
      change_fee_minor: Number(v.change_fee_minor ?? 0),
      baggage_pieces: Number(v.baggage_pieces ?? 0),
      baggage_weight_kg: Number(v.baggage_weight_kg ?? 0),
      seat_selection: (v.seat_selection === "" ? null : v.seat_selection) as "free" | "paid" | "none" | null,
      mileage_pct: Number(v.mileage_pct ?? 0),
      priority_boarding: Boolean(v.priority_boarding),
    } satisfies BookingClassRules,
  }),
};

export default function BookingClassesPage() {
  return (
    <CrudPage title="Booking Classes" config={config} />
  );
}
