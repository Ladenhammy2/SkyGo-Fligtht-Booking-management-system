"use client";

import { useMemo, type CSSProperties } from "react";

export interface SeatMapCell {
  row_number: number;
  column_index: number;
  seat_letter?: string | null;
  seat_number?: string | null;
  kind: "seat" | "aisle" | "block";
  cabin?: string | null;
  seat_type?: string | null;
  is_exit?: boolean;
  is_accessible?: boolean;
  is_bassinet?: boolean;
  is_unavailable?: boolean;
  block_label?: string | null;
}

export interface SeatMapProps {
  seats: SeatMapCell[];
  /** Seat numbers the viewer has selected (customer flow / designer focus). */
  selectedSeatNumbers?: string[] | undefined;
  /** Per-seat availability overlay (booking flows mark held/occupied). */
  seatState?: ((cell: SeatMapCell) => "available" | "held" | "occupied") | undefined;
  /** Fired when a *seat* cell is activated. Omit for read-only previews. */
  onSeatClick?: ((cell: SeatMapCell) => void) | undefined;
  /** Fired for *any* cell — the designer uses this to place aisles/blocks. */
  onCellClick?: ((cell: SeatMapCell) => void) | undefined;
  /** Highlight predicate for designer selection tools (row range, cabin…). */
  isCellActive?: ((cell: SeatMapCell) => boolean) | undefined;
  showLegend?: boolean;
}

const cabinLabel: Record<string, string> = {
  first: "First",
  business: "Business",
  premium_economy: "Premium Economy",
  economy: "Economy",
};

const seatTypeClass: Record<string, string> = {
  regular: "bg-white text-slate-700 ring-slate-300 hover:bg-slate-50",
  preferred: "bg-sky-50 text-sky-800 ring-sky-300 hover:bg-sky-100",
  extra_legroom: "bg-violet-50 text-violet-800 ring-violet-300 hover:bg-violet-100",
  premium_twin: "bg-amber-50 text-amber-800 ring-amber-300 hover:bg-amber-100",
  premium: "bg-(--color-admin-accent)/10 text-(--color-admin-accent) ring-(--color-admin-accent)/40 hover:bg-(--color-admin-accent)/20",
};

const legendItems: { key: string; label: string }[] = [
  { key: "regular", label: "Regular" },
  { key: "preferred", label: "Preferred" },
  { key: "extra_legroom", label: "Extra legroom" },
  { key: "premium_twin", label: "Premium twin" },
  { key: "premium", label: "Premium" },
];

function flagIcons(cell: SeatMapCell): string {
  const flags: string[] = [];
  if (cell.is_exit) flags.push("exit row");
  if (cell.is_accessible) flags.push("accessible");
  if (cell.is_bassinet) flags.push("bassinet");
  if (cell.is_unavailable) flags.push("unavailable");
  return flags.join(", ");
}

/**
 * THE shared seat-map renderer — identical for the admin designer and the
 * customer-facing seat picker (Phase 7 consumes the same component).
 *
 * Renders a fuselage grid: cabin section labels, letter header, row numbers
 * on both sides, aisle gaps, exit markers and lavatory/galley blocks.
 */
