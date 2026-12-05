import { useMemo, useState } from "react";
import { NavLink, Outlet, useNavigate } from "react-router-dom";
import {
  Building2,
  ClipboardCheck,
  Gauge,
  KeyRound,
  LogOut,
  ScrollText,
  Search,
  Users,
} from "lucide-react";
import { cn } from "@/lib/utils";
import { useAuth } from "@/stores/auth";
import { useTenant } from "@/stores/tenant";
import { Select } from "./ui";

interface NavItem {
  to: string;
  label: string;
  icon: typeof Gauge;
  /** Hide entirely when the user lacks this permission. */
  permission?: string;
}

interface NavGroup {
  label: string;
  items: NavItem[];
}

const NAV: NavGroup[] = [
  {
    label: "Overview",
    items: [{ to: "/", label: "Dashboard", icon: Gauge }],
  },
  {
    label: "Administration",
    items: [
      { to: "/users", label: "Users & Invites", icon: Users, permission: "users.view" },
      { to: "/roles", label: "Roles & Permissions", icon: KeyRound, permission: "roles.view" },
      { to: "/tenancy", label: "Companies & Branches", icon: Building2, permission: "companies.view" },
    ],
  },
  {
    label: "Governance",
    items: [
      { to: "/approvals", label: "Approvals", icon: ClipboardCheck, permission: "approvals.view" },
      { to: "/audit", label: "Audit Log", icon: ScrollText, permission: "audit.view" },
    ],
  },
];

function ContextSwitcher() {
  const { companyId, branchId, options, switchContext } = useTenant();
  const { isSuperAdmin } = useAuth();
  const [busy, setBusy] = useState(false);

  if (!options) return null;

  // Super-admins may sit at "all companies" scope; everyone else is pinned
  // to their single company, so the empty option only exists for them.
  const canSelectAll = isSuperAdmin || options.companies.length !== 1;

  const onCompany = (value: string) => {
    setBusy(true);
    void switchContext(value === "" ? null : Number(value), null).finally(() => {
      setBusy(false);
    });
  };
  const onBranch = (value: string) => {
    setBusy(true);
    void switchContext(companyId, value === "" ? null : Number(value)).finally(() => {
      setBusy(false);
    });
  };

  return (
    <div className="flex items-center gap-2" aria-label="Company and branch context">
      <Select
        aria-label="Company"
        value={companyId ?? ""}
        onChange={(e) => {
          onCompany(e.target.value);
        }}
        disabled={busy || options.companies.length === 0}
        className="max-w-44"
      >
        {canSelectAll && <option value="">All companies</option>}
        {options.companies.map((c) => (
          <option key={c.id} value={c.id}>
            {c.name}
          </option>
        ))}
        {options.companies.length === 0 && <option value="">No company</option>}
      </Select>
      <Select
        aria-label="Branch"
        value={branchId ?? ""}
        onChange={(e) => {
          onBranch(e.target.value);
        }}
        disabled={busy}
        className="max-w-40"
      >
        <option value="">All branches</option>
        {options.branches.map((b) => (
          <option key={b.id} value={b.id}>
            {b.name}
          </option>
        ))}
      </Select>
    </div>
  );
}

export function AppShell() {
  const { user, logout, hasPermission, isSuperAdmin } = useAuth();
  const navigate = useNavigate();
  const [search, setSearch] = useState("");

  const groups = useMemo(
    () =>
      NAV.map((g) => ({
        ...g,
        items: g.items.filter((i) => !i.permission || hasPermission(i.permission)),
      })).filter((g) => g.items.length > 0),
    [hasPermission],
  );

  const onLogout = () => {
    void logout().then(() => {
      void navigate("/login", { replace: true });
    });
  };

  return (
    <div className="flex min-h-screen">
      {/* Sidebar — navy, grouped nav (screenshot 4 pattern) */}
      <aside className="flex w-60 flex-col bg-[--color-navy-900] text-navy-100">
        <div className="flex h-14 items-center gap-2 px-4">
          <span className="text-lg font-bold tracking-wide text-white">
            Sky<span className="text-[--color-gold-400]">Go</span>
          </span>
          <span className="rounded bg-[--color-navy-700] px-1.5 py-0.5 text-[10px] font-semibold uppercase text-[--color-navy-200]">
            Admin
          </span>
        </div>
        <nav className="flex-1 overflow-y-auto px-2 pb-4">
          {groups.map((group) => (
            <div key={group.label} className="mt-4">
              <p className="px-2 pb-1 text-[10px] font-semibold uppercase tracking-wider text-[--color-navy-300]">
                {group.label}
              </p>
              <ul className="space-y-0.5">
                {group.items.map((item) => (
                  <li key={item.to}>
                    <NavLink
                      to={item.to}
                      end={item.to === "/"}
                      className={({ isActive }) =>
                        cn(
                          "flex items-center gap-2 rounded-[--radius-md] px-2 py-1.5 text-sm",
                          isActive
                            ? "bg-[--color-navy-700] font-medium text-white"
                            : "text-[--color-navy-200] hover:bg-[--color-navy-800] hover:text-white",
                        )
                      }
                    >
                      <item.icon className="h-4 w-4 shrink-0" aria-hidden />
                      {item.label}
                    </NavLink>
                  </li>
                ))}
              </ul>
            </div>
          ))}
        </nav>
        {isSuperAdmin && (
          <p className="px-4 pb-3 text-[10px] uppercase tracking-wider text-[--color-gold-400]">
            Super admin
          </p>
        )}
      </aside>

      {/* Main column */}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex h-14 items-center gap-4 border-b border-[--color-border] bg-[--color-surface] px-4">
          <div className="relative w-full max-w-sm">
            <Search className="pointer-events-none absolute left-2.5 top-2.5 h-4 w-4 text-[--color-text-muted]" aria-hidden />
            <input
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
              }}
              placeholder="Search…"
              aria-label="Global search"
              className="w-full rounded-[--radius-md] border border-[--color-border] bg-[--color-app-bg] py-2 pl-8 pr-3 text-sm focus:border-[--color-brand] focus:outline-none"
            />
          </div>
          <div className="ml-auto flex items-center gap-4">
            <ContextSwitcher />
            <div className="flex items-center gap-2 border-l border-[--color-border] pl-4">
              <div className="text-right leading-tight">
                <p className="text-sm font-medium">{user?.name}</p>
                <p className="text-xs text-[--color-text-muted]">
                  {user?.roles.length ? user.roles.join(", ") : user?.type}
                </p>
              </div>
              <button
                type="button"
                onClick={onLogout}
                title="Sign out"
                className="rounded-[--radius-md] p-2 text-[--color-text-muted] hover:bg-[--color-app-bg] hover:text-[--color-danger]"
              >
                <LogOut className="h-4 w-4" aria-hidden />
              </button>
            </div>
          </div>
        </header>
        <main className="flex-1 overflow-y-auto p-6">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
