import { useMemo, useState } from "react";
import { NavLink, Outlet, useLocation, useNavigate } from "react-router-dom";
import {
  Bell,
  Building2,
  CalendarClock,
  ChevronDown,
  CircleDollarSign,
  ClipboardCheck,
  Coins,
  Database,
  Flag,
  Gauge,
  KeyRound,
  Landmark,
  LogOut,
  MapPin,
  Plane,
  PlaneTakeoff,
  ScanLine,
  Route as RouteIcon,
  Rows3,
  ScrollText,
  Search,
  Tag,
  Tickets,
  Users,
  Wrench,
} from "lucide-react";
import { cn } from "@/lib/utils";
import { useAuth } from "@/stores/auth";
import { useTenant } from "@/stores/tenant";
import { useApprovals } from "@/api/hooks";
import { Avatar, Select } from "./ui";

interface NavItem {
  to: string;
  label: string;
  icon: typeof Gauge;
  permission?: string;
}

interface NavGroup {
  label: string;
  icon?: typeof Gauge;
  collapsible: boolean;
  items: NavItem[];
}

const NAV: NavGroup[] = [
  {
    label: "",
    collapsible: false,
    items: [{ to: "/", label: "Dashboard", icon: Gauge }],
  },
  {
    label: "Administration",
    icon: Users,
    collapsible: true,
    items: [
      { to: "/users", label: "Users & Invites", icon: Users, permission: "users.view" },
      { to: "/privacy-requests", label: "Privacy Requests", icon: KeyRound, permission: "users.view" },
      { to: "/roles", label: "Roles & Permissions", icon: KeyRound, permission: "roles.view" },
      { to: "/tenancy", label: "Companies & Branches", icon: Building2, permission: "companies.view" },
      { to: "/settings", label: "Settings", icon: Wrench, permission: "settings.view" },
    ],
  },
  {
    label: "Master Data",
    icon: Database,
    collapsible: true,
    items: [
      { to: "/master-data/countries", label: "Countries", icon: Flag, permission: "countries.manage" },
      { to: "/master-data/currencies", label: "Currencies", icon: Coins, permission: "currencies.manage" },
      { to: "/master-data/exchange-rates", label: "Exchange Rates", icon: CircleDollarSign, permission: "exchange_rates.manage" },
      { to: "/master-data/cities", label: "Cities", icon: Landmark, permission: "cities.manage" },
      { to: "/master-data/airports", label: "Airports", icon: Plane, permission: "airports.manage" },
      { to: "/master-data/airlines", label: "Airlines", icon: Plane, permission: "airlines.manage" },
      { to: "/master-data/destinations", label: "Destinations", icon: MapPin, permission: "destinations.manage" },
      { to: "/cms", label: "Site Content", icon: ScrollText, permission: "cms.manage" },
    ],
  },
  {
    label: "Fleet",
    icon: PlaneTakeoff,
    collapsible: true,
    items: [
      { to: "/fleet/aircraft", label: "Aircraft", icon: PlaneTakeoff, permission: "fleet.view" },
      { to: "/fleet/aircraft-types", label: "Aircraft Types", icon: Wrench, permission: "fleet.manage" },
      { to: "/fleet/seat-maps", label: "Seat Maps", icon: Rows3, permission: "seatmaps.manage" },
    ],
  },
  {
    label: "Network",
    icon: CalendarClock,
    collapsible: true,
    items: [
      { to: "/network/routes", label: "Routes", icon: RouteIcon, permission: "routes.view" },
      { to: "/network/schedules", label: "Schedules", icon: CalendarClock, permission: "schedules.manage" },
      { to: "/network/flights", label: "Flights", icon: PlaneTakeoff, permission: "flights.view" },
      { to: "/network/booking-classes", label: "Booking classes", icon: Tickets, permission: "inventory.view" },
    ],
  },
  {
    label: "Operations",
    icon: Tickets,
    collapsible: true,
    items: [
      { to: "/ops/board", label: "Ops board", icon: PlaneTakeoff, permission: "opsboard.view" },
      { to: "/ops/disruptions", label: "Disruptions", icon: KeyRound, permission: "opsboard.view" },
      { to: "/ops/alerts", label: "Alerts", icon: ClipboardCheck, permission: "opsboard.view" },
      { to: "/ops/checkin", label: "Check-in", icon: ClipboardCheck, permission: "checkin.desk" },
      { to: "/ops/gate", label: "Gate", icon: ScanLine, permission: "checkin.gate" },
      { to: "/bookings", label: "Bookings", icon: Tickets, permission: "bookings.view" },
    ],
  },
  {
    label: "Pricing",
    icon: Tag,
    collapsible: true,
    items: [
      { to: "/pricing/fare-families", label: "Fare families", icon: Tickets, permission: "fares.view" },
      { to: "/pricing/fares", label: "Fares", icon: CircleDollarSign, permission: "fares.view" },
      { to: "/pricing/tax-rules", label: "Tax rules", icon: Landmark, permission: "fares.view" },
      { to: "/pricing/discounts", label: "Discounts", icon: Tag, permission: "fares.view" },
      { to: "/pricing/promo-codes", label: "Promo codes", icon: ScrollText, permission: "fares.view" },
      { to: "/pricing/ancillaries", label: "Ancillaries", icon: Coins, permission: "ancillaries.view" },
      { to: "/pricing/ancillary-revenue", label: "Ancillary revenue", icon: CircleDollarSign, permission: "ancillaries.view" },
    ],
  },
  {
    label: "Finance",
    icon: CircleDollarSign,
    collapsible: true,
    items: [
      { to: "/finance/payments", label: "Payments", icon: CircleDollarSign, permission: "payments.view" },
      { to: "/finance/exceptions", label: "Payment Exceptions", icon: ClipboardCheck, permission: "inventory.view" },
      { to: "/finance/reconciliation", label: "Reconciliation", icon: ClipboardCheck, permission: "reconciliation.manage" },
      { to: "/finance/reports", label: "Reports", icon: ScrollText, permission: "reports.view" },
      { to: "/finance/fraud", label: "Fraud queue", icon: KeyRound, permission: "payments.view" },
      { to: "/finance/templates", label: "Notifications", icon: ScrollText, permission: "notifications.manage" },
    ],
  },
  {
    label: "Governance",
    icon: ClipboardCheck,
    collapsible: true,
    items: [
      { to: "/approvals", label: "Approvals", icon: ClipboardCheck, permission: "approvals.view" },
      { to: "/audit", label: "Audit Log", icon: ScrollText, permission: "audit.view" },
    ],
  },
];