export function SeatMap({
  seats,
  selectedSeatNumbers,
  seatState,
  onSeatClick,
  onCellClick,
  isCellActive,
  showLegend = true,
}: SeatMapProps) {
  const { rows, maxCol, cabinBreaks } = useMemo(() => {
    const byRow = new Map<number, SeatMapCell[]>();
    let maxCol = 0;
    for (const cell of seats) {
      const list = byRow.get(cell.row_number) ?? [];
      list.push(cell);
      byRow.set(cell.row_number, list);
      if (cell.column_index > maxCol) maxCol = cell.column_index;
    }
    const rowNums = [...byRow.keys()].sort((a, b) => a - b);
    const rows = rowNums.map((n) => ({
      number: n,
      cells: [...(byRow.get(n) ?? [])].sort((a, b) => a.column_index - b.column_index),
      isExit: (byRow.get(n) ?? []).some((c) => c.kind === "seat" && c.is_exit),
    }));

    // Cabin sections: label each row by the cabin of its seats.
    const cabinBreaks: { beforeRow: number; cabin: string }[] = [];
    let lastCabin: string | null = null;
    for (const row of rows) {
      const cabin = row.cells.find((c) => c.kind === "seat")?.cabin ?? null;
      if (cabin && cabin !== lastCabin) {
        cabinBreaks.push({ beforeRow: row.number, cabin });
      }
      if (cabin) lastCabin = cabin;
    }
    return { rows, maxCol, cabinBreaks };
  }, [seats]);

  const selected = useMemo(() => new Set(selectedSeatNumbers ?? []), [selectedSeatNumbers]);
  const letters = useMemo(() => {
    const map = new Map<number, string>();
    for (const row of rows) {
      for (const c of row.cells) {
        if (c.kind === "seat" && c.seat_letter && !map.has(c.column_index)) {
          map.set(c.column_index, c.seat_letter);
        }
      }
    }
    return map;
  }, [rows]);

  const gridTemplateColumns: CSSProperties = {
    gridTemplateColumns: `2rem repeat(${String(maxCol)}, minmax(1.75rem, 2.25rem)) 2rem`,
  };

  const renderCell = (cell: SeatMapCell) => {
    const key = `${String(cell.row_number)}:${String(cell.column_index)}`;
    const active = isCellActive?.(cell) ?? false;

    if (cell.kind === "aisle") {
      return (
        <button
          key={key}
          type="button"
          title={onCellClick ? `Row ${String(cell.row_number)} col ${String(cell.column_index)} — aisle` : undefined}
          onClick={
          onCellClick
            ? () => {
                onCellClick(cell);
              }
            : undefined
        }
          className={`h-8 w-7 sm:w-9 ${onCellClick ? "cursor-pointer hover:bg-slate-100" : ""} ${active ? "bg-(--color-admin-accent)/15 ring-1 ring-(--color-admin-accent)" : ""}`}
          aria-hidden={!onCellClick}
          tabIndex={onCellClick ? 0 : -1}
        />
      );
    }

    if (cell.kind === "block") {
      return (
        <button
          key={key}
          type="button"
          title={`${cell.block_label ?? "Block"}${onCellClick ? ` — row ${String(cell.row_number)} col ${String(cell.column_index)}` : ""}`}
          onClick={
          onCellClick
            ? () => {
                onCellClick(cell);
              }
            : undefined
        }
          className={`flex h-8 w-7 items-center justify-center rounded border border-dashed border-slate-300 bg-slate-100 text-[8px] font-semibold tracking-tight text-slate-500 sm:w-9 sm:text-[9px] ${onCellClick ? "cursor-pointer" : "cursor-default"} ${active ? "ring-2 ring-(--color-admin-accent)" : ""}`}
        >
          {cell.block_label ?? "·"}
        </button>
      );
    }

    const state = seatState?.(cell) ?? "available";
    const isSelected = cell.seat_number != null && selected.has(cell.seat_number);
    const clickable = state === "available"
      && !cell.is_unavailable && (onSeatClick != null || onCellClick != null);
    const typeCls = seatTypeClass[cell.seat_type ?? "regular"] ?? seatTypeClass.regular ?? "";

    let cls = typeCls;
    if (cell.is_unavailable || state === "occupied") {
      cls = "cursor-not-allowed bg-slate-200 text-slate-400 ring-slate-300";
    } else if (state === "held") {
      cls = "cursor-not-allowed bg-amber-100 text-amber-700 ring-amber-300";
    }
    if (isSelected || active) {
      cls = "bg-(--color-admin-accent) text-white ring-(--color-admin-accent)";
    }

    return (
      <button
        key={key}
        type="button"
        disabled={!clickable}
        title={`${cell.seat_number ?? ""}${flagIcons(cell) !== "" ? ` — ${flagIcons(cell)}` : ""}`}
        aria-label={`Seat ${cell.seat_number ?? ""}`}
        onClick={
          clickable
            ? () => {
                if (onSeatClick) {
                  onSeatClick(cell);
                } else {
                  onCellClick?.(cell);
                }
              }
            : undefined
        }
        className={`flex h-8 w-7 items-center justify-center rounded-t-md rounded-b-sm text-[10px] font-semibold ring-1 ring-inset transition-colors sm:w-9 sm:text-[11px] ${cls} ${cell.is_exit ? "border-b-2 border-emerald-400" : ""} ${cell.is_accessible ? "underline decoration-dotted" : ""}`}
      >
        {cell.is_bassinet ? "≋" : cell.seat_letter ?? ""}
      </button>
    );
  };

  return (
    <div className="inline-block select-none" data-testid="seat-map">
      {/* Letter header */}
      <div className="mb-1 grid gap-0.5" style={gridTemplateColumns}>
        <span />
        {Array.from({ length: maxCol }, (_, i) => i + 1).map((col) => (
          <span key={col} className="text-center text-[10px] font-medium text-slate-400">
            {letters.get(col) ?? ""}
          </span>
        ))}
        <span />
      </div>

      {cabinBreaks.length === 0 && rows.length === 0 ? (
        <p className="py-8 text-center text-sm text-slate-400">No seats defined.</p>
      ) : null}

      {rows.map((row) => {
        const cabinBreak = cabinBreaks.find((b) => b.beforeRow === row.number);
        return (
          <div key={row.number}>
            {cabinBreak ? (
              <div className="my-1.5 flex items-center gap-2" style={{ gridColumn: "1 / -1" }}>
                <span className="h-px flex-1 bg-slate-200" />
                <span className="text-[10px] font-semibold uppercase tracking-widest text-slate-500">
                  {cabinLabel[cabinBreak.cabin] ?? cabinBreak.cabin}
                </span>
                <span className="h-px flex-1 bg-slate-200" />
              </div>
            ) : null}
            <div className="grid items-center gap-0.5" style={gridTemplateColumns}>
              <span className="pr-1 text-right text-[10px] tabular-nums text-slate-400">
                {row.number}
              </span>
              {row.cells.map(renderCell)}
              <span className="pl-1 text-[10px] tabular-nums text-slate-400">
                {row.number}
              </span>
            </div>
            {row.isExit ? (
              <div className="my-0.5 flex items-center gap-2">
                <span className="text-[9px] font-bold uppercase tracking-wider text-emerald-600">⟵ exit</span>
                <span className="h-px flex-1 bg-emerald-200" />
                <span className="text-[9px] font-bold uppercase tracking-wider text-emerald-600">exit ⟶</span>
              </div>
            ) : null}
          </div>
        );
      })}

      {showLegend ? (
        <div className="mt-3 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-2">
          {legendItems.map((item) => (
            <span key={item.key} className="flex items-center gap-1.5 text-[10px] text-slate-500">
              <span className={`h-3.5 w-3.5 rounded-t-sm rounded-b-[2px] ring-1 ring-inset ${seatTypeClass[item.key] ?? ""}`} />
              {item.label}
            </span>
          ))}
          <span className="flex items-center gap-1.5 text-[10px] text-slate-500">
            <span className="h-3.5 w-3.5 rounded-t-sm rounded-b-[2px] border-b-2 border-emerald-400 bg-white ring-1 ring-inset ring-slate-300" />
            Exit row
          </span>
          <span className="flex items-center gap-1.5 text-[10px] text-slate-500">
            <span className="h-3.5 w-3.5 rounded-t-sm rounded-b-[2px] bg-slate-200 ring-1 ring-inset ring-slate-300" />
            Unavailable
          </span>
          <span className="flex items-center gap-1.5 text-[10px] text-slate-500">
            <span className="flex h-3.5 w-3.5 items-center justify-center rounded border border-dashed border-slate-300 bg-slate-100 text-[7px] text-slate-500">LAV</span>
            Facility
          </span>
        </div>
      ) : null}
    </div>
  );
}
