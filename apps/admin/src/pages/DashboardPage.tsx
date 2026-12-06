import { useState, type ReactNode } from "react";
import { Link } from "react-router-dom";
import { Plane } from "lucide-react";
import { DateTimeText, EmptyState, MoneyText, StatusBadge } from "@skygo/ui";
import {
  useApprovals,
  useAuditLogs,
  useBranches,
  useDashboard,
  useUsers,
} from "@/api/hooks";
import type { Branch, Paginated } from "@/api/types";
import { useAuth } from "@/stores/auth";
import { Avatar, Card, Select } from "@/components/ui";

function rows<T>(data: Paginated<T> | T[] | undefined): T[] {
  if (!data) return [];
  return Array.isArray(data) ? data : data.data;
}

export default function DashboardPage() {
  const { hasPermission } = useAuth();
  const [type, setType] = useState("");
  const [status, setStatus] = useState("");

  const canUsers = hasPermission("users.view");
  const canApprovals = hasPermission("approvals.view");
  const canAudit = hasPermission("audit.view");
  const canBranches = hasPermission("branches.view") || hasPermission("companies.view");
  const canKpis = hasPermission("dashboard.view");

  const users = useUsers({ per_page: 5, type: type || undefined, status: status || undefined }, canUsers);
  const audit = useAuditLogs({ per_page: 5 }, canAudit);
  const approvals = useApprovals({ per_page: 5, status: "pending" }, canApprovals);
  const branches = useBranches(canBranches);
  const kpis = useDashboard(canKpis);

  const branchList: Branch[] = rows(branches.data).slice(0, 4);
  const k = kpis.data;

  return (
    <div className="space-y-5">
      {/* KPI strip — aggregate-table reads, refreshed server-side every 5m */}
      {canKpis && (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
          <Kpi label="Bookings today" value={num(k?.today.bookings)} sub={`7d ${num(k?.trailing.bookings_7d)} · 30d ${num(k?.trailing.bookings_30d)}`} />
          <Kpi
            label="Revenue today"
            value={<MoneyText minor={k?.today.revenue_minor ?? 0} />}
            sub={<>7d <MoneyText minor={k?.trailing.revenue_7d_minor ?? 0} /></>}
          />
          <Kpi label="Pax today" value={num(k?.today.pax)} sub={`dep ${num(k?.today.departures)} / next 24h ${num(k?.next_24h_departures)}`} />
          <Kpi
            label="Load factor"
            value={k?.load_factor.pct_today !== null && k !== undefined ? `${String(k.load_factor.pct_today)}%` : "—"}
            sub={`${num(k?.load_factor.sold_today)}/${num(k?.load_factor.capacity_today)} seats`}
          />
          <Kpi label="Delayed" value={num(k?.today.delayed_deps)} sub={`7d ${num(k?.trailing.delayed_7d)} · avg ${num(k?.today.avg_delay_min)}m`} warn={(k?.today.delayed_deps ?? 0) > 0} />
          <Kpi label="Pmt pending" value={num(k?.today.payments_pending)} sub="awaiting capture" />
          <Kpi label="Pmt failed" value={num(k?.today.payments_failed)} sub="today" warn={(k?.today.payments_failed ?? 0) > 0} />
        </div>
      )}

      {canKpis && (k?.top_routes.length ?? 0) > 0 && (
        <Card title="Top Routes (30d)" actions={<span className="text-xs text-(--color-text-muted)">refreshed {k?.refreshed_at ? <DateTimeText value={k.refreshed_at} mode="time" /> : "—"}</span>}>
          <div className="flex flex-wrap gap-2">
            {k?.top_routes.map((r) => (
              <span key={r.route} className="rounded-full bg-(--color-app-bg) px-3 py-1.5 text-xs font-medium">
                {r.route} · {r.bookings} bkgs · <MoneyText minor={r.revenue_minor} />
              </span>
            ))}
          </div>
        </Card>
      )}

      <div className="grid grid-cols-1 gap-5 xl:grid-cols-3">
      {/* Left column — All Users + Recent activity (SkyNest: All Booking + Payment Transactions) */}
      <div className="space-y-5 xl:col-span-2">
        <Card
          title="All Users"
          actions={
            <Link to="/users" className="text-xs font-medium text-(--color-admin-accent) hover:underline">
              View All
            </Link>
          }
        >
          <div className="mb-3 flex flex-wrap items-center gap-2">
            <Select
              value={type}
              aria-label="User type"
              onChange={(e) => {
                setType(e.target.value);
              }}
              className="bg-(--color-app-bg) text-xs"
            >
              <option value="">All types</option>
              <option value="staff">Staff</option>
              <option value="customer">Customer</option>
            </Select>
            <Select
              value={status}
              aria-label="User status"
              onChange={(e) => {
                setStatus(e.target.value);
              }}
              className="bg-(--color-app-bg) text-xs"
            >
              <option value="">All statuses</option>
              <option value="active">Active</option>
              <option value="suspended">Suspended</option>
              <option value="locked">Locked</option>
            </Select>
          </div>

          {!canUsers ? (
            <EmptyState title="No permission" description="users.view required to list users." />
          ) : (
            <ul className="divide-y divide-(--color-border)">
              {(users.data?.data ?? []).map((u) => (
                <li key={u.id} className="flex items-center gap-3 py-3">
                  <Avatar name={u.name} />
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium text-(--color-text)">{u.name}</p>
                    <p className="truncate text-xs text-(--color-text-muted)">{u.email}</p>
                  </div>
                  <StatusBadge status={u.type} />
                  <StatusBadge status={u.status} />
                  <span className="hidden w-24 text-right text-xs text-(--color-text-muted) md:block">
                    {u.last_login_at ? <DateTimeText value={u.last_login_at} mode="date" /> : "Never"}
                  </span>
                </li>
              ))}
              {!users.isPending && (users.data?.data ?? []).length === 0 && (
                <li className="py-4">
                  <EmptyState title="No users" description="Adjust the filters above." />
                </li>
              )}
            </ul>
          )}
        </Card>

        <Card
          title="Recent Activity"
          actions={
            <Link to="/audit" className="text-xs font-medium text-(--color-admin-accent) hover:underline">
              View All
            </Link>
          }
        >
          {!canAudit ? (
            <EmptyState title="No permission" description="audit.view required to read the log." />
          ) : (
            <table className="w-full text-sm">
              <thead>
                <tr className="text-left text-xs text-(--color-text-muted)">
                  <th className="pb-2 font-medium">Event</th>
                  <th className="pb-2 font-medium">Subject</th>
                  <th className="pb-2 font-medium">Actor</th>
                  <th className="pb-2 text-right font-medium">When</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-(--color-border)">
                {(audit.data?.data ?? []).map((log) => (
                  <tr key={log.id}>
                    <td className="py-2.5">
                      <StatusBadge status={log.event}>{log.event}</StatusBadge>
                    </td>
                    <td className="py-2.5 font-mono text-xs text-(--color-text-muted)">
                      {log.auditable_type ? `${log.auditable_type.split("\\").pop() ?? ""}#${String(log.auditable_id ?? "")}` : "—"}
                    </td>
                    <td className="py-2.5">{log.user?.name ?? "system"}</td>
                    <td className="py-2.5 text-right text-xs text-(--color-text-muted)">
                      <DateTimeText value={log.created_at} mode="datetime" />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </Card>
      </div>

      {/* Right column — Pending approvals + Branches (SkyNest: Flight Schedule + Flight Details) */}
      <div className="space-y-5">
        <Card
          title="Pending Approvals"
          actions={
            <Link to="/approvals" className="text-xs font-medium text-(--color-admin-accent) hover:underline">
              View queue
            </Link>
          }
        >
          {!canApprovals ? (
            <EmptyState title="No permission" description="approvals.view required." />
          ) : (
            <ul className="space-y-3">
              {(approvals.data?.data ?? []).map((a) => (
                <li key={a.id} className="flex items-center gap-3">
                  <Avatar name={a.requester?.name ?? "?"} className="h-7 w-7 text-[10px]" />
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium">{a.action}</p>
                    <p className="text-xs text-(--color-text-muted)">by {a.requester?.name ?? "—"}</p>
                  </div>
                  <StatusBadge status={a.status} />
                </li>
              ))}
              {!approvals.isPending && (approvals.data?.data ?? []).length === 0 && (
                <li>
                  <EmptyState title="Queue clear" description="No requests awaiting a checker." />
                </li>
              )}
            </ul>
          )}
        </Card>

        <Card title="Branches">
          {!canBranches ? (
            <EmptyState title="No permission" description="branches.view required." />
          ) : (
            <ul className="space-y-3">
              {branchList.map((b) => (
                <li key={b.id} className="flex items-center gap-3">
                  <span className="flex h-8 w-8 items-center justify-center rounded-(--radius-md) bg-(--color-app-bg)">
                    <Plane className="h-4 w-4 text-(--color-text-muted)" aria-hidden />
                  </span>
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium">{b.name}</p>
                    <p className="text-xs text-(--color-text-muted)">
                      {b.code} · {b.type.replace(/_/g, " ")}
                    </p>
                  </div>
                  <StatusBadge status={b.status} />
                </li>
              ))}
              {!branches.isPending && branchList.length === 0 && (
                <li>
                  <EmptyState title="No branches" description="Pick a company in the switcher." />
                </li>
              )}
            </ul>
          )}
        </Card>
      </div>
      </div>
    </div>
  );
}

function num(v: number | null | undefined): string {
  return v === null || v === undefined ? "—" : String(v);
}

function Kpi({ label, value, sub, warn = false }: {
  label: string;
  value: ReactNode;
  sub?: ReactNode;
  warn?: boolean;
}) {
  return (
    <div className="rounded-(--radius-lg) border border-(--color-border) bg-(--color-card-bg,transparent) p-3 shadow-sm">
      <p className="text-[11px] font-medium uppercase tracking-wide text-(--color-text-muted)">{label}</p>
      <p className={`mt-1 text-xl font-semibold ${warn ? "text-(--color-danger,red)" : "text-(--color-text)"}`}>{value}</p>
      {sub !== undefined && <p className="mt-0.5 text-xs text-(--color-text-muted)">{sub}</p>}
    </div>
  );
}