const PAGE_TITLES: Record<string, string> = {
  "/": "Overview",
  "/users": "Users & Invites",
  "/roles": "Roles & Permissions",
  "/tenancy": "Companies & Branches",
  "/approvals": "Approvals",
  "/audit": "Audit Log",
  "/settings": "Settings",
  "/cms": "Site Content",
  "/finance/reports": "Reports",
  "/master-data/countries": "Countries",
  "/master-data/currencies": "Currencies",
  "/master-data/exchange-rates": "Exchange Rates",
  "/master-data/cities": "Cities",
  "/master-data/airports": "Airports",
  "/master-data/airlines": "Airlines",
  "/master-data/destinations": "Destinations",
  "/fleet/aircraft": "Fleet",
  "/fleet/aircraft-types": "Aircraft Types",
  "/fleet/seat-maps": "Seat Maps",
  "/network/routes": "Routes",
  "/network/schedules": "Schedules",
  "/network/flights": "Flights",
  "/network/booking-classes": "Booking Classes",
  "/ops/board": "Ops Board",
  "/ops/disruptions": "Disruptions",
  "/ops/alerts": "Ops Alerts",
  "/ops/checkin": "Check-in Desk",
  "/ops/gate": "Gate",
  "/pricing/fare-families": "Fare Families",
  "/pricing/fares": "Fares",
  "/pricing/tax-rules": "Tax Rules",
  "/pricing/discounts": "Discounts",
  "/pricing/promo-codes": "Promo Codes",
  "/pricing/ancillaries": "Ancillaries",
  "/pricing/ancillary-revenue": "Ancillary Revenue",
};

