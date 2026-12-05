import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { SeatMap, StatusBadge, type SeatMapCell } from "@skygo/ui";
import { useEffect, useMemo, useState, type SyntheticEvent } from "react";
import { Link, useNavigate, useParams } from "react-router-dom";
import { api, ApiError } from "@/api/client";
import { useActivateTemplate, useSaveTemplateSeats } from "@/api/hooks";
import type { SeatMapSeat, SeatMapTemplate } from "@/api/types";
import { Button, Input } from "@/components/ui";

const CABINS = ["first", "business", "premium_economy", "economy"] as const;
const SEAT_TYPES = ["regular", "preferred", "extra_legroom", "premium_twin", "premium"] as const;
const BLOCK_LABELS = ["LAV", "GLY", "EXT", "GAL", "STW", "CRW", "BULK", "BAR", "WARD"] as const;

type Cell = Omit<SeatMapSeat, "id"> & { id?: number };

const key = (c: Pick<Cell, "row_number" | "column_index">) =>
  `${String(c.row_number)}:${String(c.column_index)}`;

export default function SeatMapDesignerPage() {
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const qc = useQueryClient();

  const { data: template } = useQuery({
    queryKey: ["/admin/seat-map-templates", id],
    queryFn: () => api.get<SeatMapTemplate>(`/admin/seat-map-templates/${id ?? ""}`),
    enabled: id !== undefined,
  });

  const [cells, setCells] = useState<Cell[]>([]);
  const [selectedKey, setSelectedKey] = useState<string | null>(null);
  const [dirty, setDirty] = useState(false);
  const [errors, setErrors] = useState<string[]>([]);
  const [preview, setPreview] = useState(false);
  const [newRowLetters, setNewRowLetters] = useState("ABCDEF");
  const [newRowAisle, setNewRowAisle] = useState(3);
  const [newRowCabin, setNewRowCabin] = useState<string>("economy");

  const editable = template?.status === "draft" && !template.in_use;

  useEffect(() => {
    if (template?.seats) {
      setCells(template.seats.map((s) => ({ ...s })));
      setDirty(false);
      setErrors([]);
      setSelectedKey(null);
    }
  }, [template?.id, template?.updated_at, template?.seats]);

  const save = useSaveTemplateSeats(template?.id);
  const activate = useActivateTemplate();
  const clone = useMutation({
    mutationFn: () =>
      api.post<SeatMapTemplate>(`/admin/seat-map-templates/${id ?? ""}/clone`, {}),
    onSuccess: (tpl) => {
      void qc.invalidateQueries({ queryKey: ["/admin/seat-map-templates"] });
      void navigate(`/fleet/seat-maps/${String(tpl.id)}`);
    },
  });

  const selected = useMemo(
    () => cells.find((c) => key(c) === selectedKey) ?? null,
    [cells, selectedKey],
  );

  const maxRow = useMemo(
    () => cells.reduce((m, c) => Math.max(m, c.row_number), 0),
    [cells],
  );

  const patchCell = (patch: Partial<Cell>) => {
    if (!editable) return;
    setCells((prev) =>
      prev.map((c) => {
        if (key(c) !== selectedKey) return c;
        const next = { ...c, ...patch };
        // keep invariants tidy client-side; server still validates
        if (next.kind !== "seat") {
          next.seat_letter = null;
          next.cabin = null;
          next.seat_type = null;
          next.is_exit = false;
          next.is_accessible = false;
          next.is_bassinet = false;
          next.is_unavailable = false;
          next.seat_number = null;
        } else {
          next.block_label = null;
        }
        next.seat_number = next.kind === "seat" && next.seat_letter
          ? `${String(next.row_number)}${next.seat_letter}`
          : null;
        return next;
      }),
    );
    setDirty(true);
  };

  const removeCell = () => {
    if (!editable || selectedKey === null) return;
    setCells((prev) => prev.filter((c) => key(c) !== selectedKey));
    setSelectedKey(null);
    setDirty(true);
  };

  const removeRow = (row: number) => {
    if (!editable) return;
    setCells((prev) => prev.filter((c) => c.row_number !== row));
    setSelectedKey(null);
    setDirty(true);
  };

  const addRow = () => {
    if (!editable) return;
    const row = maxRow + 1;
    const letters = newRowLetters.toUpperCase().replace(/[^A-Z]/g, "").split("");
    const added: Cell[] = [];
    letters.forEach((letter, i) => {
      if (i === newRowAisle) {
        added.push({
          row_number: row, column_index: i + 1, kind: "aisle",
          seat_letter: null, cabin: null, seat_type: null,
          is_exit: false, is_accessible: false, is_bassinet: false,
          is_unavailable: false, block_label: null,
        });
      }
      const col = i >= newRowAisle ? i + 2 : i + 1;
      added.push({
        row_number: row, column_index: col, seat_letter: letter, kind: "seat",
        cabin: newRowCabin, seat_type: "regular",
        is_exit: false, is_accessible: false, is_bassinet: false,
        is_unavailable: false, block_label: null,
        seat_number: `${String(row)}${letter}`,
      });
    });
    setCells((prev) => [...prev, ...added]);
    setDirty(true);
  };

  const onSave = (e: SyntheticEvent) => {
    e.preventDefault();
    setErrors([]);
    save.mutate(cells.map(({ id: _id, ...rest }) => rest), {
      onSuccess: () => { setDirty(false); },
      onError: (err) => {
        if (err instanceof ApiError) {
          setErrors(err.details?.errors ?? [err.message]);
        } else {
          setErrors(["Save failed."]);
        }
      },
    });
  };

  if (!template) {
    return <div className="p-8 text-sm text-slate-500">Loading template…</div>;
  }

  const seatCells = cells as SeatMapCell[];

  return (
    <div className="space-y-4">
      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <div className="flex items-center gap-2">
            <Link to="/fleet/seat-maps" className="text-sm text-slate-400 hover:text-slate-600">← Seat maps</Link>
            <StatusBadge status={template.status} />
            {template.in_use ? (
              <span className="rounded bg-amber-50 px-2 py-0.5 text-[10px] font-medium text-amber-700 ring-1 ring-amber-200">
                in use by aircraft
              </span>
            ) : null}
          </div>
          <h2 className="mt-1 text-lg font-semibold text-slate-900">
            {template.name} <span className="text-slate-400">v{String(template.version)}</span>
          </h2>
          <p className="text-xs text-slate-500">
            {template.aircraft_type ? `${template.aircraft_type.name} (${template.aircraft_type.iata_code})` : ""}
          </p>
        </div>
        <div className="flex items-center gap-2">
          <Button
            type="button"
            variant="secondary"
            onClick={(e: SyntheticEvent) => {
              e.preventDefault();
              setPreview((v) => !v);
            }}
          >
            {preview ? "Edit" : "Preview"}
          </Button>
          <Button type="button" variant="secondary" onClick={() => { clone.mutate(); }}>
            {editable ? "Clone" : "Reconfigure (new version)"}
          </Button>
          {editable ? (
            <>
              <Button
                type="button"
                variant="secondary"
                disabled={!dirty || save.isPending}
                onClick={onSave}
              >
                {save.isPending ? "Saving…" : "Save layout"}
              </Button>
              <Button
                type="button"
                disabled={dirty || activate.isPending}
                onClick={() => {
                  activate.mutate(template.id);
                }}
              >
                Activate
              </Button>
            </>
          ) : null}
        </div>
      </div>

      {!editable ? (
        <div className="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
          This template is {template.status}
          {template.in_use ? " and assigned to aircraft" : ""} — it is read-only.
          Use <strong>Reconfigure</strong> to clone it into a new editable version.
        </div>
      ) : null}

      {errors.length > 0 ? (
        <div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
          <p className="font-semibold">Layout failed server validation:</p>
          <ul className="mt-1 list-inside list-disc space-y-0.5">
            {errors.map((er) => (
              <li key={er}>{er}</li>
            ))}
          </ul>
        </div>
      ) : null}

      <div className="grid gap-4 lg:grid-cols-[1fr_280px]">
        {/* Grid */}
        <div className="overflow-x-auto rounded-(--radius-lg) bg-white p-6 shadow-sm ring-1 ring-slate-200">
          <SeatMap
            seats={seatCells}
            onCellClick={
              editable && !preview
                ? (c) => { setSelectedKey(key(c)); }
                : undefined
            }
            isCellActive={
              editable && !preview
                ? (c) => key(c) === selectedKey
                : undefined
            }
          />
        </div>

        {/* Side panel */}
        <div className="space-y-4">
          {editable && !preview ? (
            <div className="rounded-(--radius-lg) bg-white p-4 shadow-sm ring-1 ring-slate-200">
              <h3 className="text-sm font-semibold text-slate-800">Cell editor</h3>
              {selected ? (
                <div className="mt-3 space-y-3 text-sm">
                  <div className="flex items-center justify-between">
                    <span className="text-slate-500">
                      Row {selected.row_number} · col {selected.column_index}
                    </span>
                    <button
                      type="button"
                      onClick={removeCell}
                      className="text-xs text-red-600 hover:underline"
                    >
                      remove cell
                    </button>
                  </div>

                  <label className="block text-xs font-medium text-slate-600">
                    Kind
                    <select
                      value={selected.kind}
                      onChange={(e) => { patchCell({
                          kind: e.target.value as Cell["kind"],
                          seat_letter: e.target.value === "seat" ? "A" : null,
                          cabin: e.target.value === "seat" ? "economy" : null,
                          seat_type: e.target.value === "seat" ? "regular" : null,
                          block_label: e.target.value === "block" ? "LAV" : null,
                        }); }
                      }
                      className="mt-1 h-8 w-full rounded border border-slate-300 bg-white px-2 text-sm"
                    >
                      <option value="seat">Seat</option>
                      <option value="aisle">Aisle</option>
                      <option value="block">Block (LAV/GLY…)</option>
                    </select>
                  </label>

                  {selected.kind === "seat" ? (
                    <>
                      <label className="block text-xs font-medium text-slate-600">
                        Seat letter
                        <select
                          value={selected.seat_letter ?? "A"}
                          onChange={(e) => { patchCell({ seat_letter: e.target.value.toUpperCase() }); }
                          }
                          className="mt-1 h-8 w-full rounded border border-slate-300 bg-white px-2 text-sm"
                        >
                          {"ABCDEFGHIJKLMNOPQRSTUVWXYZ".split("").map((l) => (
                            <option key={l} value={l}>{l}</option>
                          ))}
                        </select>
                      </label>
                      <label className="block text-xs font-medium text-slate-600">
                        Cabin
                        <select
                          value={selected.cabin ?? "economy"}
                          onChange={(e) => { patchCell({ cabin: e.target.value }); }}
                          className="mt-1 h-8 w-full rounded border border-slate-300 bg-white px-2 text-sm"
                        >
                          {CABINS.map((c) => (
                            <option key={c} value={c}>{c.replace(/_/g, " ")}</option>
                          ))}
                        </select>
                      </label>
                      <label className="block text-xs font-medium text-slate-600">
                        Seat type
                        <select
                          value={selected.seat_type ?? "regular"}
                          onChange={(e) => { patchCell({ seat_type: e.target.value }); }}
                          className="mt-1 h-8 w-full rounded border border-slate-300 bg-white px-2 text-sm"
                        >
                          {SEAT_TYPES.map((t) => (
                            <option key={t} value={t}>{t.replace(/_/g, " ")}</option>
                          ))}
                        </select>
                      </label>
                      <div className="grid grid-cols-2 gap-2 pt-1">
                        {(
                          [
                            ["is_exit", "Exit row"],
                            ["is_accessible", "Accessible"],
                            ["is_bassinet", "Bassinet"],
                            ["is_unavailable", "Unavailable"],
                          ] as const
                        ).map(([flag, label]) => (
                          <label key={flag} className="flex items-center gap-1.5 text-xs text-slate-600">
                            <input
                              type="checkbox"
                              checked={selected[flag]}
                              onChange={(e) => { patchCell({ [flag]: e.target.checked }); }}
                              className="h-3.5 w-3.5 rounded accent-(--color-admin-accent)"
                            />
                            {label}
                          </label>
                        ))}
                      </div>
                    </>
                  ) : null}

                  {selected.kind === "block" ? (
                    <label className="block text-xs font-medium text-slate-600">
                      Block label
                      <select
                        value={selected.block_label ?? "LAV"}
                        onChange={(e) => { patchCell({ block_label: e.target.value }); }}
                        className="mt-1 h-8 w-full rounded border border-slate-300 bg-white px-2 text-sm"
                      >
                        {BLOCK_LABELS.map((l) => (
                          <option key={l} value={l}>{l}</option>
                        ))}
                      </select>
                    </label>
                  ) : null}
                </div>
              ) : (
                <p className="mt-2 text-xs text-slate-500">
                  Click any cell in the grid to edit it — change kind, letter,
                  cabin, seat type or flags.
                </p>
              )}
            </div>
          ) : null}

          {editable && !preview ? (
            <div className="rounded-(--radius-lg) bg-white p-4 shadow-sm ring-1 ring-slate-200">
              <h3 className="text-sm font-semibold text-slate-800">Row tools</h3>
              <div className="mt-3 space-y-3 text-xs text-slate-600">
                <label className="block font-medium">
                  Seat letters (e.g. ABCDEF)
                  <Input
                    value={newRowLetters}
                    onChange={(e) => { setNewRowLetters(e.target.value.toUpperCase()); }}
                    className="mt-1 h-8"
                  />
                </label>
                <label className="block font-medium">
                  Aisle after column
                  <Input
                    type="number"
                    min={0}
                    value={newRowAisle}
                    onChange={(e) => { setNewRowAisle(Math.max(0, Number(e.target.value) || 0)); }}
                    className="mt-1 h-8"
                  />
                </label>
                <label className="block font-medium">
                  Cabin for new row
                  <select
                    value={newRowCabin}
                    onChange={(e) => { setNewRowCabin(e.target.value); }}
                    className="mt-1 h-8 w-full rounded border border-slate-300 bg-white px-2 text-sm"
                  >
                    {CABINS.map((c) => (
                      <option key={c} value={c}>{c.replace(/_/g, " ")}</option>
                    ))}
                  </select>
                </label>
                <Button type="button" variant="secondary" className="w-full" onClick={addRow}>
                  + Add row {maxRow + 1}
                </Button>
                {selected ? (
                  <Button
                    type="button"
                    variant="danger"
                    className="w-full"
                    onClick={() => { removeRow(selected.row_number); }}
                  >
                    Delete row {selected.row_number}
                  </Button>
                ) : null}
              </div>
            </div>
          ) : null}

          <div className="rounded-(--radius-lg) bg-white p-4 text-xs text-slate-500 shadow-sm ring-1 ring-slate-200">
            <p className="font-semibold text-slate-700">Rules enforced on save</p>
            <ul className="mt-2 list-inside list-disc space-y-1">
              <li>No duplicate seat numbers or grid cells</li>
              <li>Letters alphabetical per row</li>
              <li>Cabins contiguous, front → back</li>
              <li>No accessible/bassinet seats on exit rows</li>
              <li>Blocks need a facility label</li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  );
}
