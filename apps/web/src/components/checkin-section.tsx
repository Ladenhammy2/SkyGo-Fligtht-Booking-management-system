"use client";

import { useCallback, useEffect, useState } from "react";
import {
  checkinPassUrl,
  manageCheckin,
  manageCheckinGrid,
  manageCheckinSubmit,
  type CheckinPax,
  type CheckinSeatCell,
  type CheckinSegment,
} from "@/lib/api";
import { localTime } from "@/lib/api";

/**
 * Self-service check-in card — one per flight segment inside the window.
 * Seat mini-grid (booking-held seats highlighted), optional travel-document
 * capture, then boarding passes with gate QR + PDF download.
 */
export default function CheckinSection({ pnr, token }: { pnr: string; token: string }) {
  const [segments, setSegments] = useState<CheckinSegment[] | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const refresh = useCallback(async () => {
    try {
      const r = await manageCheckin(pnr, token);
      setSegments(r.segments);
    } catch {
      setSegments([]);
    }
  }, [pnr, token]);

  useEffect(() => {
    let alive = true;
    manageCheckin(pnr, token)
      .then((r) => { if (alive) setSegments(r.segments); })
      .catch(() => { if (alive) setSegments([]); });
    return () => { alive = false; };
  }, [pnr, token]);

  if (segments === null) return null;
  if (segments.length === 0) return null;

  return (
    <section className="rounded-2xl border border-line bg-white p-6 shadow-sm">
      <h2 className="text-lg font-black text-ink">Check-in</h2>
      {err && <p className="mt-2 rounded-xl bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">{err}</p>}
      <div className="mt-4 space-y-4">
        {segments.map((seg) => (
          <SegmentCard
            key={seg.booking_segment_id}
            pnr={pnr}
            token={token}
            segment={seg}
            busy={busy}
            onBusy={setBusy}
            onErr={setErr}
            onDone={refresh}
          />
        ))}
      </div>
    </section>
  );
}

