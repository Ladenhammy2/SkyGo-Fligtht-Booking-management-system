import { useState } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import { DataTable, MoneyText } from "@skygo/ui";
import { useAncillaryRevenue } from "@/api/hooks";
import type { AncillaryRevenueRow } from "@/api/types";
import { Button, Card, Field, Input } from "@/components/ui";

export default function AncillaryRevenuePage() {
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [applied, setApplied] = useState<{ from?: string; to?: string }>({});
  const report = useAncillaryRevenue(applied);

  const columns: ColumnDef<AncillaryRevenueRow>[] = [
    {
      accessorKey: "code",
      header: "Code",
      cell: ({ row }) => <span className="font-mono font-semibold">{row.original.code}</span>,
    },
    { accessorKey: "name", header: "Product" },
    {
      accessorKey: "category",
      header: "Category",
      cell: ({ row }) => <span className="capitalize">{row.original.category.replace("_", " ")}</span>,
    },
    { accessorKey: "qty_sold", header: "Qty" },
    {
      id: "gross",
      header: "Gross",
      cell: ({ row }) => <MoneyText minor={row.original.gross_minor} />,
    },
    {
      id: "refunded",
      header: "Refunded",
      cell: ({ row }) => <MoneyText minor={row.original.refunded_minor} />,
    },
    {
      id: "voided",
      header: "Voided",
      cell: ({ row }) => <MoneyText minor={row.original.voided_minor} />,
    },
    {
      id: "net",
      header: "Net",
      cell: ({ row }) => (
        <span className="font-semibold">
          <MoneyText minor={row.original.net_minor} />
        </span>
      ),
    },
  ];

  const totals = report.data?.totals;

  return (
    <div className="space-y-4">
      <p className="text-xs text-(--color-text-muted)">
        EMD sales by product — net = gross − refunded − voided. Issued date window.
      </p>
      <Card
        title="Ancillary revenue"
        actions={
          <div className="flex items-end gap-2">
            <Field label="From">
              <Input type="date" value={from} onChange={(e) => { setFrom(e.target.value); }} />
            </Field>
            <Field label="To">
              <Input type="date" value={to} onChange={(e) => { setTo(e.target.value); }} />
            </Field>
            <Button
              variant="secondary"
              onClick={() => {
                setApplied({
                  from: from !== "" ? from : undefined,
                  to: to !== "" ? to : undefined,
                });
              }}
            >
              Apply
            </Button>
          </div>
        }
      >
        <DataTable<AncillaryRevenueRow>
          columns={columns}
          data={report.data?.rows ?? []}
          loading={report.isLoading}
          emptyTitle="No sales"
          emptyDescription="No issued EMDs in this window."
        />
        {totals && (
          <div className="mt-3 flex justify-end gap-6 border-t border-(--color-border) pt-3 text-sm">
            <span>Gross <MoneyText minor={totals.gross_minor} /></span>
            <span>Refunded <MoneyText minor={totals.refunded_minor} /></span>
            <span>Voided <MoneyText minor={totals.voided_minor} /></span>
            <span className="font-bold">Net <MoneyText minor={totals.net_minor} /></span>
          </div>
        )}
      </Card>
    </div>
  );
}
