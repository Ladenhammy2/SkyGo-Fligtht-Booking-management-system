import type { ColumnDef } from "@tanstack/react-table";
import { DateTimeText } from "@skygo/ui";
import { z } from "zod";
import { CrudPage, type CrudConfig } from "@/components/CrudPage";
import type { ExchangeRate } from "@/api/types";

const schema = z
  .object({
    base_code: z.string().length(3).toUpperCase(),
    quote_code: z.string().length(3).toUpperCase(),
    rate: z.coerce.number().positive(),
    effective_from: z.string().min(1, "Required"),
    effective_to: z.string().nullable().optional(),
  })
  .refine((v) => v.base_code !== v.quote_code, {
    path: ["quote_code"],
    message: "Quote must differ from base",
  });

const columns: ColumnDef<ExchangeRate>[] = [
  { accessorKey: "base_code", header: "Base" },
  { accessorKey: "quote_code", header: "Quote" },
  { accessorKey: "rate", header: "Rate" },
  {
    accessorKey: "effective_from",
    header: "Effective from",
    cell: ({ row }) => <DateTimeText value={row.original.effective_from} />,
  },
  {
    accessorKey: "effective_to",
    header: "Effective to",
    cell: ({ row }) =>
      row.original.effective_to ? <DateTimeText value={row.original.effective_to} /> : <span className="text-(--color-text-muted)">Open</span>,
  },
];

const config: CrudConfig<ExchangeRate> = {
  resource: "/admin/exchange-rates",
  columns,
  schema,
  empty: { base_code: "USD", quote_code: "", rate: "", effective_from: "", effective_to: "" },
  fields: [
    { name: "base_code", label: "Base currency", type: "text", required: true, half: true, placeholder: "USD" },
    { name: "quote_code", label: "Quote currency", type: "text", required: true, half: true, placeholder: "SSP" },
    { name: "rate", label: "Rate", type: "number", required: true, placeholder: "4500.00000000" },
    { name: "effective_from", label: "Effective from", type: "datetime", required: true, half: true },
    { name: "effective_to", label: "Effective to (blank = open)", type: "datetime", half: true },
  ],
  toForm: (r) => ({
    base_code: r.base_code,
    quote_code: r.quote_code,
    rate: r.rate,
    effective_from: r.effective_from,
    effective_to: r.effective_to ?? "",
  }),
};

export default function ExchangeRatesPage() {
  return <CrudPage title="Exchange rates" config={config} />;
}
