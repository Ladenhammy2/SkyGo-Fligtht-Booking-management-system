import { useMemo, useState } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import { DateTimeText, DataTable, EmptyState, StatusBadge } from "@skygo/ui";
import {
  useCmsContent,
  useCmsContents,
  useCreateCms,
  useDeleteCms,
  usePublishCms,
  useRevertCms,
  useUnpublishCms,
  useUpdateCms,
} from "@/api/hooks";
import type { CmsContent, CmsRevision } from "@/api/types";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";

const TYPES = ["banner", "offer", "faq", "page"] as const;
type CmsType = (typeof TYPES)[number];

interface FormState {
  id: number | null;
  type: CmsType;
  slug: string;
  title: string;
  payload: string;
  sort_order: string;
  publish_at: string;
  unpublish_at: string;
}

const EMPTY: FormState = {
  id: null, type: "banner", slug: "", title: "", payload: "{}", sort_order: "0",
  publish_at: "", unpublish_at: "",
};

export default function CmsPage() {
  const [type, setType] = useState<CmsType>("banner");
  const [editing, setEditing] = useState<FormState | null>(null);
  const [expandedId, setExpandedId] = useState<number | null>(null);
  const [error, setError] = useState("");

  const list = useCmsContents({ type, per_page: 50 });
  const detail = useCmsContent(expandedId);
  const create = useCreateCms();
  const update = useUpdateCms();
  const publish = usePublishCms();
  const unpublish = useUnpublishCms();
  const revert = useRevertCms();
  const del = useDeleteCms();

  const columns = useMemo<ColumnDef<CmsContent>[]>(
    () => [
      { accessorKey: "title", header: "Title" },
      { accessorKey: "slug", header: "Slug", cell: ({ row }) => <span className="font-mono text-xs">{row.original.slug ?? "—"}</span> },
      { accessorKey: "status", header: "Status", cell: ({ row }) => <StatusBadge status={row.original.status} /> },
      {
        id: "window",
        header: "Window",
        enableSorting: false,
        cell: ({ row }) => (
          <span className="text-xs text-(--color-text-muted)">
            {row.original.publish_at ? <DateTimeText value={row.original.publish_at} mode="datetime" /> : "now"}
            {" → "}
            {row.original.unpublish_at ? <DateTimeText value={row.original.unpublish_at} mode="datetime" /> : "∞"}
          </span>
        ),
      },
      { accessorKey: "sort_order", header: "Order" },
      { accessorKey: "revisions_count", header: "Revs", enableSorting: false },
      { accessorKey: "updated_at", header: "Updated", cell: ({ row }) => <DateTimeText value={row.original.updated_at} mode="date" /> },
      {
        id: "actions",
        header: "",
        enableSorting: false,
        cell: ({ row }) => (
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => { setExpandedId(expandedId === row.original.id ? null : row.original.id); }}>
              {expandedId === row.original.id ? "Close" : "Edit"}
            </Button>
            {row.original.status !== "published" ? (
              <Button variant="secondary" onClick={() => { publish.mutate({ id: row.original.id }); }}>
                Publish
              </Button>
            ) : (
              <Button variant="secondary" onClick={() => { unpublish.mutate(row.original.id); }}>
                Archive
              </Button>
            )}
          </div>
        ),
      },
    ],
    [expandedId, publish, unpublish],
  );

  const openEdit = (c: CmsContent) => {
    setError("");
    setEditing({
      id: c.id, type: c.type, slug: c.slug ?? "", title: c.title,
      payload: JSON.stringify(c.payload ?? {}, null, 2),
      sort_order: String(c.sort_order),
      publish_at: c.publish_at?.slice(0, 16) ?? "",
      unpublish_at: c.unpublish_at?.slice(0, 16) ?? "",
    });
  };

  const save = async () => {
    if (editing === null) return;
    setError("");
    let payload: Record<string, unknown>;
    try {
      payload = JSON.parse(editing.payload || "{}") as Record<string, unknown>;
    } catch {
      setError("Payload is not valid JSON.");
      return;
    }
    const body = {
      type: editing.type,
      slug: editing.slug === "" ? null : editing.slug,
      title: editing.title,
      payload,
      sort_order: Number(editing.sort_order) || 0,
    };
    try {
      if (editing.id === null) {
        await create.mutateAsync(body);
      } else {
        await update.mutateAsync({ id: editing.id, ...body });
      }
      setEditing(null);
      setExpandedId(null);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Save failed");
    }
  };

  const selected = detail.data;

  return (
    <div className="space-y-5">
      <Card
        title="Content"
        actions={
          <Button onClick={() => { setEditing({ ...EMPTY, type }); }}>New {type}</Button>
        }
      >
        <div className="mb-4 flex gap-1 border-b border-(--color-border)">
          {TYPES.map((t) => (
            <button
              key={t}
              onClick={() => { setType(t); setExpandedId(null); }}
              className={`px-4 py-2 text-sm font-medium capitalize ${
                type === t
                  ? "border-b-2 border-(--color-admin-accent) text-(--color-admin-accent)"
                  : "text-(--color-text-muted) hover:text-(--color-text)"
              }`}
            >
              {t}s
            </button>
          ))}
        </div>

        {list.isPending ? (
          <p className="py-8 text-center text-sm text-(--color-text-muted)">Loading…</p>
        ) : (list.data?.data ?? []).length === 0 ? (
          <EmptyState title={`No ${type}s yet`} description="Create one to publish it on the site." />
        ) : (
          <>
            <DataTable columns={columns} data={list.data?.data ?? []} />
            {selected !== undefined && expandedId !== null && (
              <Editor
                key={selected.id}
                content={selected}
                editing={editing}
                setEditing={setEditing}
                onEdit={() => { openEdit(selected); }}
                onSave={() => void save()}
                onDelete={() => { void del.mutateAsync(selected.id).then(() => { setExpandedId(null); }); }}
                onSchedule={(pubAt, unpubAt) => { publish.mutate({ id: selected.id, publish_at: pubAt || undefined, unpublish_at: unpubAt || undefined }); }}
                onRevert={(rev) => { revert.mutate({ id: selected.id, revision: rev }); }}
                error={error}
                busy={create.isPending || update.isPending}
              />
            )}
          </>
        )}
      </Card>
    </div>
  );
}

