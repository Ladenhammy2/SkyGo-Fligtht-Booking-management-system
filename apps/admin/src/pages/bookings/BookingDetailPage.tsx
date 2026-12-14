import { useState } from "react";
import { Link, useParams } from "react-router-dom";
import { DateTimeText, MoneyText, StatusBadge } from "@skygo/ui";
import { ApiError } from "@/api/client";
import {
  useAddBookingNote,
  useAdminBooking,
  useAncillaryRefund,
  useAncillaryVoid,
  useBookingTimeline,
  useCancelBooking,
  useCaptureOffline,
  useRefundBooking,
  useRenamePassenger,
  useResendBooking,
  useVoidBooking,
} from "@/api/hooks";
import { useAuth } from "@/stores/auth";
import { Button, Card, ErrorText, Field, Input, Select } from "@/components/ui";

export default function BookingDetailPage() {
  const { id } = useParams<{ id: string }>();
  const bookingId = Number(id ?? 0) || null;
  const { hasPermission } = useAuth();

  const booking = useAdminBooking(bookingId);
  const timeline = useBookingTimeline(bookingId);
  const cancel = useCancelBooking(bookingId ?? 0);
  const voidBooking = useVoidBooking(bookingId ?? 0);
  const refund = useRefundBooking(bookingId ?? 0);
  const resend = useResendBooking(bookingId ?? 0);
  const addNote = useAddBookingNote(bookingId ?? 0);
  const rename = useRenamePassenger(bookingId ?? 0);
  const ancillaryVoid = useAncillaryVoid(bookingId ?? 0);
  const ancillaryRefund = useAncillaryRefund(bookingId ?? 0);
  const captureOffline = useCaptureOffline();

  const [err, setErr] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [reason, setReason] = useState("");
  const [refundAmount, setRefundAmount] = useState("");
  const [refundMethod, setRefundMethod] = useState("provider");
  const [noteBody, setNoteBody] = useState("");
  const [offlineNote, setOfflineNote] = useState("");
  const [renamePax, setRenamePax] = useState<number | null>(null);
  const [firstName, setFirstName] = useState("");
  const [lastName, setLastName] = useState("");

  const canUpdate = hasPermission("bookings.update");
  const canCancel = hasPermission("bookings.cancel");
  const canRefund =
    hasPermission("payments.refund") || hasPermission("refunds.process");
  const canVoid =
    hasPermission("tickets.void") || hasPermission("payments.refund");
  const canCapture = hasPermission("payments.capture");

  const b = booking.data;
  const onError = (e: unknown) => { setErr(e instanceof ApiError ? e.message : "Action failed."); };

  const money = (minor: number) => (
    <MoneyText minor={minor} currency={b?.currency_code ?? "USD"} />
  );

  if (booking.isPending) {
    return <p className="text-sm text-(--color-text-muted)">Loading…</p>;
  }
  if (!b) {
    return <p className="text-sm text-rose-600">Booking not found.</p>;
  }

  const confirmed = b.status === "confirmed";
  const cancellable = !["cancelled", "expired"].includes(b.status);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <Link to="/bookings" className="text-sm text-(--color-text-muted) hover:underline">
          ← Bookings
        </Link>
        <h1 className="text-2xl font-bold font-mono">{b.pnr}</h1>
        <StatusBadge status={b.status} />
        <StatusBadge status={b.payment_status} />
        <span className="text-lg font-bold">{money(b.total_minor)}</span>
      </div>

      <ErrorText>{err}</ErrorText>
      {notice && <p className="rounded-lg bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700">{notice}</p>}

      <div className="grid gap-4 lg:grid-cols-3">
        {/* left: itinerary + pax */}
        <div className="space-y-4 lg:col-span-2">
          <Card>
            <h2 className="text-lg font-bold">Itinerary</h2>
            <div className="mt-3 space-y-2">
              {(b.segments ?? []).map((s) => (
                <div key={s.id} className="rounded-lg border border-(--color-border) p-3">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-bold">
                      {s.flight.route.origin.iata_code} → {s.flight.route.destination.iata_code}
                    </span>
                    <StatusBadge status={s.flight.flight_number} />
                    <span className="text-xs text-(--color-text-muted)">
                      {s.booking_class?.code ?? ""} · {money(s.fare_minor)}
                    </span>
                    <span className="ml-auto text-sm">
                      {s.flight.flight_date}{" "}
                      <DateTimeText value={s.flight.dep_at_utc} mode="time" />
                    </span>
                  </div>
                  {s.hold?.seats && s.hold.seats.length > 0 && (
                    <p className="mt-1 text-xs text-(--color-text-muted)">
                      Seats: {s.hold.seats.map((x) => x.number).join(", ")}
                    </p>
                  )}
                </div>
              ))}
            </div>
          </Card>

          <Card>
            <h2 className="text-lg font-bold">Travellers</h2>
            <div className="mt-3 divide-y divide-(--color-border)">
              {(b.passengers ?? []).map((p) => (
                <div key={p.id ?? p.seq} className="flex flex-wrap items-center gap-3 py-2">
                  <span className="font-semibold">
                    {p.title ? `${p.title} ` : ""}{p.first_name} {p.last_name}
                  </span>
                  <StatusBadge status={p.type} />
                  {p.assistance && <span className="text-xs text-amber-700">{p.assistance}</span>}
                  {canUpdate && confirmed && p.id != null && (
                    <Button
                      type="button" variant="ghost"
                      onClick={() => {
                        setRenamePax(p.id);
                        setFirstName(p.first_name); setLastName(p.last_name);
                      }}
                    >
                      Correct name
                    </Button>
                  )}
                </div>
              ))}
            </div>
            {renamePax !== null && (
              <form
                className="mt-3 flex flex-wrap gap-2 border-t border-(--color-border) pt-3"
                onSubmit={(e) => {
                  e.preventDefault();
                  rename.mutate(
                    { passenger: renamePax, first_name: firstName, last_name: lastName },
                    {
                      onSuccess: () => { setRenamePax(null); setNotice("Name corrected."); },
                      onError,
                    },
                  );
                }}
              >
                <Input value={firstName} onChange={(e) => { setFirstName(e.target.value); }} placeholder="First name" />
                <Input value={lastName} onChange={(e) => { setLastName(e.target.value); }} placeholder="Last name" />
                <Button type="submit" disabled={rename.isPending}>Save</Button>
                <Button type="button" variant="ghost" onClick={() => { setRenamePax(null); }}>Cancel</Button>
              </form>
            )}
          </Card>

          <Card>
            <h2 className="text-lg font-bold">Contact</h2>
            <p className="mt-1 text-sm">{b.contact_email}{b.contact_phone ? ` · ${b.contact_phone}` : ""}</p>
            {(b.ancillaries ?? []).length > 0 && (
              <ul className="mt-3 space-y-2 text-sm">
                {(b.ancillaries ?? []).map((a) => (
                  <li key={a.id} className="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span>
                      {a.qty}× {a.name} — {money(a.total_minor)}
                    </span>
                    {a.status && (
                      <StatusBadge status={a.status} />
                    )}
                    {a.emd_number && (
                      <span className="font-mono text-xs text-(--color-text-muted)">{a.emd_number}</span>
                    )}
                    {canRefund && a.status === "issued" && (
                      <span className="ml-auto flex gap-1">
                        <Button
                          type="button" variant="ghost" disabled={ancillaryVoid.isPending}
                          onClick={() => {
                            if (!window.confirm(`Void EMD ${a.emd_number ?? ""}?`)) return;
                            ancillaryVoid.mutate(
                              { line: a.id },
                              { onSuccess: () => { setNotice("Ancillary voided."); }, onError },
                            );
                          }}
                        >
                          Void
                        </Button>
                        <Button
                          type="button" variant="ghost" disabled={ancillaryRefund.isPending}
                          onClick={() => {
                            if (!window.confirm(`Refund ${String(a.qty)}× ${a.name ?? "item"}?`)) return;
                            ancillaryRefund.mutate(
                              { line: a.id },
                              { onSuccess: () => { setNotice("Ancillary refunded."); }, onError },
                            );
                          }}
                        >
                          Refund
                        </Button>
                      </span>
                    )}
                  </li>
                ))}
              </ul>
            )}
          </Card>
        </div>

        {/* right: actions + timeline */}
        <div className="space-y-4">
          <Card>
            <h2 className="text-lg font-bold">Actions</h2>
            <Field label="Reason">
              <Input value={reason} onChange={(e) => { setReason(e.target.value); }} placeholder="optional" />
            </Field>
            <div className="mt-3 flex flex-wrap gap-2">
              {canCancel && cancellable && (
                <Button
                  type="button" variant="ghost"
                  disabled={cancel.isPending}
                  onClick={() => {
                    if (!window.confirm(`Cancel booking ${b.pnr}?`)) return;
                    cancel.mutate(
                      { reason: reason || undefined },
                      {
                        onSuccess: (r) => {
                          const rf = (r as { refund?: { reference: string; amount_minor: number } | null }).refund;
                          setNotice(rf
                            ? `Cancelled — refund ${rf.reference} issued.`
                            : "Cancelled.");
                        },
                        onError,
                      },
                    );
                  }}
                >
                  Cancel
                </Button>
              )}
              {canVoid && confirmed && (
                <Button
                  type="button" variant="ghost"
                  disabled={voidBooking.isPending}
                  title="24h window — full refund, no fee"
                  onClick={() => {
                    voidBooking.mutate(undefined, {
                      onSuccess: () => { setNotice("Voided — full refund issued."); },
                      onError,
                    });
                  }}
                >
                  Void (24h)
                </Button>
              )}
              {canUpdate && (
                <Button
                  type="button" variant="ghost"
                  disabled={resend.isPending}
                  onClick={() => {
                    resend.mutate(undefined, {
                      onSuccess: () => { setNotice("Itinerary + documents queued for resend."); },
                      onError,
                    });
                  }}
                >
                  Resend docs
                </Button>
              )}
            </div>
            {canRefund && (b.payment_status === "paid" || b.payment_status === "partially_refunded") && (
              <form
                className="mt-3 space-y-2 border-t border-(--color-border) pt-3"
                onSubmit={(e) => {
                  e.preventDefault();
                  refund.mutate(
                    {
                      amount_minor: refundAmount ? Math.round(Number(refundAmount) * 100) : undefined,
                      reason: reason || undefined,
                      method: refundMethod,
                    },
                    {
                      onSuccess: (r) => {
                        const d = r as { data?: { reference: string; staged: boolean } };
                        setNotice(d.data?.staged
                          ? `Refund ${d.data.reference} staged for approval.`
                          : `Refund ${d.data?.reference ?? ""} processed.`);
                      },
                      onError,
                    },
                  );
                }}
              >
                <div className="flex gap-2">
                  <Input
                    value={refundAmount}
                    onChange={(e) => { setRefundAmount(e.target.value); }}
                    placeholder="Amount (blank = rules)"
                    inputMode="decimal"
                  />
                  <Select
                    value={refundMethod}
                    onChange={(e) => { setRefundMethod(e.target.value); }}
                  >
                    {[
                      { value: "provider", label: "Provider" },
                      { value: "manual", label: "Manual" },
                      { value: "voucher", label: "Voucher" },
                    ].map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
                  </Select>
                </div>
                <Button type="submit" disabled={refund.isPending}>Issue refund</Button>
              </form>
            )}
            {canCapture && b.payment_status !== "paid" && (
              <div className="mt-3 space-y-2 border-t border-(--color-border) pt-3">
                <p className="text-xs font-semibold uppercase tracking-wide text-(--color-text-muted)">
                  Offline payment
                </p>
                <div className="flex gap-2">
                  <Input
                    value={offlineNote}
                    onChange={(e) => { setOfflineNote(e.target.value); }}
                    placeholder="Reference / note (optional)"
                  />
                  <Button
                    type="button"
                    disabled={captureOffline.isPending}
                    onClick={() => {
                      captureOffline.mutate(
                        { booking_id: b.id, note: offlineNote || undefined },
                        {
                          onSuccess: () => {
                            setOfflineNote("");
                            setNotice("Offline payment recorded — staged for approval.");
                          },
                          onError,
                        },
                      );
                    }}
                  >
                    {captureOffline.isPending ? "Recording…" : "Record"}
                  </Button>
                </div>
              </div>
            )}
          </Card>

          <Card>
            <h2 className="text-lg font-bold">Timeline</h2>
            <div className="mt-3 space-y-2">
              {(timeline.data?.events ?? []).map((e, i) => (
                <div key={i} className="text-sm">
                  <span className="font-semibold">{e.from ?? "—"} → {e.to}</span>
                  {e.reason && <span className="text-(--color-text-muted)"> · {e.reason}</span>}
                  <p className="text-xs text-(--color-text-muted)">
                    {e.actor ?? "system"}{e.at ? ` · ${new Date(e.at).toLocaleString()}` : ""}
                  </p>
                </div>
              ))}
              {(timeline.data?.refunds ?? []).map((r) => (
                <div key={r.reference} className="text-sm">
                  <span className="font-semibold">{r.reference}</span>{" "}
                  <StatusBadge status={r.status} />
                  <p className="text-xs text-(--color-text-muted)">
                    {r.kind}/{r.method} · {money(r.amount_minor)}
                    {r.voucher ? ` · voucher ${r.voucher}` : ""}
                  </p>
                </div>
              ))}
              {(timeline.data?.notes ?? []).map((n) => (
                <div key={n.id} className="text-sm">
                  <span className={n.kind === "system" ? "text-(--color-text-muted)" : "font-semibold"}>
                    {n.body}
                  </span>
                  <p className="text-xs text-(--color-text-muted)">
                    {n.user ?? n.kind}{n.at ? ` · ${new Date(n.at).toLocaleString()}` : ""}
                  </p>
                </div>
              ))}
            </div>
            {canUpdate && (
              <form
                className="mt-3 flex gap-2 border-t border-(--color-border) pt-3"
                onSubmit={(e) => {
                  e.preventDefault();
                  if (!noteBody.trim()) return;
                  addNote.mutate(
                    { body: noteBody.trim() },
                    { onSuccess: () => { setNoteBody(""); }, onError },
                  );
                }}
              >
                <Input
                  value={noteBody}
                  onChange={(e) => { setNoteBody(e.target.value); }}
                  placeholder="Add a note…"
                />
                <Button type="submit" disabled={addNote.isPending}>Add</Button>
              </form>
            )}
          </Card>
        </div>
      </div>
    </div>
  );
}
