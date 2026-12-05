import type { ColumnDef } from "@tanstack/react-table";
import { MoneyText, StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { Currency, TaxRule } from "@/api/types";

const scopeOpts = [
  { value: "per_booking", label: "Per booking" },
  { value: "per_pax", label: "Per passenger" },
  { value: "per_segment", label: "Per segment × pax" },
];
const typeOpts = [
  { value: "fixed", label: "Fixed amount" },
  { value: "percent", label: "Percentage of base" },
];
const statusOpts = [
  { value: "active", label: "Active" },
  { value: "inactive", label: "Inactive" },
];
const scopeLabel: Record<TaxRule["scope"], string> = {
  per_booking: "Per booking",
  per_pax: "Per pax",
  per_segment: "Per segment",
};

const schema = z.object({
  code: z.string().min(1, "Code is required").max(20).toUpperCase(),
  name: z.string().min(1, "Name is required"),
  scope: z.enum(["per_booking", "per_pax", "per_segment"]),
  type: z.enum(["fixed", "percent"]),
  amount_minor: z.coerce.number().int().min(0).nullable(),
  rate_bp: z.coerce.number().int().min(1).max(10000).nullable(),
  currency: z.unknown().nullable(),
  sort_order: z.coerce.number().int().min(0),
  status: z.enum(["active", "inactive"]),
});

const columns: ColumnDef<TaxRule>[] = [
  {
    accessorKey: "code",
    header: "Code",
    cell: ({ row }) => <span className="font-mono font-semibold">{row.original.code}</span>,
  },
  { accessorKey: "name", header: "Name" },
  {
    accessorKey: "scope",
    header: "Scope",
    cell: ({ row }) => scopeLabel[row.original.scope],
  },
  {
    id: "charge",
    header: "Charge",
    cell: ({ row }) =>
      row.original.type === "percent"
        ? <span>{(row.original.rate_bp ?? 0) / 100}% of base</span>
        : <MoneyText minor={row.original.amount_minor ?? 0} currency={row.original.currency_code ?? undefined} />,
  },
  { accessorKey: "sort_order", header: "Sort" },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const config: CrudConfig<TaxRule> = {
  resource: "/admin/tax-rules",
  columns,
  schema,
  empty: {
    code: "", name: "", scope: "per_booking", type: "fixed",
    amount_minor: 0, rate_bp: null, currency: null, sort_order: 0, status: "active",
  },
  fields: [
    { name: "code", label: "Tax code", type: "text", required: true, half: true, placeholder: "VAT" },
    { name: "sort_order", label: "Sort order", type: "number", half: true },
    { name: "name", label: "Name", type: "text", required: true, placeholder: "Value added tax" },
    { name: "scope", label: "Scope", type: "select", options: scopeOpts, required: true, half: true },
    { name: "type", label: "Measure", type: "select", options: typeOpts, required: true, half: true },
    {
      name: "amount_minor", label: "Amount (minor units, fixed only)", type: "number", half: true,
      placeholder: "1500",
    },
    {
      name: "rate_bp", label: "Rate (basis points, percent only)", type: "number", half: true,
      placeholder: "1500 = 15%",
    },
    {
      name: "currency", label: "Currency (fixed amounts)", type: "search", half: true,
      endpoint: "/admin/currencies?status=active",
      getLabel: (c: Currency) => c.code,
      getHint: (c: Currency) => c.name,
    },
    { name: "status", label: "Status", type: "select", options: statusOpts, required: true, half: true },
  ],
  toForm: (t) => ({
    code: t.code,
    name: t.name,
    scope: t.scope,
    type: t.type,
    amount_minor: t.amount_minor,
    rate_bp: t.rate_bp,
    currency: t.currency_code ? { id: 0, label: t.currency_code } : null,
    sort_order: t.sort_order,
    status: t.status,
  }),
  toPayload: (v) => ({
    ...v,
    // SearchPick carries the code in `label`; currencies key by code.
    currency_code: v.currency && typeof v.currency === "object" && "label" in v.currency
      ? String((v.currency).label) : null,
  }),
};

export default function TaxRulesPage() {
  return (
    <div>
      <p className="mb-3 text-xs text-(--color-text-muted)">
        Changes are staged as approval requests — a second user must approve before they apply.
      </p>
      <CrudPage title="Tax Rules" config={config} />
    </div>
  );
}