function Editor({ content, editing, setEditing, onEdit, onSave, onDelete, onSchedule, onRevert, error, busy }: {
  content: CmsContent;
  editing: FormState | null;
  setEditing: (f: FormState | null) => void;
  onEdit: () => void;
  onSave: () => void;
  onDelete: () => void;
  onSchedule: (pubAt: string, unpubAt: string) => void;
  onRevert: (rev: number) => void;
  error: string;
  busy: boolean;
}) {
  const [pubAt, setPubAt] = useState(content.publish_at?.slice(0, 16) ?? "");
  const [unpubAt, setUnpubAt] = useState(content.unpublish_at?.slice(0, 16) ?? "");
  const active = editing !== null && editing.id === content.id;

  return (
    <div className="mt-4 rounded-(--radius-lg) border border-(--color-border) p-4">
      {!active ? (
        <div className="flex items-center justify-between">
          <div>
            <p className="text-sm font-medium">{content.title}</p>
            <p className="text-xs text-(--color-text-muted)">
              {content.type} · rev {content.revisions?.[0]?.revision ?? "—"} ·{" "}
              <StatusBadge status={content.status} />
            </p>
          </div>
          <div className="flex gap-2">
            <Button variant="secondary" onClick={onEdit}>Edit fields</Button>
            <Button variant="secondary" onClick={onDelete}>Delete</Button>
          </div>
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
          <Field label="Title"><Input value={editing.title} onChange={(e) => { setEditing({ ...editing, title: e.target.value }); }} /></Field>
          <Field label="Slug (pages)"><Input value={editing.slug} onChange={(e) => { setEditing({ ...editing, slug: e.target.value }); }} placeholder="lowercase-slug" /></Field>
          <Field label="Type">
            <Select value={editing.type} onChange={(e) => { setEditing({ ...editing, type: e.target.value as CmsType }); }}>
              {TYPES.map((t) => <option key={t} value={t}>{t}</option>)}
            </Select>
          </Field>
          <Field label="Sort order"><Input type="number" value={editing.sort_order} onChange={(e) => { setEditing({ ...editing, sort_order: e.target.value }); }} /></Field>
          <div className="md:col-span-2">
            <Field label="Payload (JSON — banner: image_media_id/cta_label/cta_url, faq: body, page: body)">
              <textarea
                className="w-full rounded-(--radius-md) border border-(--color-border) bg-(--color-app-bg) p-2 font-mono text-xs"
                rows={6}
                value={editing.payload}
                onChange={(e) => { setEditing({ ...editing, payload: e.target.value }); }}
              />
            </Field>
          </div>
          <div className="flex items-end gap-2 md:col-span-2">
            <Button onClick={onSave} disabled={busy}>{busy ? "Saving…" : "Save"}</Button>
            <Button variant="secondary" onClick={() => { setEditing(null); }}>Cancel</Button>
            {error !== "" && <ErrorText>{error}</ErrorText>}
          </div>
        </div>
      )}

      <div className="mt-4 flex flex-wrap items-end gap-3 border-t border-(--color-border) pt-3">
        <Field label="Publish at (UTC)"><Input type="datetime-local" value={pubAt} onChange={(e) => { setPubAt(e.target.value); }} /></Field>
        <Field label="Unpublish at (UTC)"><Input type="datetime-local" value={unpubAt} onChange={(e) => { setUnpubAt(e.target.value); }} /></Field>
        <Button variant="secondary" onClick={() => { onSchedule(pubAt, unpubAt); }}>
          {content.status === "published" ? "Reschedule" : "Publish / Schedule"}
        </Button>
      </div>

      {(content.revisions ?? []).length > 0 && (
        <div className="mt-4">
          <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-(--color-text-muted)">Revision history</p>
          <DataTable
            columns={[
              {
                accessorKey: "revision",
                header: "Rev",
                cell: ({ row }) => <span className="font-mono">#{row.original.revision}</span>,
              },
              { accessorKey: "title", header: "Title" },
              { accessorKey: "status", header: "Status" },
              {
                id: "by",
                header: "By",
                cell: ({ row }) => row.original.user?.name ?? "—",
              },
              {
                accessorKey: "created_at",
                header: "At",
                cell: ({ row }) => <DateTimeText value={row.original.created_at} mode="datetime" />,
              },
              {
                id: "actions",
                header: "",
                cell: ({ row }) => (
                  <div className="text-right">
                    <button
                      className="text-(--color-admin-accent) hover:underline"
                      onClick={() => { onRevert(row.original.revision); }}
                    >
                      revert
                    </button>
                  </div>
                ),
              },
            ] satisfies ColumnDef<CmsRevision>[]}
            data={content.revisions ?? []}
            emptyTitle="No revisions"
            emptyDescription="Saved versions appear here."
          />
        </div>
      )}
    </div>
  );
}
