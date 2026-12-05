import { DateTimeText, PageHeader } from "@skygo/ui";
import {
  useApprovals,
  useBranches,
  useCompanies,
  useStaffInvites,
  useUsers,
} from "@/api/hooks";
import { useAuth } from "@/stores/auth";
import { useTenant } from "@/stores/tenant";
import type { Paginated } from "@/api/types";
import { Card } from "@/components/ui";

function totalOf<T>(data: Paginated<T> | T[] | undefined): number {
  if (!data) return 0;
  return Array.isArray(data) ? data.length : data.meta.total;
}

function Kpi({ label, value, hint }: { label: string; value: number | string; hint?: string }) {
  return (
    <div className="rounded-[--radius-lg] border border-[--color-border] bg-[--color-surface] p-4">
      <p className="text-xs font-medium uppercase tracking-wide text-[--color-text-muted]">{label}</p>
      <p className="mt-1 text-2xl font-semibold text-[--color-text]">{value}</p>
      {hint && <p className="mt-1 text-xs text-[--color-text-muted]">{hint}</p>}
    </div>
  );
}

export default function DashboardPage() {
  const { user, hasPermission } = useAuth();
  const { companyId, options } = useTenant();

  const canUsers = hasPermission("users.view");
  const canApprovals = hasPermission("approvals.view");
  const canCompanies = hasPermission("companies.view");
  const canInvites = hasPermission("staff.invite");

  const users = useUsers({ per_page: 1 });
  const approvals = useApprovals({ per_page: 1, status: "pending" });
  const companies = useCompanies();
  const branches = useBranches();
  const invites = useStaffInvites({ per_page: 1, status: "pending" });

  const companyName = options?.companies.find((c) => c.id === companyId)?.name ?? "All companies";

  return (
    <div>
      <PageHeader title={`Welcome back, ${user?.name.split(" ")[0] ?? "staff"}`} />

      <div className="mb-6 flex flex-wrap items-center gap-3 text-sm text-[--color-text-muted]">
        <span>
          Scope: <strong className="text-[--color-text]">{companyName}</strong>
        </span>
        <span aria-hidden>·</span>
        <span>
          <DateTimeText value={new Date()} mode="datetime" />
        </span>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {canUsers && <Kpi label="Users" value={users.data ? totalOf(users.data) : "—"} hint="in current company" />}
        {canApprovals && (
          <Kpi
            label="Pending approvals"
            value={approvals.data ? totalOf(approvals.data) : "—"}
            hint="maker-checker queue"
          />
        )}
        {canInvites && (
          <Kpi label="Open invites" value={invites.data ? totalOf(invites.data) : "—"} hint="awaiting acceptance" />
        )}
        {canCompanies && (
          <Kpi label="Companies" value={totalOf(companies.data)} hint={`${String(totalOf(branches.data))} branches`} />
        )}
      </div>

      <div className="mt-6">
        <Card title="Phase 1 modules">
          <p className="text-sm text-[--color-text-muted]">
            Identity, tenancy, RBAC, audit and maker-checker approvals are live.
            Booking, fleet, network and inventory modules land in later phases —
            their navigation entries appear here as each ships.
          </p>
        </Card>
      </div>
    </div>
  );
}
