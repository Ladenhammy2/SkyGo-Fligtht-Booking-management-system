import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { BookingClass } from "@/api/types";

const cabinOpts = [
  { value: "first", label: "First" },
  { value: "business", label: "Business" },
  { value: "premium_economy", label: "Premium Economy" },
  { value: "economy", label: "Economy" },
];

const schema = z.object({
  code: z.string().min(1, "Code is required").max(2, "1–2 letters").toUpperCase(),
  name: z.string().min(1, "Name is required"),
  cabin: z.enum(["first", "business", "premium_economy", "economy"]),
  sort_order: z.coerce.number().int().min(0),
  is_active: z.boolean(),
  refundable: z.boolean(),
});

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
  { accessorKey: "sort_order", header: "Sort" },
  {
    accessorKey: "refundable",
    header: "Refundable",
    cell: ({ row }) => (row.original.refundable ? "Yes" : "—"),
  },
  {
    accessorKey: "is_active",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.is_active ? "active" : "inactive"} />,
  },
];

const config: CrudConfig<BookingClass> = {
  resource: "/admin/booking-classes",
  columns,
  schema,
  empty: { code: "", name: "", cabin: "economy", sort_order: 0, is_active: true, refundable: false },
  fields: [
    { name: "code", label: "Booking class code", type: "text", required: true, half: true, placeholder: "Y" },
    { name: "sort_order", label: "Sort order", type: "number", half: true },
    { name: "name", label: "Name", type: "text", required: true, placeholder: "Economy Flex" },
    { name: "cabin", label: "Cabin", type: "select", options: cabinOpts, required: true },
    { name: "is_active", label: "Active", type: "checkbox", half: true },
    { name: "refundable", label: "Refundable fare", type: "checkbox", half: true },
  ],
  toForm: (b) => ({
    code: b.code,
    name: b.name,
    cabin: b.cabin,
    sort_order: b.sort_order,
    is_active: b.is_active,
    refundable: b.refundable,
  }),
};

export default function BookingClassesPage() {
  return (
    <CrudPage title="Booking Classes" config={config} />
  );
}
