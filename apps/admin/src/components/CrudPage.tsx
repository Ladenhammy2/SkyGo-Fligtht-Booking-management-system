import { useMemo, useState, type ReactNode, type SyntheticEvent } from "react";
import type { ColumnDef, SortingState, Updater } from "@tanstack/react-table";
import { DataTable } from "@skygo/ui";
import { Pencil, Plus, Trash2, X } from "lucide-react";
import { Controller, useForm } from "react-hook-form";
import type { ZodType } from "zod";
import { ApiError } from "@/api/client";
import {
  useCreateResource,
  useDeleteResource,
  useResourceList,
  useUpdateResource,
} from "@/api/hooks";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";
import { MediaField } from "@/components/MediaField";
import { SearchSelect, type SearchPick } from "@/components/SearchSelect";
import { cn } from "@/lib/utils";

export interface CrudField {
  name: string;
  label: string;
  type: "text" | "number" | "textarea" | "checkbox" | "select" | "datetime" | "search" | "media";
  required?: boolean;
  options?: { value: string; label: string }[];
  /** search-type only: list endpoint + row→label mappers. */
  endpoint?: string;
  getLabel?: (row: never) => string;
  getHint?: (row: never) => string | undefined;
  endpointIsAutocomplete?: boolean;
  placeholder?: string;
  half?: boolean;
}

export interface CrudConfig<T extends { id: number }> {
  /** Admin API path, e.g. "/admin/countries". */
  resource: string;
  columns: ColumnDef<T>[];
  fields: CrudField[];
  /** Default values for the create form. */
  empty: Record<string, unknown>;
  schema: ZodType;
  /** Row → form values for edit. Defaults to the row itself. */
  toForm?: (row: T) => Record<string, unknown>;
  /** Validated form → API payload. */
  toPayload?: (values: Record<string, unknown>) => Record<string, unknown>;
  canDelete?: boolean;
  searchPlaceholder?: string;
  extraFilters?: ReactNode;
}

const toLocalDateTime = (iso: string | null | undefined): string =>
  iso ? iso.slice(0, 16) : "";

const toApiDateTime = (local: string): string =>
  local.length === 16 ? `${local.replace("T", " ")}:00` : local;

function defaultPayload(values: Record<string, unknown>): Record<string, unknown> {
  const out: Record<string, unknown> = {};
  for (const [key, value] of Object.entries(values)) {
    if (value && typeof value === "object" && "id" in value) {
      out[key.endsWith("_id") ? key : `${key}_id`] = (value as SearchPick).id;
    } else if (typeof value === "string" && /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(value)) {
      out[key] = toApiDateTime(value);
    } else {
      out[key] = value;
    }
  }
  return out;
}

