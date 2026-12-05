import { useState } from "react";
import { Link } from "react-router-dom";
import { Plane } from "lucide-react";
import { DateTimeText, EmptyState, StatusBadge } from "@skygo/ui";
import {
  useApprovals,
  useAuditLogs,
  useBranches,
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

  const users = useUsers({ per_page: 5, type: type || undefined, status: status || undefined }, canUsers);
  const audit = useAuditLogs({ per_page: 5 }, canAudit);
  const approvals = useApprovals({ per_page: 5, status: "pending" }, canApprovals);
  const branches = useBranches(canBranches);

  const branchList: Branch[] = rows(branches.data).slice(0, 4);

  return (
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
  );
}
