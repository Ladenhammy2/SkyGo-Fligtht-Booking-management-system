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
  code: z.string().min(1, "Code is required").max(4, "1–4 letters").toUpperCase(),
  name: z.string().min(1, "Name is required"),
  cabin: z.enum(["first", "business", "premium_economy", "economy"]),
  sort_order: z.coerce.number().int().min(0),
  is_primary: z.boolean(),
  status: z.enum(["active", "inactive"]),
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
  empty: { code: "", name: "", cabin: "economy", sort_order: 0, is_primary: false, status: "active" },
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
  ],
  toForm: (b) => ({
    code: b.code,
    name: b.name,
    cabin: b.cabin,
    sort_order: b.sort_order,
    is_primary: b.is_primary,
    status: b.status,
  }),
};

export default function BookingClassesPage() {
  return (
    <CrudPage title="Booking Classes" config={config} />
  );
}
