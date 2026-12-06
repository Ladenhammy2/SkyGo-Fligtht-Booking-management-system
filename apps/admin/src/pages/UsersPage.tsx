import { useState, type SyntheticEvent } from "react";
import type { ColumnDef, SortingState, Updater } from "@tanstack/react-table";
import { DataTable, DateTimeText, StatusBadge } from "@skygo/ui";
import { ApiError } from "@/api/client";
import {
  useCreateInvite,
  useRevokeInvite,
  useRoleNames,
  useStaffInvites,
  useSyncUserRoles,
  useUpdateUser,
  useUsers,
} from "@/api/hooks";
import type { StaffInvite, User } from "@/api/types";
import { useAuth } from "@/stores/auth";
import { useTenant } from "@/stores/tenant";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";

function InvitePanel() {
  const { branchId } = useTenant();
  const roles = useRoleNames();
  const create = useCreateInvite();
  const revoke = useRevokeInvite();
  const invites = useStaffInvites({ per_page: 10 });

  const [email, setEmail] = useState("");
  const [role, setRole] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [inviteUrl, setInviteUrl] = useState<string | null>(null);

  const onSubmit = async (e: SyntheticEvent) => {
    e.preventDefault();
    setError(null);
    setInviteUrl(null);
    try {
      const res = await create.mutateAsync({ email, role, branch_id: branchId });
      const url = "invite_url" in res ? res.invite_url : null;
      setInviteUrl(url);
      setEmail("");
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Invite failed.");
    }
  };

  const inviteColumns: ColumnDef<StaffInvite>[] = [
    { accessorKey: "email", header: "Email" },
    { accessorKey: "role", header: "Role" },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      accessorKey: "expires_at",
      header: "Expires",
      cell: ({ row }) =>
        row.original.expires_at ? <DateTimeText value={row.original.expires_at} mode="date" /> : "—",
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) =>
        row.original.status === "pending" ? (
          <Button
            variant="ghost"
            className="text-(--color-danger)"
            onClick={() => void revoke.mutateAsync(row.original.id)}
          >
            Revoke
          </Button>
        ) : null,
    },
  ];

  return (
    <Card title="Staff invites">
      <form onSubmit={onSubmit} className="mb-4 flex flex-wrap items-end gap-3">
        <Field label="Email">
          <Input
            type="email"
            required
            value={email}
            onChange={(e) => {
              setEmail(e.target.value);
            }}
            className="w-64"
          />
        </Field>
        <Field label="Role">
          <Select
            required
            value={role}
            onChange={(e) => {
              setRole(e.target.value);
            }}
          >
            <option value="">Choose…</option>
            {(roles.data ?? []).map((r) => (
              <option key={r} value={r}>
                {r}
              </option>
            ))}
          </Select>
        </Field>
        <Button type="submit" disabled={create.isPending}>
          {create.isPending ? "Sending…" : "Invite"}
        </Button>
      </form>
      <ErrorText>{error}</ErrorText>
      {inviteUrl && (
        <p className="mb-4 rounded-(--radius-md) bg-(--color-info)/10 px-3 py-2 text-sm">
          Invite link (share with the staff member):{" "}
          <code className="break-all font-mono text-xs">{inviteUrl}</code>
        </p>
      )}
      <DataTable
        columns={inviteColumns}
        data={invites.data?.data ?? []}
        loading={invites.isPending}
        emptyTitle="No invites"
        emptyDescription="Issue an invite above to onboard staff."
      />
    </Card>
  );
}

