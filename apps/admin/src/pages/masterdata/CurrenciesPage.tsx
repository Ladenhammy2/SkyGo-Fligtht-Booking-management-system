import type { ColumnDef } from "@tanstack/react-table";
import { StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { Currency } from "@/api/types";

const schema = z.object({
  code: z.string().length(3, "3-letter code").toUpperCase(),
  name: z.string().min(1, "Name is required"),
  symbol: z.string().max(8).nullable().optional(),
  precision: z.coerce.number().int().min(0).max(4),
  status: z.enum(["active", "inactive"]),
});

const columns: ColumnDef<Currency>[] = [
  { accessorKey: "code", header: "Code" },
  { accessorKey: "name", header: "Name" },
  { accessorKey: "symbol", header: "Symbol", cell: ({ row }) => row.original.symbol ?? "—" },
  { accessorKey: "precision", header: "Precision" },
  {
    accessorKey: "status",
    header: "Status",
    cell: ({ row }) => <StatusBadge status={row.original.status} />,
  },
];

const config: CrudConfig<Currency> = {
  resource: "/admin/currencies",
  columns,
  schema,
  empty: { code: "", name: "", symbol: "", precision: 2, status: "active" },
  fields: [
    { name: "code", label: "Code", type: "text", required: true, half: true, placeholder: "SSP" },
    { name: "name", label: "Name", type: "text", required: true, half: true, placeholder: "South Sudanese Pound" },
    { name: "symbol", label: "Symbol", type: "text", half: true, placeholder: "SSP" },
    { name: "precision", label: "Decimal precision", type: "number", required: true, half: true },
    {
      name: "status",
      label: "Status",
      type: "select",
      options: [
        { value: "active", label: "Active" },
        { value: "inactive", label: "Inactive" },
      ],
    },
  ],
};

export default function CurrenciesPage() {
  return <CrudPage title="Currencies" config={config} />;
}
