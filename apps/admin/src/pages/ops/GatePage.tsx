import { useRef, useState } from "react";
import type { ColumnDef } from "@tanstack/react-table";
import { DataTable } from "@skygo/ui";
import { apiDownload, ApiError } from "@/api/client";
import {
  useFlightCheckinChannel,
  useGateScan,
  useGateScanBatch,
  useManifest,
  useOpsBoard,
} from "@/api/hooks";
import type { ScanResult, ScanResultKind } from "@/api/types";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";

const RESULT_STYLE: Record<ScanResultKind, string> = {
  ok: "bg-emerald-100 text-emerald-700",
  dup: "bg-amber-100 text-amber-700",
  invalid: "bg-red-100 text-red-700",
  offloaded: "bg-red-100 text-red-700",
  wrong_flight: "bg-purple-100 text-purple-700",
};

const RESULT_LABEL: Record<ScanResultKind, string> = {
  ok: "Boarded",
  dup: "Already boarded",
  invalid: "Invalid pass",
  offloaded: "Offloaded",
  wrong_flight: "Wrong flight",
};

interface QueuedScan {
  code: string;
  gate?: string;
  client_event_id: string;
}

interface LogEntry {
  at: string;
  code: string;
  result: ScanResultKind;
  passenger: string | null;
  seat: string | null;
  queued?: boolean;
}

