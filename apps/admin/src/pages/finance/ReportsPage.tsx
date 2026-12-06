import { useMemo, useState } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import { DateTimeText, DataTable, EmptyState, MoneyText } from "@skygo/ui";
import {
  useBranches,
  useReport,
  useReportKinds,
} from "@/api/hooks";
import { apiDownload, ApiError } from "@/api/client";
import { useAuth } from "@/stores/auth";
import { useTenant } from "@/stores/tenant";
import { Button, Card, Input, Select } from "@/components/ui";
import type { Branch, Paginated } from "@/api/types";

const LABELS: Record<string, string> = {
  sales: "Sales",
  bookings: "Bookings",
  flight_performance: "Flight performance",
  route_performance: "Route performance",
  load_factor: "Load factor",
  ancillary_revenue: "Ancillary revenue",
  refunds: "Refunds",
  payment_success: "Payment success",
  reconciliation: "Reconciliation",
  audit: "Audit",
};

function rows<T>(data: Paginated<T> | T[] | undefined): T[] {
  if (!data) return [];
  return Array.isArray(data) ? data : data.data;
}

/** Render one report cell: minor money columns get MoneyText, dates get DateTimeText. */
function Cell({ col, value }: { col: string; value: unknown }) {
  if (value === null || value === undefined || value === "") {
    return <span className="text-(--color-text-muted)">—</span>;
  }
  if (col.endsWith("_minor") && typeof value === "number") {
    return <MoneyText minor={value} />;
  }
  if ((col === "created_at" || col === "processed_at" || col === "at" || col.endsWith("_at") || col === "dep_at_utc")
    && typeof value === "string" && /\d{4}-\d{2}-\d{2}/.test(value)) {
    return <DateTimeText value={value} mode={col === "day" ? "date" : "datetime"} />;
  }
  if (typeof value === "object") {
    return <span className="font-mono text-xs">{JSON.stringify(value)}</span>;
  }
  if (typeof value === "boolean") {
    return <>{value ? "yes" : "no"}</>;
  }
  return <>{value as string | number}</>;
}

export default function ReportsPage() {
  const { hasPermission } = useAuth();
  const { companyId } = useTenant();
  const canExport = hasPermission("reports.export");

  const [kind, setKind] = useState("sales");
  const [from, setFrom] = useState(() => new Date(Date.now() - 30 * 86400e3).toISOString().slice(0, 10));
  const [to, setTo] = useState(() => new Date().toISOString().slice(0, 10));
  const [branchId, setBranchId] = useState("");

  const kinds = useReportKinds();
  const branches = useBranches();
  const report = useReport(kind, {
    from,
    to,
    branch_id: branchId === "" ? undefined : Number(branchId),
  }, companyId !== null);

  const columns = useMemo<ColumnDef<Record<string, unknown>>[]>(
    () =>
      (report.data?.columns ?? []).map((c) => ({
        id: c,
        header: c.replace(/_/g, " "),
        enableSorting: false,
        cell: ({ row }) => <Cell col={c} value={row.original[c]} />,
      })),
    [report.data?.columns],
  );

  const qs = new URLSearchParams({ from, to, ...(branchId !== "" ? { branch_id: branchId } : {}) });
  const totals = report.data?.totals ?? {};

  return (
    <div className="space-y-5">
      <Card
        title="Reports"
        actions={
          canExport ? (
            <div className="flex gap-2">
              <Button
                variant="secondary"
                onClick={() => void apiDownload(`/admin/reports/${kind}?${qs.toString()}&format=csv`, `${kind}.csv`)}
              >
                CSV
              </Button>
              <Button
                variant="secondary"
                onClick={() => void apiDownload(`/admin/reports/${kind}?${qs.toString()}&format=xlsx`, `${kind}.xlsx`)}
              >
                XLSX
              </Button>
            </div>
          ) : undefined
        }
      >
        <div className="mb-4 flex flex-wrap items-end gap-3">
          <label className="text-xs font-medium text-(--color-text-muted)">
            Report
            <Select value={kind} onChange={(e) => { setKind(e.target.value); }} className="mt-1 bg-(--color-app-bg)">
              {(kinds.data ?? Object.keys(LABELS)).map((k) => (
                <option key={k} value={k}>{LABELS[k] ?? k.replace(/_/g, " ")}</option>
              ))}
            </Select>
          </label>
          <label className="text-xs font-medium text-(--color-text-muted)">
            From
            <Input type="date" value={from} onChange={(e) => { setFrom(e.target.value); }} className="mt-1 bg-(--color-app-bg)" />
          </label>
          <label className="text-xs font-medium text-(--color-text-muted)">
            To
            <Input type="date" value={to} onChange={(e) => { setTo(e.target.value); }} className="mt-1 bg-(--color-app-bg)" />
          </label>
          <label className="text-xs font-medium text-(--color-text-muted)">
            Branch
            <Select value={branchId} onChange={(e) => { setBranchId(e.target.value); }} className="mt-1 bg-(--color-app-bg)">
              <option value="">All branches</option>
              {rows<Branch>(branches.data).map((b) => (
                <option key={b.id} value={b.id}>{b.name}</option>
              ))}
            </Select>
          </label>
        </div>

        {companyId === null ? (
          <EmptyState title="Select a company" description="Reports run per company — pick one in the switcher." />
        ) : report.isPending ? (
          <p className="py-8 text-center text-sm text-(--color-text-muted)">Running report…</p>
        ) : report.isError ? (
          <EmptyState
            title="Report failed"
            description={report.error instanceof ApiError ? report.error.message : "Try a narrower window."}
          />
        ) : (
          <DataTable columns={columns} data={report.data.rows} />
        )}

        {Object.keys(totals).length > 0 && (
          <div className="mt-3 flex flex-wrap gap-3 border-t border-(--color-border) pt-3">
            {Object.entries(totals).map(([k, v]) => (
              <span key={k} className="text-xs">
                <span className="font-medium text-(--color-text-muted)">{k.replace(/_/g, " ")}: </span>
                <Cell col={k} value={v} />
              </span>
            ))}
          </div>
        )}
      </Card>
    </div>
  );
}
