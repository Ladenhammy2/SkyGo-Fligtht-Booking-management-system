import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { ColumnDef } from "@tanstack/react-table";
import { DataTable, StatusBadge, EmptyState } from "@skygo/ui";
import { useState, type SyntheticEvent } from "react";
import { Link, useNavigate } from "react-router-dom";
import { api } from "@/api/client";
import { useActivateTemplate, useCloneTemplate, useDeleteResource, useResourceList } from "@/api/hooks";
import type { AircraftType, Paginated, SeatMapTemplate } from "@/api/types";
import { Button, Input } from "@/components/ui";

export default function SeatMapsPage() {
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [search, setSearch] = useState("");
  const [showNew, setShowNew] = useState(false);
  const [newName, setNewName] = useState("");
  const [newTypeId, setNewTypeId] = useState<number | "">("");
  const [cloneFromId, setCloneFromId] = useState<number | "">("");

  const { data } = useResourceList<SeatMapTemplate>("/admin/seat-map-templates", {
    per_page: 100,
    search: search || undefined,
  });
  const { data: types } = useQuery({
    queryKey: ["/admin/aircraft-types", "all"],
    queryFn: () => api.get<Paginated<AircraftType>>("/admin/aircraft-types", { per_page: 100 }),
  });

  const clone = useCloneTemplate();
  const activate = useActivateTemplate();
  const del = useDeleteResource("/admin/seat-map-templates");

  const create = useMutation({
    mutationFn: (body: { aircraft_type_id: number; name: string }) =>
      api.post<SeatMapTemplate>("/admin/seat-map-templates", body),
    onSuccess: (tpl) => {
      void qc.invalidateQueries({ queryKey: ["/admin/seat-map-templates"] });
      void navigate(`/fleet/seat-maps/${String(tpl.id)}`);
    },
  });

  const cloneInto = useMutation({
    mutationFn: (id: number) =>
      api.post<SeatMapTemplate>(`/admin/seat-map-templates/${String(id)}/clone`, {}),
    onSuccess: (tpl) => {
      void qc.invalidateQueries({ queryKey: ["/admin/seat-map-templates"] });
      void navigate(`/fleet/seat-maps/${String(tpl.id)}`);
    },
  });

  const columns: ColumnDef<SeatMapTemplate>[] = [
    {
      accessorKey: "name",
      header: "Template",
      cell: ({ row }) => (
        <Link
          to={`/fleet/seat-maps/${String(row.original.id)}`}
          className="font-medium text-(--color-admin-accent) hover:underline"
        >
          {row.original.name}
        </Link>
      ),
    },
    {
      accessorKey: "aircraft_type",
      header: "Aircraft type",
      cell: ({ row }) => row.original.aircraft_type
        ? `${row.original.aircraft_type.iata_code} — ${row.original.aircraft_type.name}`
        : "—",
    },
    { accessorKey: "version", header: "v", cell: ({ row }) => `v${String(row.original.version)}` },
    { accessorKey: "seat_count", header: "Seats", cell: ({ row }) => row.original.seat_count ?? 0 },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      accessorKey: "in_use",
      header: "In use",
      cell: ({ row }) => (row.original.in_use ? "Yes" : "—"),
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) => {
        const t = row.original;
        return (
          <div className="flex justify-end gap-1.5 text-xs">
            <Link
              to={`/fleet/seat-maps/${String(t.id)}`}
              className="rounded border border-slate-200 px-2 py-1 text-slate-600 hover:bg-slate-50"
            >
              Design
            </Link>
            <button
              type="button"
              onClick={() => { clone.mutate(t.id); }}
              className="rounded border border-slate-200 px-2 py-1 text-slate-600 hover:bg-slate-50"
            >
              Clone
            </button>
            {t.status === "draft" ? (
              <button
                type="button"
                onClick={() => { activate.mutate(t.id); }}
                className="rounded border border-emerald-200 px-2 py-1 text-emerald-700 hover:bg-emerald-50"
              >
                Activate
              </button>
            ) : null}
            {!t.in_use ? (
              <button
                type="button"
                onClick={() => {
                  if (window.confirm(`Delete ${t.name}?`)) del.mutate(t.id);
                }}
                className="rounded border border-red-200 px-2 py-1 text-red-600 hover:bg-red-50"
              >
                Delete
              </button>
            ) : null}
          </div>
        );
      },
    },
  ];

  const rows = data?.data ?? [];

  return (
    <div className="space-y-4">
      <div className="flex items-center justify-between gap-3">
        <Input
          placeholder="Search templates…"
          value={search}
          onChange={(e) => { setSearch(e.target.value); }}
          className="max-w-xs"
        />
        <Button type="button" onClick={() => { setShowNew((v) => !v); }}>
          {showNew ? "Cancel" : "New template"}
        </Button>
      </div>

      {showNew ? (
        <div className="rounded-(--radius-lg) bg-white p-4 shadow-sm ring-1 ring-slate-200">
          <div className="grid gap-3 sm:grid-cols-4">
            <select
              value={newTypeId}
              onChange={(e) => { setNewTypeId(e.target.value === "" ? "" : Number(e.target.value)); }}
              className="h-9 rounded-md border border-slate-300 bg-white px-2 text-sm"
            >
              <option value="">Aircraft type…</option>
              {(types?.data ?? []).map((t) => (
                <option key={t.id} value={t.id}>
                  {t.iata_code} — {t.name}
                </option>
              ))}
            </select>
            <select
              value={cloneFromId}
              onChange={(e) => { setCloneFromId(e.target.value === "" ? "" : Number(e.target.value)); }}
              className="h-9 rounded-md border border-slate-300 bg-white px-2 text-sm"
            >
              <option value="">Start empty</option>
              {rows.map((t) => (
                <option key={t.id} value={t.id}>
                  Clone {t.name} v{String(t.version)}
                </option>
              ))}
            </select>
            <Input
              placeholder="Template name"
              value={newName}
              onChange={(e) => { setNewName(e.target.value); }}
            />
            <Button
              type="button"
              disabled={create.isPending || cloneInto.isPending}
              onClick={(e: SyntheticEvent) => {
                e.preventDefault();
                if (cloneFromId !== "") {
                  cloneInto.mutate(cloneFromId);
                } else if (newTypeId !== "" && newName.trim() !== "") {
                  create.mutate({ aircraft_type_id: newTypeId, name: newName.trim() });
                }
              }}
            >
              {create.isPending || cloneInto.isPending ? "Creating…" : "Create & design"}
            </Button>
          </div>
          {create.isError || cloneInto.isError ? (
            <p className="mt-2 text-sm text-red-600">
              {(create.error ?? cloneInto.error)?.message ?? "Failed to create template."}
            </p>
          ) : null}
        </div>
      ) : null}

      <div className="rounded-(--radius-lg) bg-white shadow-sm ring-1 ring-slate-200">
        {rows.length === 0 && !data ? (
          <EmptyState title="Loading…" />
        ) : (
          <DataTable
            columns={columns}
            data={rows}
            emptyTitle="No seat map templates"
            emptyDescription="Create a template, then design its cabin layout in the seat-map designer."
          />
        )}
      </div>
    </div>
  );
}
