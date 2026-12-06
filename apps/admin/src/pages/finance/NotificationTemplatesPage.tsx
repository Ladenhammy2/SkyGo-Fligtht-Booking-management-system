import { useState, type SyntheticEvent } from "react";
import type { ColumnDef, SortingState } from "@tanstack/react-table";
import { DataTable, StatusBadge } from "@skygo/ui";
import { z } from "zod";
import { ApiError } from "@/api/client";
import { useNotificationTemplates, useSaveTemplate } from "@/api/hooks";
import type { NotificationTemplate } from "@/api/types";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";

const schema = z.object({
  key: z.string().min(1, "Key is required").max(60),
  channel: z.enum(["email", "sms"]),
  subject: z.string().max(200).optional(),
  body: z.string().min(1, "Body is required"),
});

interface Form {
  key: string;
  channel: "email" | "sms";
  subject: string;
  body: string;
  active: boolean;
}

export default function NotificationTemplatesPage() {
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);
  const [error, setError] = useState<string | null>(null);
  const [editing, setEditing] = useState<(Form & { id?: number }) | null>(null);

  const templates = useNotificationTemplates(page + 1);
  const save = useSaveTemplate();

  const columns: ColumnDef<NotificationTemplate>[] = [
    { accessorKey: "key", header: "Key" },
    { accessorKey: "channel", header: "Channel" },
    { accessorKey: "locale", header: "Locale" },
    {
      accessorKey: "subject",
      header: "Subject",
      cell: ({ row }) => (
        <span className="block max-w-xs truncate">
          {row.original.subject ?? "—"}
        </span>
      ),
    },
    {
      accessorKey: "company_id",
      header: "Scope",
      cell: ({ row }) => (row.original.company_id ? "Company" : "Global"),
    },
    {
      accessorKey: "active",
      header: "Active",
      cell: ({ row }) => (
        <StatusBadge status={row.original.active ? "active" : "inactive"} />
      ),
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) => (
        <div className="flex justify-end">
          <Button
            type="button"
            variant="ghost"
            onClick={() => { setEditing({
                id: row.original.id,
                key: row.original.key,
                channel: row.original.channel,
                subject: row.original.subject ?? "",
                body: row.original.body,
                active: row.original.active,
              }); }
            }
          >
            Edit
          </Button>
        </div>
      ),
    },
  ];

  const submit = (e: SyntheticEvent) => {
    e.preventDefault();
    if (!editing) return;
    const parsed = schema.safeParse({
      key: editing.key,
      channel: editing.channel,
      subject: editing.subject || undefined,
      body: editing.body,
    });
    if (!parsed.success) {
      setError(parsed.error.issues[0]?.message ?? "Invalid form.");
      return;
    }
    setError(null);
    save.mutate(
      { ...parsed.data, id: editing.id, active: editing.active },
      {
        onSuccess: () => { setEditing(null); },
        onError: (err) => { setError(err instanceof ApiError ? err.message : "Save failed."); },
      },
    );
  };

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between">
        <h1 className="text-2xl font-bold">Notification templates</h1>
        <Button
          type="button"
          onClick={() => { setEditing({
              key: "",
              channel: "email",
              subject: "",
              body: "",
              active: true,
            }); }
          }
        >
          New template
        </Button>
      </div>
      <ErrorText>{error}</ErrorText>
      <Card>
        <DataTable
          columns={columns}
          data={templates.data?.data ?? []}
          loading={templates.isPending}
          emptyTitle="No templates"
          emptyDescription="Notification templates appear here."
          serverSide={{
            sorting,
            onSortingChange: setSorting,
            pageCount: templates.data?.meta.last_page ?? 1,
            pageIndex: page,
            pageSize: 25,
            onPageChange: setPage,
            totalRows: templates.data?.meta.total,
          }}
        />
      </Card>
      {editing && (
        <Card>
          <form onSubmit={submit} className="space-y-3">
            <h2 className="text-lg font-bold">
              {editing.id ? "Edit" : "New"} template
            </h2>
            <div className="grid grid-cols-2 gap-3">
              <Field label="Key">
                <Input
                  value={editing.key}
                  onChange={(e) => { setEditing({ ...editing, key: e.target.value }); }
                  }
                  placeholder="booking_confirmed"
                />
              </Field>
              <Field label="Channel">
                <Select
                  value={editing.channel}
                  onChange={(e) => { setEditing({
                      ...editing,
                      channel: e.target.value as "email" | "sms",
                    }); }
                  }
                >
                  {[
                    { value: "email", label: "Email" },
                    { value: "sms", label: "SMS" },
                  ].map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                </Select>
              </Field>
            </div>
            <Field label="Subject (email only)">
              <Input
                value={editing.subject}
                onChange={(e) => { setEditing({ ...editing, subject: e.target.value }); }
                }
              />
            </Field>
            <Field label="Body — {{pnr}}, {{total}}, {{email}}, {{ref}} interpolate">
              <textarea
                className="w-full rounded-md border border-(--color-border) px-3 py-2 font-mono text-xs"
                rows={5}
                value={editing.body}
                onChange={(e) => { setEditing({ ...editing, body: e.target.value }); }
                }
              />
            </Field>
            <label className="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                checked={editing.active}
                onChange={(e) => { setEditing({ ...editing, active: e.target.checked }); }
                }
              />
              Active
            </label>
            <div className="flex gap-2">
              <Button type="submit" disabled={save.isPending}>
                {save.isPending ? "Saving…" : "Save"}
              </Button>
              <Button
                type="button"
                variant="ghost"
                onClick={() => { setEditing(null); }}
              >
                Cancel
              </Button>
            </div>
          </form>
        </Card>
      )}
    </div>
  );
}