function CollapsibleGroup({ group }: { group: NavGroup }) {
  const location = useLocation();
  const childActive = group.items.some((i) => i.to === location.pathname);
  const [open, setOpen] = useState(true);

  if (!group.collapsible) {
    return (
      <ul className="space-y-0.5">
        {group.items.map((item) => (
          <NavRow key={item.to} item={item} />
        ))}
      </ul>
    );
  }

  return (
    <div>
      <button
        type="button"
        onClick={() => {
          setOpen((o) => !o);
        }}
        className={cn(
          "flex w-full items-center gap-2 rounded-(--radius-md) px-3 py-2 text-sm font-medium",
          childActive ? "text-(--color-admin-accent)" : "text-(--color-admin-sidebar-text)",
        )}
      >
        {group.icon && <group.icon className="h-4 w-4 text-(--color-admin-sidebar-muted)" aria-hidden />}
        {group.label}
        <ChevronDown
          className={cn("ml-auto h-3.5 w-3.5 text-(--color-admin-sidebar-muted) transition-transform", open && "rotate-180")}
          aria-hidden
        />
      </button>
      {open && (
        <ul className="ml-5 space-y-0.5 border-l border-(--color-border) pl-3">
          {group.items.map((item) => (
            <NavRow key={item.to} item={item} />
          ))}
        </ul>
      )}
    </div>
  );
}

function NavRow({ item }: { item: NavItem }) {
  return (
    <li>
      <NavLink
        to={item.to}
        end={item.to === "/"}
        className={({ isActive }) =>
          cn(
            "flex items-center gap-2 rounded-(--radius-md) px-3 py-2 text-sm",
            isActive
              ? "bg-(--color-admin-accent) font-medium text-white shadow-sm"
              : "text-(--color-admin-sidebar-text) hover:bg-(--color-app-bg)",
          )
        }
      >
        <item.icon className="h-4 w-4 shrink-0" aria-hidden />
        {item.label}
      </NavLink>
    </li>
  );
}

function ContextSwitcher() {
  const { companyId, branchId, options, switchContext } = useTenant();
  const { isSuperAdmin } = useAuth();
  const [busy, setBusy] = useState(false);

  if (!options) return null;

  // Super-admins may sit at "all companies" scope; everyone else is pinned
  // to their single company, so the empty option only exists for them.
  const canSelectAll = isSuperAdmin || options.companies.length !== 1;

  return (
    <div className="hidden items-center gap-2 md:flex" aria-label="Company and branch context">
      <Select
        aria-label="Company"
        value={companyId ?? ""}
        onChange={(e) => {
          setBusy(true);
          void switchContext(e.target.value === "" ? null : Number(e.target.value), null).finally(() => {
            setBusy(false);
          });
        }}
        disabled={busy || options.companies.length === 0}
        className="max-w-40 border-0 bg-(--color-app-bg)"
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
          setBusy(true);
          void switchContext(companyId, e.target.value === "" ? null : Number(e.target.value)).finally(() => {
            setBusy(false);
          });
        }}
        disabled={busy}
        className="max-w-36 border-0 bg-(--color-app-bg)"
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

function ProfileMenu() {
  const { user, logout } = useAuth();
  const navigate = useNavigate();
  const [open, setOpen] = useState(false);

  return (
    <div className="relative">
      <button
        type="button"
        onClick={() => {
          setOpen((o) => !o);
        }}
        className="flex items-center gap-2 rounded-(--radius-md) px-2 py-1.5 hover:bg-(--color-app-bg)"
        aria-expanded={open}
      >
        <Avatar name={user?.name ?? "?"} />
        <span className="hidden text-left leading-tight sm:block">
          <span className="block text-sm font-medium text-(--color-text)">{user?.name}</span>
          <span className="block text-xs text-(--color-text-muted)">
            {user?.roles.length ? user.roles.join(", ") : "Admin"}
          </span>
        </span>
        <ChevronDown className="h-3.5 w-3.5 text-(--color-text-muted)" aria-hidden />
      </button>
      {open && (
        <div className="absolute right-0 top-full z-20 mt-1 w-44 rounded-(--radius-md) border border-(--color-border) bg-(--color-surface) py-1 shadow-lg">
          <button
            type="button"
            className="flex w-full items-center gap-2 px-3 py-2 text-sm text-(--color-danger) hover:bg-(--color-app-bg)"
            onClick={() => {
              void logout().then(() => {
                void navigate("/login", { replace: true });
              });
            }}
          >
            <LogOut className="h-4 w-4" aria-hidden />
            Sign out
          </button>
        </div>
      )}
    </div>
  );
}