function SegmentCard({
  pnr, token, segment, busy, onBusy, onErr, onDone,
}: {
  pnr: string;
  token: string;
  segment: CheckinSegment;
  busy: boolean;
  onBusy: (v: boolean) => void;
  onErr: (v: string | null) => void;
  onDone: () => Promise<void>;
}) {
  const [grid, setGrid] = useState<CheckinSeatCell[] | null>(null);
  const [picks, setPicks] = useState<Record<number, number>>({});
  const [docs, setDocs] = useState<Record<number, string>>({});
  const [open, setOpen] = useState(false);

  const pending = segment.passengers.filter((p) => p.checkin === null);
  const checked = segment.passengers.filter((p) => p.checkin !== null);
  const allDone = pending.length === 0;

  const loadGrid = () => {
    if (grid !== null) { setOpen((o) => !o); return; }
    void manageCheckinGrid(pnr, token, segment.booking_segment_id)
      .then((cells) => { setGrid(cells); setOpen(true); })
      .catch(() => { onErr("Could not load the seat map."); });
  };

  const submit = async (pax: CheckinPax) => {
    onBusy(true); onErr(null);
    try {
      await manageCheckinSubmit(pnr, token, {
        booking_segment_id: segment.booking_segment_id,
        passengers: [{
          id: pax.booking_passenger_id,
          flight_seat_id: picks[pax.booking_passenger_id],
          document_no: docs[pax.booking_passenger_id]?.trim() || undefined,
        }],
      });
      await onDone();
    } catch (e) {
      onErr(e instanceof Error ? e.message : "Check-in failed.");
    } finally {
      onBusy(false);
    }
  };

  const rows = grid === null ? [] : [...new Map(grid.map((c) => [c.row, c])).keys()].sort((a, b) => a - b);

  return (
    <div className="rounded-xl border border-line p-4">
      <div className="flex flex-wrap items-center gap-2">
        <p className="font-black text-navy-900">
          {segment.origin} → {segment.destination}
          <span className="ml-2 font-mono text-sm text-ink-soft">{segment.flight_number}</span>
        </p>
        <span className="ml-auto text-xs font-semibold text-ink-soft">
          {allDone
            ? "All checked in"
            : segment.open
              ? `Open until ${localTime(segment.closes_at)}`
              : `Opens ${localTime(segment.opens_at)}`}
        </span>
      </div>

      {/* boarding passes */}
      {checked.length > 0 && (
        <div className="mt-3 grid gap-3 sm:grid-cols-2">
          {checked.map((p) => (
            <div key={p.booking_passenger_id} className="rounded-xl border-2 border-navy-900/10 bg-navy-50 p-3">
              <div className="flex items-start gap-3">
                <div className="min-w-0 flex-1">
                  <p className="truncate text-sm font-black text-ink">
                    {p.first_name} {p.last_name}
                  </p>
                  <p className="text-xs text-ink-soft">
                    {p.type} · seat <strong className="font-mono">{p.checkin?.seat ?? "—"}</strong>
                    {p.checkin?.boarded === true && <span className="ml-1 text-emerald-700">· boarded</span>}
                  </p>
                  <p className="mt-1 font-mono text-[10px] text-ink-soft">{p.checkin?.pass_no}</p>
                </div>
                {p.checkin?.qr != null && (
                  <span
                    className="h-16 w-16 shrink-0 [&>svg]:h-full [&>svg]:w-full"
                    // server-rendered QR of the BCBP payload
                    dangerouslySetInnerHTML={{ __html: p.checkin.qr }}
                  />
                )}
              </div>
              <a
                href={checkinPassUrl(pnr, token, p.booking_passenger_id)}
                target="_blank"
                rel="noreferrer"
                className="mt-2 inline-block text-xs font-bold text-navy-700 underline"
              >
                Boarding pass PDF
              </a>
            </div>
          ))}
        </div>
      )}

      {/* pending pax */}
      {!allDone && segment.open && (
        <div className="mt-3 space-y-2">
          {pending.map((p) => (
            <div key={p.booking_passenger_id} className="rounded-lg border border-line p-3">
              <div className="flex flex-wrap items-center gap-2">
                <p className="text-sm font-bold text-ink">
                  {p.first_name} {p.last_name}
                  <span className="ml-1 text-xs font-semibold text-ink-soft">{p.type}</span>
                </p>
                {p.type !== "INF" && (
                  <button
                    type="button"
                    onClick={loadGrid}
                    className="text-xs font-bold text-navy-700 underline"
                  >
                    {picks[p.booking_passenger_id] != null
                      ? `Seat ${grid?.find((c) => c.id === picks[p.booking_passenger_id])?.label ?? "picked"}`
                      : "Choose seat (or auto-assign)"}
                  </button>
                )}
                {p.type === "INF" && (
                  <span className="text-xs text-ink-soft">travels on adult&apos;s lap</span>
                )}
                <button
                  type="button"
                  disabled={busy}
                  onClick={() => { void submit(p); }}
                  className="ml-auto rounded-lg bg-navy-900 px-3 py-1.5 text-xs font-bold text-white disabled:opacity-50"
                >
                  {busy ? "…" : "Check in"}
                </button>
              </div>
              {p.document_no == null && p.type !== "INF" && (
                <input
                  value={docs[p.booking_passenger_id] ?? ""}
                  onChange={(e) => { setDocs((d) => ({ ...d, [p.booking_passenger_id]: e.target.value })); }}
                  placeholder="Passport / ID number (required for the pass)"
                  className="mt-2 w-full rounded-lg border border-line px-3 py-2 text-sm outline-none"
                />
              )}
            </div>
          ))}

          {/* seat mini-grid */}
          {open && grid !== null && (
            <div className="rounded-lg bg-surface p-3">
              <p className="mb-2 text-xs font-semibold text-ink-soft">
                Pick a seat — applies to the next passenger you check in. Outlined = held for your booking.
              </p>
              <div className="space-y-1">
                {rows.map((rn) => (
                  <div key={rn} className="flex items-center gap-1">
                    <span className="w-6 text-right text-[10px] text-ink-soft">{rn}</span>
                    {grid.filter((c) => c.row === rn).sort((a, b) => a.col - b.col).map((c) => {
                      const selectable = c.state === "available" || c.state === "held_own";
                      const pickedBy = Object.entries(picks).find(([, id]) => id === c.id)?.[0];
                      return (
                        <button
                          key={c.id}
                          type="button"
                          disabled={!selectable}
                          title={`${c.label ?? "—"} ${c.state}`}
                          onClick={() => {
                            const target = pending.find((p) => p.type !== "INF" && picks[p.booking_passenger_id] == null)
                              ?? pending.find((p) => p.type !== "INF");
                            if (target == null) return;
                            setPicks((pk) => ({ ...pk, [target.booking_passenger_id]: c.id }));
                          }}
                          className={`h-7 w-7 rounded text-[9px] font-bold ${
                            pickedBy != null
                              ? "bg-navy-900 text-white"
                              : c.state === "held_own"
                                ? "border-2 border-navy-700 text-navy-900"
                                : c.state === "available"
                                  ? "border border-line bg-white hover:border-navy-700"
                                  : "bg-slate-300 text-slate-500"
                          }`}
                        >
                          {c.label?.replace(String(rn), "")}
                        </button>
                      );
                    })}
                  </div>
                ))}
              </div>
            </div>
          )}
        </div>
      )}

      {!segment.open && !allDone && (
        <p className="mt-3 text-sm text-ink-soft">
          Check-in opens <strong>{localTime(segment.opens_at)}</strong> and closes{" "}
          <strong>{localTime(segment.closes_at)}</strong>.
        </p>
      )}
    </div>
  );
}
