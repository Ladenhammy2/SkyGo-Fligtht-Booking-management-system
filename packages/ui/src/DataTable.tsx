"use client";

import {
  flexRender,
  getCoreRowModel,
  getPaginationRowModel,
  getSortedRowModel,
  useReactTable,
  type ColumnDef,
  type SortingState,
  type Updater,
} from "@tanstack/react-table";
import { Fragment, useState } from "react";
import { EmptyState } from "./EmptyState";

export interface DataTableProps<TData> {
  columns: ColumnDef<TData>[];
  data: TData[];
  /** Shown when `data` is empty. */
  emptyTitle?: string | undefined;
  emptyDescription?: string | undefined;
  /** Optional full-width row rendered beneath a data row (row editors,
   * inline detail). Return null to render nothing for that row. */
  expandedRow?: ((row: TData) => React.ReactNode) | undefined;
  /** Server-side mode: when set, the table defers sorting/pagination to the
   * API and renders the callbacks' state instead of deriving it locally. */
  serverSide?: {
    sorting: SortingState;
    onSortingChange: (updater: Updater<SortingState>) => void;
    pageCount: number;
    pageIndex: number;
    pageSize: number;
    onPageChange: (index: number, size: number) => void;
    totalRows?: number;
  };
  loading?: boolean;
}

/**
 * THE shared data table — every list view in admin uses this.
 * Client-side mode for small sets; pass `serverSide` for paginated APIs.
 */
export function DataTable<TData>({
  columns,
  data,
  emptyTitle = "No records",
  emptyDescription,
  serverSide,
  loading = false,
  expandedRow,
}: DataTableProps<TData>) {
  const [sorting, setSorting] = useState<SortingState>([]);
  const [pagination, setPagination] = useState({ pageIndex: 0, pageSize: 20 });

  const table = useReactTable({
    data,
    columns,
    state: serverSide
      ? { sorting: serverSide.sorting }
      : { sorting, pagination },
    onSortingChange: serverSide ? serverSide.onSortingChange : setSorting,
    ...(serverSide
      ? {
          manualSorting: true,
          manualPagination: true,
          pageCount: serverSide.pageCount,
        }
      : {
          onPaginationChange: setPagination,
          getSortedRowModel: getSortedRowModel(),
          getPaginationRowModel: getPaginationRowModel(),
        }),
    getCoreRowModel: getCoreRowModel(),
  });

  const pageIndex = serverSide ? serverSide.pageIndex : table.getState().pagination.pageIndex;
  const pageCount = serverSide ? serverSide.pageCount : table.getPageCount();

  return (
    <div className="overflow-hidden rounded-lg border border-(--color-border) bg-(--color-surface)">
      <table className="min-w-full divide-y divide-(--color-border) text-sm">
        <thead className="bg-(--color-app-bg)">
          {table.getHeaderGroups().map((hg) => (
            <tr key={hg.id}>
              {hg.headers.map((h) => (
                <th
                  key={h.id}
                  scope="col"
                  className="px-3 py-2 text-left font-medium text-(--color-text-muted)"
                >
                  {h.isPlaceholder ? null : h.column.getCanSort() ? (
                    <button
                      type="button"
                      className="inline-flex items-center gap-1 hover:text-(--color-text)"
                      onClick={h.column.getToggleSortingHandler()}
                    >
                      {flexRender(h.column.columnDef.header, h.getContext())}
                      {{ asc: "▲", desc: "▼" }[h.column.getIsSorted() as string] ?? ""}
                    </button>
                  ) : (
                    flexRender(h.column.columnDef.header, h.getContext())
                  )}
                </th>
              ))}
            </tr>
          ))}
        </thead>
        <tbody className="divide-y divide-(--color-border)">
          {table.getRowModel().rows.map((row) => {
            const expanded = expandedRow?.(row.original);
            return (
              <Fragment key={row.id}>
                <tr className="hover:bg-(--color-app-bg)">
                  {row.getVisibleCells().map((cell) => (
                    <td key={cell.id} className="px-3 py-2 text-(--color-text)">
                      {flexRender(cell.column.columnDef.cell, cell.getContext())}
                    </td>
                  ))}
                </tr>
                {expanded != null && (
                  <tr>
                    <td
                      colSpan={row.getVisibleCells().length}
                      className="bg-(--color-app-bg) px-3 py-2"
                    >
                      {expanded}
                    </td>
                  </tr>
                )}
              </Fragment>
            );
          })}
        </tbody>
      </table>

      {loading && (
        <div className="p-6 text-center text-sm text-(--color-text-muted)">Loading…</div>
      )}
      {!loading && table.getRowModel().rows.length === 0 && (
        <div className="p-6">
          <EmptyState title={emptyTitle} description={emptyDescription} />
        </div>
      )}

      {pageCount > 1 && (
        <div className="flex items-center justify-between border-t border-(--color-border) px-3 py-2 text-sm text-(--color-text-muted)">
          <span>
            Page {pageIndex + 1} of {pageCount}
            {serverSide?.totalRows != null && ` · ${String(serverSide.totalRows)} rows`}
          </span>
          <span className="flex gap-2">
            <button
              type="button"
              className="rounded border border-(--color-border) px-2 py-1 disabled:opacity-40"
              disabled={!table.getCanPreviousPage()}
              onClick={() => {
                if (serverSide) {
                  serverSide.onPageChange(pageIndex - 1, serverSide.pageSize);
                } else {
                  table.previousPage();
                }
              }}
            >
              Previous
            </button>
            <button
              type="button"
              className="rounded border border-(--color-border) px-2 py-1 disabled:opacity-40"
              disabled={!table.getCanNextPage()}
              onClick={() => {
                if (serverSide) {
                  serverSide.onPageChange(pageIndex + 1, serverSide.pageSize);
                } else {
                  table.nextPage();
                }
              }}
            >
              Next
            </button>
          </span>
        </div>
      )}
    </div>
  );
}