export function AppShell() {
  const { logout, hasPermission } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [search, setSearch] = useState("");

  // Bell badge mirrors the pending-approvals queue (only when the user can act).
  const canSeeApprovals = hasPermission("approvals.view");
  const pendingApprovals = useApprovals({ per_page: 1, status: "pending" }, canSeeApprovals);
  const pendingCount = pendingApprovals.data?.meta.total ?? 0;

  const groups = useMemo(
    () =>
      NAV.map((g) => ({
        ...g,
        items: g.items.filter((i) => !i.permission || hasPermission(i.permission)),
      })).filter((g) => g.items.length > 0),
    [hasPermission],
  );

  const title = PAGE_TITLES[location.pathname] ?? "SkyGo Admin";

  return (
    <div className="flex min-h-screen bg-(--color-app-bg)">
      {/* White sidebar — SkyNest reference 04 */}
      <aside className="flex w-60 shrink-0 flex-col border-r border-(--color-border) bg-(--color-surface)">
        <div className="flex h-16 items-center px-5">
          <span className="text-xl font-bold tracking-tight text-(--color-text)">
            Sky<span className="text-(--color-admin-accent)">Go</span>
          </span>
        </div>

        <nav className="flex-1 space-y-1 overflow-y-auto px-3">
          {groups.map((group, gi) => (
            <CollapsibleGroup key={group.label || gi} group={group} />
          ))}
        </nav>

        {/* Promo card (reference's savings card) */}
        <div className="mx-3 mb-3 rounded-(--radius-lg) bg-gradient-to-br from-(--color-admin-accent) to-(--color-navy-700) p-4 text-white">
          <Plane className="mb-2 h-6 w-6" aria-hidden />
          <p className="text-sm font-semibold">SkyGo Operations</p>
          <p className="mt-1 text-xs text-white/80">
            Flights, bookings &amp; crew tools land here as phases ship.
          </p>
        </div>

        <div className="border-t border-(--color-border) p-3">
          <button
            type="button"
            onClick={() => {
              void logout().then(() => {
                void navigate("/login", { replace: true });
              });
            }}
            className="flex w-full items-center gap-2 rounded-(--radius-md) px-3 py-2 text-sm text-(--color-admin-sidebar-text) hover:bg-(--color-app-bg)"
          >
            <LogOut className="h-4 w-4" aria-hidden />
            Log Out
          </button>
        </div>
      </aside>

      {/* Main column */}
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex h-16 items-center gap-4 bg-(--color-surface) px-6">
          <h1 className="text-lg font-semibold text-(--color-text)">{title}</h1>

          <div className="relative mx-auto w-full max-w-md">
            <Search className="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-(--color-text-muted)" aria-hidden />
            <input
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
              }}
              placeholder="search anything"
              aria-label="Global search"
              className="w-full rounded-full border-0 bg-(--color-app-bg) py-2 pl-9 pr-4 text-sm text-(--color-text) placeholder:text-(--color-text-muted) focus:outline-none focus:ring-2 focus:ring-(--color-admin-accent)"
            />
          </div>

          <div className="ml-auto flex items-center gap-3">
            <ContextSwitcher />
            <button
              type="button"
              aria-label="Notifications"
              className="relative rounded-full p-2 text-(--color-text-muted) hover:bg-(--color-app-bg)"
            >
              <Bell className="h-5 w-5" aria-hidden />
              {pendingCount > 0 && (
                <span className="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-(--color-danger) px-1 text-[10px] font-semibold text-white">
                  {pendingCount > 9 ? "9+" : pendingCount}
                </span>
              )}
            </button>
            <ProfileMenu />
          </div>
        </header>

        <main className="flex-1 overflow-y-auto p-6">
          <Outlet />
        </main>
      </div>
    </div>
  );
}