export function CrudPage<T extends { id: number }>({
  title,
  config,
}: {
  title: string;
  config: CrudConfig<T>;
}) {
  const [params, setParams] = useState<Record<string, string | number | boolean | undefined>>({
    page: 1,
    per_page: 20,
  });
  const [search, setSearch] = useState("");
  const [sorting, setSorting] = useState<SortingState>([]);
  const [editing, setEditing] = useState<T | null>(null);
  const [open, setOpen] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const list = useResourceList<T>(config.resource, {
    ...params,
    search: search || undefined,
    sort: sorting[0] ? (sorting[0].desc ? `-${sorting[0].id}` : sorting[0].id) : undefined,
  });
  const create = useCreateResource<T>(config.resource);
  const update = useUpdateResource<T>(config.resource);
  const remove = useDeleteResource(config.resource);

  const form = useForm({ defaultValues: config.empty });

  const openCreate = () => {
    form.reset(config.empty);
    setEditing(null);
    setError(null);
    setOpen(true);
  };

  const openEdit = (row: T) => {
    form.reset(config.toForm ? config.toForm(row) : (row));
    setEditing(row);
    setError(null);
    setOpen(true);
  };

  const onSubmit = async (e: SyntheticEvent) => {
    e.preventDefault();
    setError(null);
    const values = form.getValues();
    const parsed = config.schema.safeParse(values);
    if (!parsed.success) {
      parsed.error.issues.forEach((issue) => {
        form.setError(String(issue.path[0] ?? "root"), { message: issue.message });
      });
      return;
    }
    const payload = (config.toPayload ?? defaultPayload)(parsed.data as Record<string, unknown>);
    // Empty string → null (optional fields left blank must clear, not send "").
    for (const key of Object.keys(payload)) {
      if (payload[key] === "") payload[key] = null;
    }
    try {
      if (editing) {
        await update.mutateAsync({ id: editing.id, ...payload });
      } else {
        await create.mutateAsync(payload);
      }
      setOpen(false);
    } catch (err) {
      if (err instanceof ApiError) {
        const unmapped: string[] = [];
        if (err.fields) {
          const fieldNames = config.fields.map((f) => f.name);
          Object.entries(err.fields).forEach(([name, messages]) => {
            // Server keys like `origin_airport_id` don't match form field
            // `origin` — match exact, `name`-prefixed `_id` keys, else
            // collect for the banner so the reason is never invisible.
            const match = fieldNames.find(
              (f) => f === name || name.startsWith(`${f}_`),
            );
            if (match !== undefined) {
              form.setError(match, { message: messages[0] });
            } else {
              unmapped.push(`${name}: ${messages[0] ?? "invalid"}`);
            }
          });
        }
        setError(unmapped.length > 0 ? `${err.message} — ${unmapped.join(" · ")}` : err.message);
      } else {
        setError("Save failed.");
      }
    }
  };

  const onDelete = async () => {
    if (!editing) return;
    setError(null);
    try {
      await remove.mutateAsync(editing.id);
      setOpen(false);
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Delete failed.");
    }
  };

  const columns = useMemo<ColumnDef<T>[]>(
    () => [
      ...config.columns,
      {
        id: "crud_actions",
        header: "",
        enableSorting: false,
        cell: ({ row }) => (
          <Button variant="ghost" className="px-2 py-1" onClick={() => { openEdit(row.original); }}>
            <Pencil className="h-3.5 w-3.5" aria-hidden />
            Edit
          </Button>
        ),
      } satisfies ColumnDef<T>,
    ],
    [config.columns],
  );

  const meta = list.data?.meta;
  const busy = create.isPending || update.isPending;

  return (
    <>
      <Card
        title={title}
        actions={
          <div className="flex items-center gap-2">
            <Input
              placeholder={config.searchPlaceholder ?? "Search…"}
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setParams((p) => ({ ...p, page: 1 }));
              }}
              className="w-48"
            />
            {config.extraFilters}
            <Button onClick={openCreate}>
              <Plus className="h-4 w-4" aria-hidden />
              New
            </Button>
          </div>
        }
      >
        <DataTable
          columns={columns}
          data={list.data?.data ?? []}
          loading={list.isLoading}
          emptyTitle={`No ${title.toLowerCase()} yet`}
          emptyDescription="Create the first record to get started."
          serverSide={{
            sorting,
            onSortingChange: (updater: Updater<SortingState>) => {
              setSorting((s) => (typeof updater === "function" ? updater(s) : updater));
            },
            pageCount: meta?.last_page ?? 1,
            pageIndex: (meta?.current_page ?? 1) - 1,
            pageSize: meta?.per_page ?? 20,
            onPageChange: (index, size) => {
              setParams((p) => ({ ...p, page: index + 1, per_page: size }));
            },
            totalRows: meta?.total,
          }}
        />
      </Card>

      {/* Drawer form */}
      {open && (
        <div className="fixed inset-0 z-40">
          <div
            className="absolute inset-0 bg-black/30"
            onClick={() => {
              setOpen(false);
            }}
          />
          <div className="absolute right-0 top-0 flex h-full w-full max-w-md flex-col bg-(--color-surface) shadow-xl">
            <div className="flex items-center justify-between border-b border-(--color-border) px-5 py-4">
              <h2 className="text-sm font-semibold text-(--color-text)">
                {editing ? `Edit ${title.replace(/s$/, "")}` : `New ${title.replace(/s$/, "")}`}
              </h2>
              <button
                type="button"
                aria-label="Close"
                onClick={() => {
                  setOpen(false);
                }}
                className="text-(--color-text-muted) hover:text-(--color-text)"
              >
                <X className="h-4 w-4" />
              </button>
            </div>

            <form
              onSubmit={(e) => {
                void onSubmit(e);
              }}
              className="flex flex-1 flex-col overflow-hidden"
            >
              <div className="grid flex-1 grid-cols-2 gap-4 overflow-y-auto p-5">
                {config.fields.map((field) => (
                  <div key={field.name} className={cn(field.half ? "" : "col-span-2")}>
                    <Field label={field.label} error={form.formState.errors[field.name]?.message?.toString()}>
                      {field.type === "select" ? (
                        <Select {...form.register(field.name)} required={field.required}>
                          <option value="">—</option>
                          {field.options?.map((o) => (
                            <option key={o.value} value={o.value}>
                              {o.label}
                            </option>
                          ))}
                        </Select>
                      ) : field.type === "textarea" ? (
                        <textarea
                          {...form.register(field.name)}
                          rows={3}
                          placeholder={field.placeholder}
                          className="w-full rounded-(--radius-md) border border-(--color-border) bg-(--color-surface) px-3 py-2 text-sm text-(--color-text) focus:border-(--color-brand) focus:outline-none focus:ring-1 focus:ring-(--color-brand)"
                        />
                      ) : field.type === "checkbox" ? (
                        <Controller
                          control={form.control}
                          name={field.name}
                          render={({ field: f }) => (
                            <input
                              type="checkbox"
                              checked={Boolean(f.value)}
                              onChange={(e) => {
                                f.onChange(e.target.checked);
                              }}
                              className="h-4 w-4 rounded accent-(--color-admin-accent)"
                            />
                          )}
                        />
                      ) : field.type === "search" && field.endpoint ? (
                        <Controller
                          control={form.control}
                          name={field.name}
                          render={({ field: f }) => (
                            <SearchSelect
                              endpoint={field.endpoint ?? ""}
                              endpointIsAutocomplete={field.endpointIsAutocomplete}
                              value={(f.value as SearchPick | null) ?? null}
                              onChange={f.onChange}
                              getLabel={field.getLabel ?? (() => "")}
                              getHint={field.getHint}
                              placeholder={field.placeholder}
                            />
                          )}
                        />
                      ) : field.type === "media" ? (
                        <Controller
                          control={form.control}
                          name={field.name}
                          render={({ field: f }) => (
                            <MediaField
                              value={(f.value as { id: number; url: string } | null) ?? null}
                              onChange={f.onChange}
                            />
                          )}
                        />
                      ) : field.type === "datetime" ? (
                        <Controller
                          control={form.control}
                          name={field.name}
                          render={({ field: f }) => (
                            <Input
                              type="datetime-local"
                              value={toLocalDateTime(typeof f.value === "string" ? f.value : null)}
                              onChange={(e) => {
                                f.onChange(e.target.value);
                              }}
                            />
                          )}
                        />
                      ) : (
                        <Input
                          type={field.type === "number" ? "number" : "text"}
                          step={field.type === "number" ? "any" : undefined}
                          {...form.register(field.name)}
                          required={field.required}
                          placeholder={field.placeholder}
                        />
                      )}
                    </Field>
                  </div>
                ))}
              </div>

              <div className="border-t border-(--color-border) p-5">
                <ErrorText>{error}</ErrorText>
                <div className="mt-3 flex items-center gap-2">
                  <Button type="submit" disabled={busy}>
                    {busy ? "Saving…" : editing ? "Save changes" : "Create"}
                  </Button>
                  <Button
                    variant="secondary"
                    onClick={() => {
                      setOpen(false);
                    }}
                  >
                    Cancel
                  </Button>
                  {editing && config.canDelete !== false && (
                    <Button
                      variant="danger"
                      className="ml-auto"
                      disabled={remove.isPending}
                      onClick={() => {
                        void onDelete();
                      }}
                    >
                      <Trash2 className="h-4 w-4" aria-hidden />
                      Delete
                    </Button>
                  )}
                </div>
              </div>
            </form>
          </div>
        </div>
      )}
    </>
  );
}