export default function UsersPage() {
  const { hasPermission, user: me } = useAuth();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const [type, setType] = useState("");
  const [page, setPage] = useState(0);
  const [perPage] = useState(25);
  const [sorting, setSorting] = useState<SortingState>([]);
  const [roleEdit, setRoleEdit] = useState<{ user: User; roles: string[] } | null>(null);
  const [roleError, setRoleError] = useState<string | null>(null);

  const users = useUsers({
    page: page + 1,
    per_page: perPage,
    search: search || undefined,
    status: status || undefined,
    type: type || undefined,
  });
  const update = useUpdateUser();
  const syncRoles = useSyncUserRoles();
  const roleNames = useRoleNames();
  const canSuspend = hasPermission("users.suspend");
  const canManageRoles = hasPermission("roles.manage");

  const columns: ColumnDef<User>[] = [
    { accessorKey: "name", header: "Name" },
    { accessorKey: "email", header: "Email" },
    {
      accessorKey: "type",
      header: "Type",
      cell: ({ row }) => <StatusBadge status={row.original.type} />,
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      id: "roles",
      header: "Roles",
      enableSorting: false,
      cell: ({ row }) => row.original.roles.join(", ") || "—",
    },
    {
      id: "branch",
      header: "Branch",
      enableSorting: false,
      cell: ({ row }) => row.original.branch?.name ?? "—",
    },
    {
      accessorKey: "last_login_at",
      header: "Last login",
      cell: ({ row }) =>
        row.original.last_login_at ? (
          <DateTimeText value={row.original.last_login_at} mode="datetime" />
        ) : (
          "Never"
        ),
    },
    ...(canSuspend || canManageRoles
      ? [
          {
            id: "actions",
            header: "",
            enableSorting: false,
            cell: ({ row }: { row: { original: User } }) =>
              row.original.id !== me?.id ? (
                <div className="flex justify-end gap-2">
                  {canManageRoles && (
                    <Button
                      variant="ghost"
                      onClick={() => {
                        setRoleError(null);
                        setRoleEdit({ user: row.original, roles: [...row.original.roles] });
                      }}
                    >
                      Roles
                    </Button>
                  )}
                  {canSuspend && (
                    <Button
                      variant="ghost"
                      className={row.original.status === "suspended" ? "text-(--color-success)" : "text-(--color-danger)"}
                      disabled={update.isPending}
                      onClick={() =>
                        void update.mutateAsync({
                          id: row.original.id,
                          status: row.original.status === "suspended" ? "active" : "suspended",
                        })
                      }
                    >
                      {row.original.status === "suspended" ? "Reactivate" : "Suspend"}
                    </Button>
                  )}
                </div>
              ) : null,
          } satisfies ColumnDef<User>,
        ]
      : []),
  ];

  const onSortingChange = (updater: Updater<SortingState>) => {
    setSorting((prev) => (typeof updater === "function" ? updater(prev) : updater));
  };

  return (
    <div className="space-y-5">
      <Card title="All Users">
        <div className="mb-4 flex flex-wrap items-end gap-3">
          <Field label="Search">
            <Input
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(0);
              }}
              placeholder="Name or email"
              className="w-64 bg-(--color-app-bg)"
            />
          </Field>
          <Field label="Status">
            <Select
              value={status}
              onChange={(e) => {
                setStatus(e.target.value);
                setPage(0);
              }}
              className="bg-(--color-app-bg)"
            >
              <option value="">All</option>
              <option value="active">Active</option>
              <option value="suspended">Suspended</option>
              <option value="locked">Locked</option>
            </Select>
          </Field>
          <Field label="Type">
            <Select
              value={type}
              onChange={(e) => {
                setType(e.target.value);
                setPage(0);
              }}
              className="bg-(--color-app-bg)"
            >
              <option value="">All</option>
              <option value="staff">Staff</option>
              <option value="customer">Customer</option>
            </Select>
          </Field>
        </div>

        <DataTable
          columns={columns}
          data={users.data?.data ?? []}
          loading={users.isPending}
          emptyTitle="No users"
          emptyDescription="Try widening your filters."
          serverSide={{
            sorting,
            onSortingChange,
            pageCount: users.data?.meta.last_page ?? 1,
            pageIndex: page,
            pageSize: perPage,
            onPageChange: (index) => {
              setPage(index);
            },
            totalRows: users.data?.meta.total,
          }}
        />
      </Card>

      {hasPermission("staff.invite") && <InvitePanel />}

      {roleEdit && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
          <Card className="w-full max-w-md space-y-4 p-5">
            <h2 className="text-lg font-semibold">
              Roles — {roleEdit.user.name}
            </h2>
            <div className="space-y-2">
              {(roleNames.data ?? []).map((r) => (
                <label key={r} className="flex items-center gap-2 text-sm">
                  <input
                    type="checkbox"
                    checked={roleEdit.roles.includes(r)}
                    onChange={(e) => {
                      setRoleEdit((cur) =>
                        cur === null
                          ? cur
                          : {
                              ...cur,
                              roles: e.target.checked
                                ? [...cur.roles, r]
                                : cur.roles.filter((x) => x !== r),
                            },
                      );
                    }}
                  />
                  {r}
                </label>
              ))}
            </div>
            <ErrorText>{roleError}</ErrorText>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => { setRoleEdit(null); }}>
                Cancel
              </Button>
              <Button
                type="button"
                disabled={syncRoles.isPending}
                onClick={() => {
                  setRoleError(null);
                  syncRoles.mutate(
                    { id: roleEdit.user.id, roles: roleEdit.roles },
                    {
                      onSuccess: () => { setRoleEdit(null); },
                      onError: (e) => {
                        setRoleError(e instanceof ApiError ? e.message : "Save failed.");
                      },
                    },
                  );
                }}
              >
                {syncRoles.isPending ? "Saving…" : "Save"}
              </Button>
            </div>
          </Card>
        </div>
      )}
    </div>
  );
}
