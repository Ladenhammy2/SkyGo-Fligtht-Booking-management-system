import { useEffect, useMemo, useState } from "react";
import { PageHeader } from "@skygo/ui";
import { ApiError } from "@/api/client";
import { usePermissions, useRoles, useUpdateRolePermissions } from "@/api/hooks";
import type { Role } from "@/api/types";
import { useAuth } from "@/stores/auth";
import { Button, Card, ErrorText } from "@/components/ui";

export default function RolesPage() {
  const { hasPermission } = useAuth();
  const roles = useRoles();
  const permissions = usePermissions();
  const update = useUpdateRolePermissions();

  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [checked, setChecked] = useState<Set<string>>(new Set());
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);

  const selected: Role | undefined = useMemo(
    () => roles.data?.find((r) => r.id === selectedId) ?? roles.data?.[0],
    [roles.data, selectedId],
  );

  useEffect(() => {
    setChecked(new Set(selected?.permissions ?? []));
    setSaved(false);
  }, [selected]);

  const canManage = hasPermission("roles.manage");
  const immutable = selected?.name === "super-admin";

  const toggle = (name: string) => {
    setChecked((prev) => {
      const next = new Set(prev);
      if (next.has(name)) next.delete(name);
      else next.add(name);
      return next;
    });
    setSaved(false);
  };

  const save = async () => {
    if (!selected) return;
    setError(null);
    try {
      await update.mutateAsync({ id: selected.id, permissions: [...checked] });
      setSaved(true);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Save failed.");
    }
  };

  return (
    <div>
      <PageHeader title="Roles & Permissions" breadcrumbs={[{ label: "Administration" }, { label: "Roles" }]} />

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-4">
        <Card title="Roles">
          <ul className="divide-y divide-[--color-border]">
            {(roles.data ?? []).map((role) => (
              <li key={role.id}>
                <button
                  type="button"
                  onClick={() => {
                    setSelectedId(role.id);
                  }}
                  className={`flex w-full items-center justify-between rounded-[--radius-md] px-2 py-2 text-left text-sm ${
                    selected?.id === role.id ? "bg-[--color-navy-50] font-medium" : "hover:bg-[--color-app-bg]"
                  }`}
                >
                  <span>{role.name}</span>
                  <span className="text-xs text-[--color-text-muted]">{role.users_count ?? 0} users</span>
                </button>
              </li>
            ))}
          </ul>
        </Card>

        <div className="lg:col-span-3">
          <Card
            title={selected ? `Permissions — ${selected.name}` : "Permissions"}
            actions={
              canManage && !immutable ? (
                <Button onClick={() => void save()} disabled={update.isPending}>
                  {update.isPending ? "Saving…" : "Save changes"}
                </Button>
              ) : undefined
            }
          >
            {immutable && (
              <p className="mb-3 text-sm text-[--color-text-muted]">
                The super-admin role bypasses all permission checks and cannot be edited.
              </p>
            )}
            {saved && <p className="mb-3 text-sm text-[--color-success]">Permissions saved.</p>}
            <ErrorText>{error}</ErrorText>

            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
              {Object.entries(permissions.data ?? {}).map(([group, names]) => (
                <fieldset key={group} className="rounded-[--radius-md] border border-[--color-border] p-3">
                  <legend className="px-1 text-xs font-semibold uppercase tracking-wide text-[--color-text-muted]">
                    {group}
                  </legend>
                  <ul className="space-y-1">
                    {names.map((name) => (
                      <li key={name}>
                        <label className="flex items-center gap-2 text-sm">
                          <input
                            type="checkbox"
                            checked={checked.has(name)}
                            onChange={() => {
                              toggle(name);
                            }}
                            disabled={!canManage || immutable}
                          />
                          <span className="font-mono text-xs">{name}</span>
                        </label>
                      </li>
                    ))}
                  </ul>
                </fieldset>
              ))}
            </div>
          </Card>
        </div>
      </div>
    </div>
  );
}
