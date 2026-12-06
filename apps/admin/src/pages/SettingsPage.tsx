import { useState } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import { DataTable, EmptyState } from "@skygo/ui";
import { usePutSetting, useSettings } from "@/api/hooks";
import type { SettingRow } from "@/api/types";
import { useAuth } from "@/stores/auth";
import { Button, Card, ErrorText, Field, Input } from "@/components/ui";

const SUGGESTED = [
  "locale.default", "currency.default", "currency.precision",
  "timezone.default", "date_format", "checkin.window_hours",
  "disruption.delay_threshold_min",
];

export default function SettingsPage() {
  const { hasPermission } = useAuth();
  const canManage = hasPermission("settings.manage");
  const settings = useSettings();
  const put = usePutSetting();

  const [key, setKey] = useState("");
  const [value, setValue] = useState("");
  const [isGlobal, setIsGlobal] = useState(false);
  const [error, setError] = useState("");
  const [editing, setEditing] = useState<number | null>(null);
  const [editValue, setEditValue] = useState("");

  const save = async () => {
    setError("");
    let parsed: unknown = value;
    try {
      parsed = JSON.parse(value) as unknown;
    } catch { /* plain string values are fine */ }
    try {
      await put.mutateAsync({ key: key.trim(), value: parsed, global: isGlobal });
      setKey("");
      setValue("");
    } catch (e) {
      setError(e instanceof Error ? e.message : "Save failed");
    }
  };

  const saveEdit = async (row: SettingRow) => {
    let parsed: unknown = editValue;
    try {
      parsed = JSON.parse(editValue) as unknown;
    } catch { /* plain string */ }
    await put.mutateAsync({ key: row.key, value: parsed, global: row.company_id === null });
    setEditing(null);
  };

  const columns: ColumnDef<SettingRow>[] = [
    { accessorKey: "key", header: "Key", cell: ({ row }) => <span className="font-mono text-xs">{row.original.key}</span> },
    {
      accessorKey: "scope",
      header: "Scope",
      cell: ({ row }) =>
        row.original.company_id === null
          ? <span className="text-xs font-medium">global</span>
          : <span className="font-mono text-xs text-(--color-text-muted)">co #{row.original.company_id}</span>,
    },
    {
      accessorKey: "value",
      header: "Value",
      cell: ({ row }) =>
        editing === row.original.id ? (
          <div className="flex items-center gap-2">
            <Input value={editValue} onChange={(e) => { setEditValue(e.target.value); }} className="bg-(--color-app-bg) font-mono text-xs" />
            <Button variant="secondary" onClick={() => void saveEdit(row.original)}>Save</Button>
          </div>
        ) : (
          <span className="font-mono text-xs">{JSON.stringify(row.original.value)}</span>
        ),
    },
    {
      id: "actions",
      header: "",
      enableSorting: false,
      cell: ({ row }) =>
        canManage && editing !== row.original.id ? (
          <div className="text-right">
            <Button variant="secondary" onClick={() => { setEditing(row.original.id); setEditValue(JSON.stringify(row.original.value)); }}>
              Edit
            </Button>
          </div>
        ) : null,
    },
  ];

  return (
    <div className="space-y-5">
      {canManage && (
        <Card title="Set a value">
          <div className="grid grid-cols-1 gap-3 md:grid-cols-4">
            <Field label="Key">
              <>
                <Input list="setting-keys" value={key} onChange={(e) => { setKey(e.target.value); }} placeholder="locale.default" />
                <datalist id="setting-keys">
                  {SUGGESTED.map((k) => <option key={k} value={k} />)}
                </datalist>
              </>
            </Field>
            <Field label="Value (JSON or plain)"><Input value={value} onChange={(e) => { setValue(e.target.value); }} placeholder='"en" | 2 | true' /></Field>
            <Field label="Scope">
              <label className="flex h-9 items-center gap-2 text-sm">
                <input type="checkbox" checked={isGlobal} onChange={(e) => { setIsGlobal(e.target.checked); }} />
                Global (all companies)
              </label>
            </Field>
            <div className="flex items-end gap-2">
              <Button onClick={() => void save()} disabled={put.isPending || key.trim() === ""}>
                {put.isPending ? "Saving…" : "Save"}
              </Button>
              {error !== "" && <ErrorText>{error}</ErrorText>}
            </div>
          </div>
        </Card>
      )}

      <Card title="Current values">
        {settings.isPending ? (
          <p className="py-8 text-center text-sm text-(--color-text-muted)">Loading…</p>
        ) : (settings.data ?? []).length === 0 ? (
          <EmptyState title="No settings" description="Defaults are code-side; overrides appear here." />
        ) : (
          <DataTable columns={columns} data={settings.data ?? []} />
        )}
      </Card>
    </div>
  );
}
