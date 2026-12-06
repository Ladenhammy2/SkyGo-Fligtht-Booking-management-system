import { useState } from "react";
import type { ColumnDef, SortingState } from "@tanstack/react-table";
import { DataTable, StatusBadge } from "@skygo/ui";
import { ApiError } from "@/api/client";
import {
  usePaymentExceptions,
  useResolvePaymentException,
} from "@/api/hooks";
import type { PaymentException } from "@/api/types";
import { useAuth } from "@/stores/auth";
import {
  Button,
  Card,
  ErrorText,
  Field,
  Input,
  Select,
} from "@/components/ui";

const PER_PAGE = 25;

export default function PaymentExceptionsPage() {
  const { hasPermission } = useAuth();
  const [status, setStatus] = useState("pending");
  const [page, setPage] = useState(0);
  const [sorting, setSorting] = useState<SortingState>([]);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [resolving, setResolving] = useState<PaymentException | null>(null);
  const [resolution, setResolution] = useState("");
  const [resolutionStatus, setResolutionStatus] = useState<"resolved" | "dismissed">("resolved");

  const queue = usePaymentExceptions(status, page + 1);
  const resolve = useResolvePaymentException();
  const canAct = hasPermission("inventory.manage");

  const submitResolution = () => {
    if (!resolving || resolution.trim() === "") return;
    setError(null);
    resolve.mutate(
      { id: resolving.id, resolution: resolution.trim(), status: resolutionStatus },
      {
        onSuccess: () => {
          setResolving(null);
          setResolution("");
          setNotice(`Exception #${String(resolving.id)} ${resolutionStatus}.`);
        },
        onError: (e) => {
          setError(e instanceof ApiError ? e.message : "Resolve failed.");
        },
      },
    );
  };

  const columns: ColumnDef<PaymentException>[] = [
    { accessorKey: "id", header: "#", cell: ({ row }) => <span className="font-mono text-xs">{row.original.id}</span> },
    { accessorKey: "type", header: "Type" },
    {
      id: "refs",
      header: "Hold / Flight",
      cell: ({ row }) => (
        <span className="font-mono text-xs">
          hold {row.original.hold_id} · flight {row.original.flight_id}
        </span>
      ),
    },
    {
      id: "detail",
      header: "Detail",
      cell: ({ row }) => (
        <span className="block max-w-xs truncate font-mono text-xs text-(--color-text-muted)">
          {row.original.payload ? JSON.stringify(row.original.payload) : "—"}
        </span>
      ),
    },
    {
      accessorKey: "status",
      header: "Status",
      cell: ({ row }) => <StatusBadge status={row.original.status} />,
    },
    {
      id: "resolution",
      header: "Resolution",
      cell: ({ row }) => (
        <span className="block max-w-48 truncate text-xs">{row.original.resolution ?? "—"}</span>
      ),
    },
    {
      id: "actions",
      header: "",
      cell: ({ row }) =>
        row.original.status === "pending" && canAct ? (
          <div className="flex justify-end">
            <Button
              type="button"
              variant="ghost"
              onClick={() => { setResolving(row.original); setResolution(""); }}
            >
              Resolve
            </Button>
          </div>
        ) : null,
    },
  ];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h1 className="mr-auto text-2xl font-bold">Payment exceptions</h1>
        <Field label="Status">
          <Select
            value={status}
            onChange={(e) => { setStatus(e.target.value); setPage(0); }}
          >
            {[
              { value: "pending", label: "Pending" },
              { value: "resolved", label: "Resolved" },
              { value: "dismissed", label: "Dismissed" },
            ].map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
          </Select>
        </Field>
      </div>
      {notice && <p className="text-sm text-(--color-success)">{notice}</p>}
      <ErrorText>{error}</ErrorText>
      <Card>
        <DataTable
          columns={columns}
          data={queue.data?.data ?? []}
          loading={queue.isPending}
          emptyTitle="Queue clear"
          emptyDescription="Late payments that could not be auto-fulfilled appear here."
          serverSide={{
            sorting,
            onSortingChange: setSorting,
            pageCount: queue.data?.meta.last_page ?? 1,
            pageIndex: page,
            pageSize: PER_PAGE,
            onPageChange: setPage,
            totalRows: queue.data?.meta.total,
          }}
        />
      </Card>

      {resolving && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
          <Card className="w-full max-w-md space-y-4 p-5">
            <h2 className="text-lg font-semibold">
              Resolve exception #{resolving.id}
            </h2>
            <Field label="Outcome">
              <Select
                value={resolutionStatus}
                onChange={(e) => { setResolutionStatus(e.target.value as "resolved" | "dismissed"); }}
              >
                <option value="resolved">Resolved — customer re-accommodated</option>
                <option value="dismissed">Dismissed — no action needed</option>
              </Select>
            </Field>
            <Field label="Resolution note">
              <Input
                value={resolution}
                onChange={(e) => { setResolution(e.target.value); }}
                placeholder="e.g. Seats released to inventory, customer refunded"
              />
            </Field>
            <div className="flex justify-end gap-2">
              <Button type="button" variant="ghost" onClick={() => { setResolving(null); }}>
                Cancel
              </Button>
              <Button
                type="button"
                disabled={resolve.isPending || resolution.trim() === ""}
                onClick={submitResolution}
              >
                {resolve.isPending ? "Saving…" : "Save"}
              </Button>
            </div>
          </Card>
        </div>
      )}
    </div>
  );
}