const logColumns: ColumnDef<LogEntry>[] = [
  {
    accessorKey: "at",
    header: "Time",
    cell: ({ row }) => (
      <span className="text-xs text-(--color-text-muted)">{row.original.at}</span>
    ),
  },
  {
    accessorKey: "result",
    header: "Result",
    cell: ({ row }) => (
      <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${RESULT_STYLE[row.original.result]}`}>
        {RESULT_LABEL[row.original.result]}{row.original.queued === true ? " (queued)" : ""}
      </span>
    ),
  },
  {
    accessorKey: "passenger",
    header: "Passenger",
    cell: ({ row }) => row.original.passenger ?? "—",
  },
  {
    accessorKey: "seat",
    header: "Seat",
    cell: ({ row }) => <span className="font-mono">{row.original.seat ?? "—"}</span>,
  },
  {
    accessorKey: "code",
    header: "Code",
    cell: ({ row }) => (
      <span
        className="block max-w-64 truncate font-mono text-xs text-(--color-text-muted)"
        title={row.original.code}
      >
        {row.original.code.length > 24 ? `${row.original.code.slice(0, 24)}…` : row.original.code}
      </span>
    ),
  },
];

/**
 * Gate scanner (PWA shell). Paste/type a pass_no or full BCBP payload and
 * enter — every scan is DB-validated server-side; the barcode is never
 * trusted. While the API is unreachable scans queue locally with a
 * client_event_id and flush idempotently on reconnect.
 */
export default function GatePage() {
  const [flightId, setFlightId] = useState<number | null>(null);
  const [gate, setGate] = useState("");
  const [code, setCode] = useState("");
  const [log, setLog] = useState<LogEntry[]>([]);
  const [queue, setQueue] = useState<QueuedScan[]>([]);
  const [offline, setOffline] = useState(false);
  const [err, setErr] = useState<string | null>(null);
  const seq = useRef(0);
  const inputRef = useRef<HTMLInputElement>(null);

  const board = useOpsBoard({ window: "48h" });
  const scan = useGateScan(flightId ?? 0);
  const flush = useGateScanBatch(flightId ?? 0);
  const manifest = useManifest(flightId);
  useFlightCheckinChannel(flightId);

  const flights = board.data?.data ?? [];
  const boarded = manifest.data?.reconciliation.boarded ?? 0;
  const checkedIn = manifest.data?.reconciliation.checked_in ?? 0;

  const push = (entry: LogEntry) => {
    setLog((l) => [entry, ...l].slice(0, 50));
  };

  const submit = () => {
    if (flightId === null || code.trim() === "") return;
    const payload = code.trim();
    setCode("");
    inputRef.current?.focus();

    scan.mutate(
      { code: payload, gate: gate || undefined },
      {
        onSuccess: (r: ScanResult) => {
          setOffline(false);
          push({ at: new Date().toLocaleTimeString(), code: payload, result: r.result, passenger: r.passenger, seat: r.seat });
        },
        onError: (e) => {
          // network failure → offline queue; API errors surface as invalid-ish
          if (e instanceof ApiError && e.status < 500 && e.status !== 0) {
            setErr(e.message);
            push({ at: new Date().toLocaleTimeString(), code: payload, result: "invalid", passenger: null, seat: null });
            return;
          }
          setOffline(true);
          const evt = `gate-${String(flightId)}-${String(Date.now())}-${String(seq.current++)}`;
          setQueue((q) => [...q, { code: payload, gate: gate || undefined, client_event_id: evt }]);
          push({ at: new Date().toLocaleTimeString(), code: payload, result: "ok", passenger: null, seat: null, queued: true });
        },
      },
    );
  };

  const flushQueue = () => {
    if (flightId === null || queue.length === 0) return;
    flush.mutate(queue, {
      onSuccess: (results) => {
        setOffline(false);
        setQueue([]);
        results.forEach((r, i) => {
          push({
            at: new Date().toLocaleTimeString(),
            code: queue[i]?.code ?? "",
            result: r.result,
            passenger: r.passenger,
            seat: r.seat,
            queued: true,
          });
        });
      },
      onError: (e) => { setErr(e instanceof ApiError ? e.message : "Flush failed."); },
    });
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-end gap-3">
        <h1 className="mr-auto text-2xl font-bold">Gate</h1>
        <Field label="Flight">
          <Select
            value={flightId === null ? "" : String(flightId)}
            onChange={(e) => { setFlightId(e.target.value === "" ? null : Number(e.target.value)); setLog([]); setQueue([]); }}
          >
            <option value="">pick a departure…</option>
            {flights.map((f) => (
              <option key={f.id} value={f.id}>
                {f.flight_number} · {f.origin}→{f.destination}
              </option>
            ))}
          </Select>
        </Field>
        <Field label="Gate">
          <Input value={gate} onChange={(e) => { setGate(e.target.value); }} placeholder="G4" className="w-20" />
        </Field>
        {flightId !== null && (
          <Button
            type="button"
            variant="secondary"
            onClick={() => {
              void apiDownload(
                `/admin/flights/${String(flightId)}/manifest?format=pdf`,
                `manifest.pdf`,
              ).catch((e: unknown) => { setErr(e instanceof ApiError ? e.message : "Download failed."); });
            }}
          >
            Manifest
          </Button>
        )}
      </div>

      {flightId !== null && (
        <Card className="p-4">
          <form
            className="flex items-end gap-3"
            onSubmit={(e) => { e.preventDefault(); submit(); }}
          >
            <Field label="Scan pass (pass no or barcode)">
              <Input
                ref={inputRef}
                value={code}
                onChange={(e) => { setCode(e.target.value); }}
                placeholder="BP0000000001 or M1DOE/JOHN…"
                className="w-96 font-mono"
                autoFocus
              />
            </Field>
            <Button type="submit" disabled={scan.isPending || code.trim() === ""}>
              {scan.isPending ? "…" : "Board"}
            </Button>
            <div className="ml-auto text-sm">
              <strong>{boarded}</strong>/{checkedIn} boarded
            </div>
          </form>
          {offline && (
            <p className="mt-2 text-sm text-amber-600">
              API unreachable — scans are queuing locally ({queue.length}).
            </p>
          )}
          {err !== null && <ErrorText>{err}</ErrorText>}
        </Card>
      )}

      {queue.length > 0 && (
        <Card className="flex items-center gap-3 border-amber-300 bg-amber-50 p-3">
          <span className="text-sm font-semibold text-amber-800">
            {queue.length} scan(s) queued offline
          </span>
          <Button type="button" className="px-3 py-1 text-xs" disabled={flush.isPending} onClick={flushQueue}>
            {flush.isPending ? "Flushing…" : "Flush queue"}
          </Button>
        </Card>
      )}

      {log.length > 0 && (
        <Card className="p-0">
          <DataTable
            columns={logColumns}
            data={log}
            emptyTitle="No scans"
            emptyDescription="Scan results appear here."
          />
        </Card>
      )}
    </div>
  );
}
