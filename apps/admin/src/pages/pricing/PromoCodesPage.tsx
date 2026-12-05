import type { ColumnDef } from "@tanstack/react-table";
import { DateTimeText, StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { Discount, PromoCode } from "@/api/types";

const statusOpts = [
  { value: "active", label: "Active" },
  { value: "inactive", label: "Inactive" },
];

const schema = z.object({
  code: z.string().min(1, "Code is required").max(40).toUpperCase(),
  discount: z.object({ id: z.number(), label: z.string() }, { message: "Pick a discount" }),
  valid_from: z.string().min(1, "Required"),
  valid_to: z.string().min(1, "Required"),
  max_uses: z.coerce.number().int().min(1).nullable(),
  status: z.enum(["active", "inactive"]),
});

const columns: ColumnDef<PromoCode>[] = [
  {
    accessorKey: "code",
    header: "Code",
    cell: ({ row }) => <span className="font-mono font-semibold">{row.original.code}</span>,
  },
  {
    id: "discount",
    header: "Discount",
    cell: ({ row }) => row.original.discount?.name ?? `#${String(row.original.discount_id)}`,
  },
  {
    accessorKey: "valid_from",
    header: "Valid from",
    cell: ({ row }) => <DateTimeText value={row.original.valid_from} mode="date" />,
  },
  {
    accessorKey: "valid_to",
    header: "Valid to",
    cell: ({ row }) => <DateTimeText value={row.original.valid_to} mode="date" />,
  },
  {
    id: "uses",
    header: "Uses",
    cell: ({ row }) =>
      `${String(row.original.uses)}${row.original.max_uses !== null ? ` / ${String(row.original.max_uses)}` : ""}`,
  },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const config: CrudConfig<PromoCode> = {
  resource: "/admin/promo-codes",
  columns,
  schema,
  empty: {
    code: "", discount: null, valid_from: "", valid_to: "", max_uses: null, status: "active",
  },
  fields: [
    { name: "code", label: "Promo code", type: "text", required: true, half: true, placeholder: "WELCOME10" },
    {
      name: "discount", label: "Linked discount", type: "search", required: true, half: true,
      endpoint: "/admin/discounts?status=active",
      getLabel: (d: Discount) => `${d.code} — ${d.name}`,
    },
    { name: "valid_from", label: "Valid from", type: "text", required: true, half: true, placeholder: "2026-01-01" },
    { name: "valid_to", label: "Valid to", type: "text", required: true, half: true, placeholder: "2026-12-31" },
    { name: "max_uses", label: "Max uses (blank = unlimited)", type: "number", half: true },
    { name: "status", label: "Status", type: "select", options: statusOpts, required: true, half: true },
  ],
  toForm: (p) => ({
    code: p.code,
    discount: p.discount ? { id: p.discount.id, label: `${p.discount.code} — ${p.discount.name}` }
      : { id: p.discount_id, label: `#${String(p.discount_id)}` },
    valid_from: p.valid_from,
    valid_to: p.valid_to,
    max_uses: p.max_uses,
    status: p.status,
  }),
};

export default function PromoCodesPage() {
  return (
    <div>
      <p className="mb-3 text-xs text-(--color-text-muted)">
        Changes are staged as approval requests — a second user must approve before they apply.
      </p>
      <CrudPage title="Promo Codes" config={config} />
    </div>
  );
}
