import type { ColumnDef } from "@tanstack/react-table";
import { MoneyText, StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { Currency, Discount } from "@/api/types";

const typeOpts = [
  { value: "fixed", label: "Fixed amount" },
  { value: "percent", label: "Percentage" },
];
const appliesOpts = [
  { value: "base", label: "Base fare only" },
  { value: "total", label: "Total incl. taxes" },
];
const statusOpts = [
  { value: "active", label: "Active" },
  { value: "inactive", label: "Inactive" },
];

const schema = z.object({
  code: z.string().min(1, "Code is required").max(30).toUpperCase(),
  name: z.string().min(1, "Name is required"),
  type: z.enum(["fixed", "percent"]),
  amount_minor: z.coerce.number().int().min(0).nullable(),
  rate_bp: z.coerce.number().int().min(1).max(10000).nullable(),
  currency: z.unknown().nullable(),
  applies_to: z.enum(["base", "total"]),
  status: z.enum(["active", "inactive"]),
});

const columns: ColumnDef<Discount>[] = [
  {
    accessorKey: "code",
    header: "Code",
    cell: ({ row }) => <span className="font-mono font-semibold">{row.original.code}</span>,
  },
  { accessorKey: "name", header: "Name" },
  {
    id: "value",
    header: "Value",
    cell: ({ row }) =>
      row.original.type === "percent"
        ? <span>{(row.original.rate_bp ?? 0) / 100}%</span>
        : <MoneyText minor={row.original.amount_minor ?? 0} currency={row.original.currency_code ?? undefined} />,
  },
  {
    accessorKey: "applies_to",
    header: "Applies to",
    cell: ({ row }) => (row.original.applies_to === "base" ? "Base fare" : "Total"),
  },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const config: CrudConfig<Discount> = {
  resource: "/admin/discounts",
  columns,
  schema,
  empty: {
    code: "", name: "", type: "percent", amount_minor: null,
    rate_bp: 1000, currency: null, applies_to: "base", status: "active",
  },
  fields: [
    { name: "code", label: "Discount code", type: "text", required: true, half: true, placeholder: "EARLYBIRD" },
    { name: "status", label: "Status", type: "select", options: statusOpts, required: true, half: true },
    { name: "name", label: "Name", type: "text", required: true, placeholder: "Early bird 10%" },
    { name: "type", label: "Measure", type: "select", options: typeOpts, required: true, half: true },
    { name: "applies_to", label: "Applies to", type: "select", options: appliesOpts, required: true, half: true },
    {
      name: "rate_bp", label: "Rate (basis points, percent)", type: "number", half: true,
      placeholder: "1000 = 10%",
    },
    {
      name: "amount_minor", label: "Amount (minor units, fixed)", type: "number", half: true,
      placeholder: "2000",
    },
    {
      name: "currency", label: "Currency (fixed amounts)", type: "search", half: true,
      endpoint: "/admin/currencies?status=active",
      getLabel: (c: Currency) => c.code,
      getHint: (c: Currency) => c.name,
    },
  ],
  toForm: (d) => ({
    code: d.code,
    name: d.name,
    type: d.type,
    amount_minor: d.amount_minor,
    rate_bp: d.rate_bp,
    currency: d.currency_code ? { id: 0, label: d.currency_code } : null,
    applies_to: d.applies_to,
    status: d.status,
  }),
  toPayload: (v) => ({
    ...v,
    currency_code: v.currency && typeof v.currency === "object" && "label" in v.currency
      ? String((v.currency).label) : null,
  }),
};

export default function DiscountsPage() {
  return (
    <div>
      <p className="mb-3 text-xs text-(--color-text-muted)">
        Changes are staged as approval requests — a second user must approve before they apply.
      </p>
      <CrudPage title="Discounts" config={config} />
    </div>
  );
}
