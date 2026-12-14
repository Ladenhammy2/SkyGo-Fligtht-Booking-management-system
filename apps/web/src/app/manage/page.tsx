"use client";

import { Suspense, useCallback, useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import {
  manageLookup, manageSendOtp, manageVerifyOtp, manageContacts,
  manageAssistance, manageSeats, manageChangeQuote, manageChange,
  manageRefundability, manageCancel, manageAncillaries,
  manageAncillaryVoid, manageAncillaryRefund, getSeatMap, getExtras,
  searchFlights, documentUrl,
  manageDisruption, manageDisruptionRebook, manageDisruptionRefund,
  type Booking, type ChangeQuote, type Refundability,
  type SeatMap, type Extra, type SearchLeg, type AncillaryItem,
  type DisruptionOffer,
} from "@/lib/api";
import { money, localTime, fareTerms } from "@/lib/api";
import ExtrasCatalogue from "@/components/extras-catalogue";
import CheckinSection from "@/components/checkin-section";

const SENSITIVE = "A verification code is required — confirm it with the code we emailed you.";

function Chip({ children, tone = "slate" }: { children: React.ReactNode; tone?: "slate" | "gold" | "green" | "red" }) {
  const cls = {
    slate: "bg-slate-100 text-slate-700",
    gold: "bg-gold-100 text-gold-700",
    green: "bg-emerald-100 text-emerald-700",
    red: "bg-rose-100 text-rose-700",
  }[tone];
  return <span className={`rounded-full px-2.5 py-0.5 text-xs font-bold ${cls}`}>{children}</span>;
}

export default function ManagePage() {
  return (
    <Suspense>
      <Manage />
    </Suspense>
  );
}

function Manage() {
  const params = useSearchParams();
  const [pnr, setPnr] = useState(params.get("pnr") ?? "");
  const [surname, setSurname] = useState(params.get("surname") ?? "");
  const [booking, setBooking] = useState<Booking | null>(null);
  const [err, setErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  // OTP step-up state
  const [otpSent, setOtpSent] = useState(false);
  const [otpCode, setOtpCode] = useState("");
  const [manageToken, setManageToken] = useState<string | null>(null);

  const [editContacts, setEditContacts] = useState(false);
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [assistanceFor, setAssistanceFor] = useState<number | null>(null);
  const [assistanceVal, setAssistanceVal] = useState("");

  const [seatLeg, setSeatLeg] = useState<number | null>(null);
  const [seatMap, setSeatMap] = useState<SeatMap | null>(null);
  const [seatPick, setSeatPick] = useState<number[]>([]);

  const [extras, setExtras] = useState<Extra[] | null>(null);
  const [extrasOpen, setExtrasOpen] = useState(false);
  const [extraItems, setExtraItems] = useState<AncillaryItem[]>([]);

  const [changeLeg, setChangeLeg] = useState<number | null>(null);
  const [changeDate, setChangeDate] = useState("");
  const [changeOptions, setChangeOptions] = useState<SearchLeg[] | null>(null);
  const [changeSel, setChangeSel] = useState<{ flight_id: number; class_id: number } | null>(null);
  const [quote, setQuote] = useState<ChangeQuote | null>(null);

  const [refundCap, setRefundCap] = useState<Refundability | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [disruption, setDisruption] = useState<DisruptionOffer | null>(null);
  const [disruptionSel, setDisruptionSel] = useState<number | null>(null);

  const token = booking?.access_token ?? "";
  const confirmed = booking?.status === "confirmed" || booking?.status === "payment_pending";

  const run = useCallback(async (fn: () => Promise<void>) => {
    setBusy(true); setErr(null);
    try { await fn(); } catch (e) { setErr(e instanceof Error ? e.message : "Something went wrong."); }
    finally { setBusy(false); }
  }, []);

  const lookup = () => run(async () => {
    const b = await manageLookup(pnr.trim().toUpperCase(), surname.trim());
    setBooking(b); setEmail(b.contact_email); setPhone(b.contact_phone ?? "");
    setDisruption(await manageDisruption(b.pnr, b.access_token).catch(() => null));
  });

  const verify = () => run(async () => {
    const t = await manageVerifyOtp(pnr.trim().toUpperCase(), surname.trim(), otpCode.trim());
    setManageToken(t); setOtpSent(false); setOtpCode("");
    setNotice("Verified — sensitive actions unlocked for 60 minutes.");
  });

  const needVerify = !manageToken;

  // provider hand-off — the sim page forwards pnr+token to its return
  // link, so the redirect URL must carry them (same as checkout)
  const payReturn = (url: string) => {
    if (!booking) return url;
    const sep = url.includes("?") ? "&" : "?";
    return `${url}${sep}pnr=${encodeURIComponent(booking.pnr)}&token=${encodeURIComponent(token)}`;
  };

  return (
    <main className="flex-1 bg-surface pt-24">
      <div className="mx-auto max-w-3xl px-5 pb-24">
        <p className="text-xs font-semibold uppercase tracking-[0.25em] text-gold-500">Your trip</p>
        <h1 className="mt-2 font-display text-5xl font-black text-ink">Manage booking</h1>

        {!booking && (
          <form
            className="mt-8 space-y-4 rounded-2xl border border-line bg-white p-6 shadow-sm"
            onSubmit={(e) => { e.preventDefault(); void lookup(); }}
          >
            <label className="field-card">
              <span className="field-label">Booking reference</span>
              <input
                value={pnr}
                onChange={(e) => { setPnr(e.target.value.toUpperCase()); }}
                placeholder="e.g. KX7Q2P" maxLength={6} required
                className="bg-transparent text-base font-bold uppercase tracking-widest outline-none"
              />
            </label>
            <label className="field-card">
              <span className="field-label">Surname</span>
              <input
                value={surname}
                onChange={(e) => { setSurname(e.target.value); }}
                placeholder="As on your ticket" required
                className="bg-transparent text-base font-semibold outline-none"
              />
            </label>
            <button
              type="submit" disabled={busy}
              className="w-full rounded-xl bg-navy-900 py-3 text-sm font-bold text-white disabled:opacity-60"
            >
              {busy ? "Looking up…" : "Find my booking"}
            </button>
            {err && <p className="text-sm font-semibold text-rose-600">{err}</p>}
          </form>
        )}

        {booking && (
          <div className="mt-8 space-y-5">
            {/* header */}
            <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-line bg-white p-6 shadow-sm">
              <div className="mr-auto">
                <p className="font-mono text-2xl font-black tracking-widest text-navy-900">{booking.pnr}</p>
                <p className="text-sm text-ink-soft">{booking.contact_email}</p>
              </div>
              <Chip tone={booking.status === "confirmed" ? "green" : booking.status === "cancelled" ? "red" : "gold"}>
                {booking.status.replaceAll("_", " ")}
              </Chip>
              <Chip tone={booking.payment_status === "paid" ? "green" : booking.payment_status === "refunded" ? "red" : "slate"}>
                {booking.payment_status.replaceAll("_", " ")}
              </Chip>
              <p className="text-lg font-black text-ink">{money(booking.total_minor, booking.currency_code)}</p>
            </div>

            {err && <p className="rounded-xl bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-700">{err}</p>}
            {notice && <p className="rounded-xl bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-700">{notice}</p>}

            {/* disruption banner */}
            {disruption && (
              <section className="rounded-2xl border border-rose-200 bg-rose-50 p-6 shadow-sm">
                <div className="flex flex-wrap items-center gap-2">
                  <Chip tone="red">
                    {disruption.kind === "cancel" ? "Flight cancelled" : `Delayed ${disruption.delay_minutes ?? 0} min`}
                  </Chip>
                  <p className="text-sm font-bold text-rose-900">
                    {disruption.flight.flight_number}
                    {disruption.flight.origin !== null && ` · ${disruption.flight.origin}→${disruption.flight.destination}`}
                    {disruption.flight.est_dep_at_utc !== null && ` · new departure ${localTime(disruption.flight.est_dep_at_utc)}`}
                  </p>
                </div>
                {disruption.reason !== null && (
                  <p className="mt-1 text-sm text-rose-800">{disruption.reason}</p>
                )}
                {disruption.resolvable ? (
                  <div className="mt-4 space-y-3">
                    <p className="text-sm font-semibold text-rose-900">
                      We can move you to another flight at no cost, or refund{" "}
                      {money(disruption.refundable_minor, booking.currency_code)}.
                    </p>
                    {disruption.options.length > 0 && (
                      <div className="space-y-2">
                        {disruption.options.map((o) => (
                          <label
                            key={o.flight_id}
                            className={`flex cursor-pointer flex-wrap items-center gap-3 rounded-xl border bg-white p-4 ${
                              disruptionSel === o.flight_id ? "border-navy-700 ring-2 ring-navy-200" : "border-line"
                            }`}
                          >
                            <input
                              type="radio"
                              name="disruption-flight"
                              className="accent-navy-700"
                              checked={disruptionSel === o.flight_id}
                              onChange={() => { setDisruptionSel(o.flight_id); }}
                            />
                            <span className="font-black text-navy-900">{o.flight_number}</span>
                            <span className="text-sm text-ink-soft">
                              {o.origin}→{o.destination} · {localTime(o.dep_at_utc)} → {localTime(o.arr_at_utc)}
                            </span>
                            <span className="ml-auto text-xs font-bold text-emerald-700">
                              {o.available} seats · free move
                            </span>
                          </label>
                        ))}
                      </div>
                    )}
                    <div className="flex flex-wrap gap-2">
                      <button
                        type="button"
                        disabled={busy || disruptionSel === null || needVerify}
                        className="rounded-xl bg-navy-900 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50"
                        onClick={() => run(async () => {
                          if (disruptionSel === null) return;
                          const r = await manageDisruptionRebook(booking.pnr, token, manageToken!, disruptionSel);
                          setBooking(r.booking); setDisruption(null);
                          setNotice("Rebooked — your updated itinerary is below. New documents are on the way.");
                        })}
                      >
                        {needVerify ? "Verify to rebook" : "Move me (free)"}
                      </button>
                      <button
                        type="button"
                        disabled={busy || needVerify}
                        className="rounded-xl border border-rose-300 bg-white px-4 py-2.5 text-sm font-bold text-rose-700 disabled:opacity-50"
                        onClick={() => run(async () => {
                          if (!window.confirm(`Refund ${money(disruption.refundable_minor, booking.currency_code)} and cancel this booking?`)) return;
                          const r = await manageDisruptionRefund(booking.pnr, token, manageToken!, "provider");
                          setBooking(r.booking); setDisruption(null);
                          setNotice(r.refund
                            ? `Refund ${money(r.refund.amount_minor, booking.currency_code)} issued (${r.refund.reference}).`
                            : "Booking cancelled.");
                        })}
                      >
                        Refund to card
                      </button>
                      <button
                        type="button"
                        disabled={busy || needVerify}
                        className="rounded-xl border border-rose-300 bg-white px-4 py-2.5 text-sm font-bold text-rose-700 disabled:opacity-50"
                        onClick={() => run(async () => {
                          const r = await manageDisruptionRefund(booking.pnr, token, manageToken!, "voucher");
                          setBooking(r.booking); setDisruption(null);
                          setNotice(r.refund
                            ? `Travel voucher issued (${r.refund.reference}) — check your email.`
                            : "Booking cancelled.");
                        })}
                      >
                        Take a voucher
                      </button>
                    </div>
                  </div>
                ) : (
                  <p className="mt-3 text-sm text-rose-800">
                    This disruption has been resolved — your itinerary below is current.
                  </p>
                )}
              </section>
            )}

            {/* OTP step-up */}
            {needVerify && confirmed && (
              <div className="rounded-2xl border border-amber-200 bg-amber-50 p-5">
                <p className="text-sm font-bold text-amber-900">
                  {SENSITIVE}
                </p>
                {!otpSent ? (
                  <button
                    type="button" disabled={busy}
                    className="mt-3 rounded-lg bg-amber-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60"
                    onClick={() => run(async () => {
                      await manageSendOtp(booking.pnr, surname.trim());
                      setOtpSent(true); setNotice("Code sent — check your email.");
                    })}
                  >
                    Email me a code
                  </button>
                ) : (
                  <div className="mt-3 flex gap-2">
                    <input
                      value={otpCode}
                      onChange={(e) => { setOtpCode(e.target.value); }}
                      placeholder="6-digit code" maxLength={6} inputMode="numeric"
                      className="w-36 rounded-lg border border-amber-300 bg-white px-3 py-2 text-center font-mono font-bold tracking-widest outline-none"
                    />
                    <button
                      type="button" disabled={busy || otpCode.length !== 6}
                      className="rounded-lg bg-amber-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60"
                      onClick={() => void verify()}
                    >
                      Verify
                    </button>
                  </div>
                )}
              </div>
            )}

            {/* itinerary */}
            <section className="rounded-2xl border border-line bg-white p-6 shadow-sm">
              <h2 className="text-lg font-black text-ink">Itinerary</h2>
              <div className="mt-4 space-y-3">
                {booking.segments.map((s) => (
                  <div key={s.id} className="rounded-xl border border-line p-4">
                    <div className="flex flex-wrap items-center gap-2">
                      <p className="font-black text-navy-900">{s.flight.route.origin.iata_code} → {s.flight.route.destination.iata_code}</p>
                      <Chip>{s.flight.flight_number}</Chip>
                      <Chip>{s.booking_class?.code ?? "—"}</Chip>
                      <p className="ml-auto text-sm font-semibold text-ink-soft">
                        {s.flight.flight_date} · {localTime(s.flight.dep_at_utc, s.flight.route.origin.timezone)}
                      </p>
                    </div>
                    <p className="mt-1 text-xs text-ink-soft">
                      Seats: {s.hold?.seats.map((x) => x.number).join(", ") || "not selected"}
                    </p>
                    {s.booking_class && (
                      <p className="mt-1 text-xs text-ink-soft">
                        <span className="font-bold text-ink">{s.booking_class.name}:</span>{" "}
                        {fareTerms(s.booking_class.rules, booking.currency_code)}
                      </p>
                    )}
                  </div>
                ))}
              </div>
              <p className="mt-3 text-xs text-ink-soft">
                Need to change or cancel?{" "}
                <Link href="/info/fares" className="font-bold text-navy-700 hover:underline">
                  Check your fare terms
                </Link>{" "}
                ·{" "}
                <Link href="/info/contact" className="font-bold text-navy-700 hover:underline">
                  24/7 support
                </Link>
              </p>

              {/* documents */}
              <Documents pnr={booking.pnr} token={token} />
            </section>

            {/* check-in */}
            {confirmed && (
              <CheckinSection pnr={booking.pnr} token={token} />
            )}

            {/* passengers */}
            <section className="rounded-2xl border border-line bg-white p-6 shadow-sm">
              <h2 className="text-lg font-black text-ink">Travellers</h2>
              <div className="mt-3 divide-y divide-line">
                {booking.passengers.map((p) => (
                  <div key={p.id ?? p.seq} className="flex flex-wrap items-center gap-3 py-3">
                    <p className="font-bold text-ink">
                      {p.title ? `${p.title} ` : ""}{p.first_name} {p.last_name}
                    </p>
                    <Chip>{p.type}</Chip>
                    {p.assistance && <Chip tone="gold">{p.assistance}</Chip>}
                    {confirmed && p.id != null && (
                      <button
                        type="button"
                        className="ml-auto text-sm font-bold text-navy-700 underline"
                        onClick={() => { setAssistanceFor(p.id!); setAssistanceVal(p.assistance ?? ""); }}
                      >
                        Assistance
                      </button>
                    )}
                  </div>
                ))}
              </div>
              {assistanceFor != null && (
                <form
                  className="mt-3 flex gap-2"
                  onSubmit={(e) => { e.preventDefault(); void run(async () => {
                    await manageAssistance(booking.pnr, token, {
                      passenger_id: assistanceFor, assistance: assistanceVal.trim() || null,
                    });
                    setBooking(await manageLookup(booking.pnr, surname.trim()));
                    setAssistanceFor(null); setNotice("Assistance saved.");
                  }); }}
                >
                  <input
                    value={assistanceVal}
                    onChange={(e) => { setAssistanceVal(e.target.value); }}
                    placeholder="e.g. WCHR, UMNR, VGML" maxLength={200}
                    className="flex-1 rounded-lg border border-line px-3 py-2 text-sm outline-none"
                  />
                  <button type="submit" disabled={busy} className="rounded-lg bg-navy-900 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">Save</button>
                  <button type="button" onClick={() => { setAssistanceFor(null); }} className="rounded-lg px-3 py-2 text-sm font-bold text-ink-soft">Cancel</button>
                </form>
              )}
            </section>

            {/* contacts */}
            <section className="rounded-2xl border border-line bg-white p-6 shadow-sm">
              <div className="flex items-center justify-between">
                <h2 className="text-lg font-black text-ink">Contact</h2>
                {confirmed && !editContacts && (
                  <button type="button" className="text-sm font-bold text-navy-700 underline" onClick={() => { setEditContacts(true); }}>
                    Edit
                  </button>
                )}
              </div>
              {!editContacts ? (
                <p className="mt-2 text-sm text-ink-soft">{booking.contact_email}{booking.contact_phone ? ` · ${booking.contact_phone}` : ""}</p>
              ) : (
                <form
                  className="mt-3 space-y-2"
                  onSubmit={(e) => { e.preventDefault(); void run(async () => {
                    setBooking(await manageContacts(booking.pnr, token, {
                      contact_email: email.trim(), contact_phone: phone.trim() || undefined,
                    }));
                    setEditContacts(false); setNotice("Contact details saved.");
                  }); }}
                >
                  <input value={email} onChange={(e) => { setEmail(e.target.value); }} type="email" required className="w-full rounded-lg border border-line px-3 py-2 text-sm outline-none" />
                  <input value={phone} onChange={(e) => { setPhone(e.target.value); }} placeholder="Phone (optional)" className="w-full rounded-lg border border-line px-3 py-2 text-sm outline-none" />
                  <div className="flex gap-2">
                    <button type="submit" disabled={busy} className="rounded-lg bg-navy-900 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">Save</button>
                    <button type="button" onClick={() => { setEditContacts(false); }} className="rounded-lg px-3 py-2 text-sm font-bold text-ink-soft">Cancel</button>
                  </div>
                </form>
              )}
            </section>

            {/* seats */}
            {confirmed && (
              <section className="rounded-2xl border border-line bg-white p-6 shadow-sm">
                <h2 className="text-lg font-black text-ink">Seats</h2>
                {booking.segments.map((s) => (
                  <div key={s.id} className="mt-3">
                    <div className="flex items-center justify-between">
                      <p className="text-sm font-bold text-ink">
                        {s.flight.route.origin.iata_code} → {s.flight.route.destination.iata_code}:{" "}
                        {s.hold?.seats.map((x) => x.number).join(", ") || "none"}
                      </p>
                      {seatLeg !== s.leg && (
                        <button
                          type="button"
                          className="text-sm font-bold text-navy-700 underline"
                          onClick={() => run(async () => {
                            const map = await getSeatMap(booking.pnr, token, s.leg);
                            setSeatLeg(s.leg); setSeatMap(map); setSeatPick([]);
                          })}
                        >
                          Change
                        </button>
                      )}
                    </div>
                    {seatLeg === s.leg && seatMap && (
                      <SeatPicker
                        map={seatMap}
                        pick={seatPick}
                        qty={(booking.pax.ADT ?? 0) + (booking.pax.CHD ?? 0)}
                        onPick={setSeatPick}
                        onSave={() => run(async () => {
                          setBooking(await manageSeats(booking.pnr, token, s.leg, seatPick));
                          setSeatLeg(null); setSeatMap(null); setNotice("Seats updated.");
                        })}
                        onClose={() => { setSeatLeg(null); setSeatMap(null); }}
                        busy={busy}
                      />
                    )}
                  </div>
                ))}
              </section>
            )}

            {/* flight change */}
            {confirmed && (
              <section className="rounded-2xl border border-line bg-white p-6 shadow-sm">
                <h2 className="text-lg font-black text-ink">Change flight</h2>
                {booking.segments.map((s) => (
                  <div key={s.id} className="mt-3 rounded-xl border border-line p-4">
                    <div className="flex flex-wrap items-center gap-3">
                      <p className="text-sm font-bold text-ink">
                        {s.flight.route.origin.iata_code} → {s.flight.route.destination.iata_code} · {s.flight.flight_number}
                      </p>
                      {changeLeg !== s.leg && (
                        <button
                          type="button" disabled={needVerify}
                          title={needVerify ? SENSITIVE : undefined}
                          className="ml-auto text-sm font-bold text-navy-700 underline disabled:opacity-40 disabled:no-underline"
                          onClick={() => { setChangeLeg(s.leg); setChangeOptions(null); setChangeSel(null); setQuote(null); }}
                        >
                          Change this flight
                        </button>
                      )}
                    </div>
                    {changeLeg === s.leg && (
                      <ChangeFlow
                        seg={s}
                        date={changeDate} setDate={setChangeDate}
                        options={changeOptions} sel={changeSel}
                        quote={quote}
                        busy={busy}
                        onSearch={() => run(async () => {
                          const r = await searchFlights({
                            origin: s.flight.route.origin.iata_code,
                            destination: s.flight.route.destination.iata_code,
                            date: changeDate,
                            pax: booking.pax,
                          });
                          setChangeOptions(r.data.outbound); setChangeSel(null); setQuote(null);
                        })}
                        onQuote={(flightId, classId) => run(async () => {
                          setQuote(await manageChangeQuote(booking.pnr, token, {
                            leg: s.leg, flight_id: flightId, booking_class_id: classId,
                          }));
                          setChangeSel({ flight_id: flightId, class_id: classId });
                        })}
                        onApply={() => run(async () => {
                          if (!changeSel || !manageToken) return;
                          const r = await manageChange(booking.pnr, token, manageToken, {
                            leg: s.leg, flight_id: changeSel.flight_id, booking_class_id: changeSel.class_id,
                          });
                          setBooking(r.booking); setChangeLeg(null); setQuote(null);
                          if (r.payment?.redirect_url) {
                            window.location.href = payReturn(r.payment.redirect_url);
                            return;
                          }
                          if (r.refund) {
                            setNotice(`Changed — refund ${money(r.refund.amount_minor, booking.currency_code)} issued (${r.refund.reference}).`);
                          } else {
                            setNotice("Flight changed.");
                          }
                        })}
                        onClose={() => { setChangeLeg(null); setChangeOptions(null); setChangeSel(null); setQuote(null); }}
                      />
                    )}
                  </div>
                ))}
              </section>
            )}

            {/* extras */}
            {confirmed && (
              <section className="rounded-2xl border border-line bg-white p-6 shadow-sm">
                <div className="flex items-center justify-between">
                  <h2 className="text-lg font-black text-ink">Extras</h2>
                  {!extrasOpen && (
                    <button
                      type="button" disabled={needVerify}
                      title={needVerify ? SENSITIVE : undefined}
                      className="text-sm font-bold text-navy-700 underline disabled:opacity-40 disabled:no-underline"
                      onClick={() => run(async () => {
                        setExtras(await getExtras(booking.pnr, token));
                        setExtrasOpen(true);
                      })}
                    >
                      Add extras
                    </button>
                  )}
                </div>
                {booking.ancillaries.length > 0 && (
                  <ul className="mt-2 space-y-1.5 text-sm text-ink-soft">
                    {booking.ancillaries.map((a) => (
                      <li key={a.id} className="flex flex-wrap items-center justify-between gap-2">
                        <span className={a.status === "issued" || a.status === "pending" ? "" : "line-through opacity-60"}>
                          {a.qty}× {a.name ?? a.code}
                          {a.booking_passenger_id && (
                            <span className="text-xs"> · {booking.passengers.find((p) => p.id === a.booking_passenger_id)?.first_name ?? "pax"}</span>
                          )}
                          {" — "}{money(a.total_minor, booking.currency_code)}
                          {a.emd_number && <span className="ml-1 font-mono text-xs text-ink-soft">[{a.emd_number}]</span>}
                        </span>
                        <span className="flex items-center gap-2">
                          {a.status !== "issued" && a.status !== "pending" && (
                            <Chip tone={a.status === "refunded" ? "gold" : "red"}>{a.status}</Chip>
                          )}
                          {a.status === "issued" && !needVerify && (
                            <>
                              <button
                                type="button" disabled={busy}
                                className="text-xs font-bold text-navy-700 underline disabled:opacity-40"
                                onClick={() => run(async () => {
                                  if (!manageToken) return;
                                  const r = await manageAncillaryVoid(booking.pnr, token, manageToken, a.id);
                                  setBooking(r.booking);
                                  setNotice(r.refund
                                    ? `EMD voided — ${money(r.refund.amount_minor, booking.currency_code)} refunded.`
                                    : "EMD voided.");
                                })}
                              >
                                Void
                              </button>
                              <button
                                type="button" disabled={busy}
                                className="text-xs font-bold text-rose-600 underline disabled:opacity-40"
                                onClick={() => run(async () => {
                                  if (!manageToken) return;
                                  const r = await manageAncillaryRefund(booking.pnr, token, manageToken, a.id);
                                  setBooking(r.booking);
                                  setNotice(r.refund
                                    ? `EMD refunded — ${money(r.refund.amount_minor, booking.currency_code)} (${r.refund.reference}).`
                                    : "EMD refunded.");
                                })}
                              >
                                Refund
                              </button>
                            </>
                          )}
                        </span>
                      </li>
                    ))}
                  </ul>
                )}
                {extrasOpen && extras && booking && (
                  <div className="mt-3">
                    <ExtrasCatalogue
                      extras={extras}
                      booking={booking}
                      currency={booking.currency_code}
                      onChange={(items) => setExtraItems(items)}
                    />
                    <div className="mt-3 flex gap-2">
                      <button
                        type="button" disabled={busy || extraItems.length === 0}
                        onClick={() => run(async () => {
                          if (!manageToken) return;
                          const r = await manageAncillaries(booking.pnr, token, manageToken, extraItems);
                          setBooking(r.booking); setExtrasOpen(false); setExtraItems([]);
                          if (r.payment?.redirect_url) {
                            window.location.href = payReturn(r.payment.redirect_url);
                            return;
                          }
                          setNotice("Extras added.");
                        })}
                        className="rounded-lg bg-navy-900 px-4 py-2 text-sm font-bold text-white disabled:opacity-40"
                      >
                        Add & pay
                      </button>
                      <button
                        type="button" onClick={() => { setExtrasOpen(false); setExtraItems([]); }}
                        className="text-sm font-bold text-ink-soft"
                      >
                        Close
                      </button>
                    </div>
                  </div>
                )}
              </section>
            )}

            {/* cancel */}
            {confirmed && (
              <section className="rounded-2xl border border-rose-200 bg-white p-6 shadow-sm">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <h2 className="text-lg font-black text-ink">Cancel booking</h2>
                    {!refundCap && (
                      <button
                        type="button"
                        className="mt-1 text-sm font-bold text-navy-700 underline"
                        onClick={() => run(async () => {
                          setRefundCap(await manageRefundability(booking.pnr, token));
                        })}
                      >
                        Check refund amount
                      </button>
                    )}
                    {refundCap && (
                      <p className="mt-1 text-sm text-ink-soft">
                        Refund: {money(refundCap.rule_refundable || refundCap.within_24h
                          ? refundCap.refundable_minor - refundCap.fee_minor
                          : 0, refundCap.currency)}
                        {refundCap.fee_minor > 0 && ` (fee ${money(refundCap.fee_minor, refundCap.currency)})`}
                        {!refundCap.rule_refundable && !refundCap.within_24h && " — this fare is non-refundable."}
                      </p>
                    )}
                  </div>
                  <button
                    type="button" disabled={needVerify || busy}
                    title={needVerify ? SENSITIVE : undefined}
                    className="rounded-lg bg-rose-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-40"
                    onClick={() => run(async () => {
                      if (!manageToken) return;
                      if (!window.confirm(`Cancel booking ${booking.pnr}? This cannot be undone.`)) return;
                      const r = await manageCancel(booking.pnr, token, manageToken, "self-serve cancel");
                      setBooking(r.booking);
                      setNotice(r.refund
                        ? `Cancelled — refund ${money(r.refund.amount_minor, booking.currency_code)} issued (${r.refund.reference}).`
                        : "Cancelled — no refund due under the fare rules.");
                    })}
                  >
                    Cancel booking
                  </button>
                </div>
              </section>
            )}
          </div>
        )}
      </div>
    </main>
  );
}

// ---------------------------------------------------------------------------

function Documents({ pnr, token }: { pnr: string; token: string }) {
  const [docs, setDocs] = useState<{ id: number; kind: string }[] | null>(null);
  const load = () => {
    void import("@/lib/api").then(async (api) => {
      setDocs(await api.getDocuments(pnr, token));
    });
  };
  return (
    <div className="mt-4">
      {!docs ? (
        <button type="button" onClick={load} className="text-sm font-bold text-navy-700 underline">
          Show documents
        </button>
      ) : docs.length === 0 ? (
        <p className="text-sm text-ink-soft">Documents are being prepared — check back shortly.</p>
      ) : (
        <div className="flex flex-wrap gap-2">
          {docs.map((d) => (
            <a
              key={d.id}
              href={documentUrl(pnr, token, d.kind)}
              target="_blank" rel="noreferrer"
              className="rounded-lg border border-line px-3 py-2 text-sm font-bold text-navy-700"
            >
              {d.kind.replaceAll("_", " ")}
            </a>
          ))}
        </div>
      )}
    </div>
  );
}

function SeatPicker({ map, pick, qty, onPick, onSave, onClose, busy }: {
  map: SeatMap; pick: number[]; qty: number;
  onPick: (ids: number[]) => void; onSave: () => void; onClose: () => void; busy: boolean;
}) {
  const mine = new Set(map.selected ?? []);
  const seats = map.seats ?? [];
  return (
    <div className="mt-3 rounded-xl border border-line p-4" role="group" aria-label="seat-map">
      <div className="grid max-w-xs grid-cols-6 gap-1">
        {seats.map((s) => {
          const isTaken = s.status !== "available" && !mine.has(s.id);
          const picked = pick.includes(s.id);
          return (
            <button
              key={s.id}
              type="button"
              disabled={isTaken || busy || (!picked && pick.length >= qty)}
              onClick={() => {
                onPick(picked ? pick.filter((x) => x !== s.id) : [...pick, s.id]);
              }}
              className={`rounded-md py-2 text-xs font-bold ${
                picked ? "bg-navy-900 text-white"
                  : isTaken ? "bg-slate-100 text-slate-300"
                  : "bg-slate-200 text-slate-700 hover:bg-navy-100"
              }`}
            >
              {s.number}
            </button>
          );
        })}
      </div>
      <div className="mt-3 flex items-center gap-2">
        <button
          type="button" disabled={busy || pick.length !== qty}
          onClick={onSave}
          className="rounded-lg bg-navy-900 px-4 py-2 text-sm font-bold text-white disabled:opacity-40"
        >
          Save seats ({pick.length}/{qty})
        </button>
        <button type="button" onClick={onClose} className="text-sm font-bold text-ink-soft">Close</button>
      </div>
    </div>
  );
}

function ChangeFlow({ seg, date, setDate, options, sel, quote, busy, onSearch, onQuote, onApply, onClose }: {
  seg: Booking["segments"][number];
  date: string; setDate: (v: string) => void;
  options: SearchLeg[] | null;
  sel: { flight_id: number; class_id: number } | null;
  quote: ChangeQuote | null; busy: boolean;
  onSearch: () => void;
  onQuote: (flightId: number, classId: number) => void;
  onApply: () => void;
  onClose: () => void;
}) {
  const currentFlight = seg.flight.id;
  return (
    <div className="mt-3 border-t border-line pt-3">
      <div className="flex gap-2">
        <input
          type="date" value={date} onChange={(e) => { setDate(e.target.value); }}
          className="rounded-lg border border-line px-3 py-2 text-sm outline-none"
        />
        <button type="button" disabled={!date || busy} onClick={onSearch} className="rounded-lg bg-navy-900 px-4 py-2 text-sm font-bold text-white disabled:opacity-40">
          Search flights
        </button>
        <button type="button" onClick={onClose} className="text-sm font-bold text-ink-soft">Close</button>
      </div>
      {options && (
        <div className="mt-3 space-y-2">
          {options.filter((o) => o.flight.id !== currentFlight).length === 0 && (
            <p className="text-sm text-ink-soft">No other flights that day.</p>
          )}
          {options.filter((o) => o.flight.id !== currentFlight).map((o) => (
            <div key={o.flight.id} className="rounded-lg border border-line p-3">
              <div className="flex items-center justify-between">
                <p className="text-sm font-bold text-ink">
                  {o.flight.flight_number} · {localTime(o.flight.dep_at_utc, seg.flight.route.origin.timezone)} → {localTime(o.flight.arr_at_utc, seg.flight.route.destination.timezone)}
                </p>
                <p className="text-xs text-ink-soft">{o.flight.flight_date}</p>
              </div>
              <div className="mt-2 flex flex-wrap gap-2">
                {o.offers.map((of) => (
                  <button
                    key={of.booking_class.id}
                    type="button" disabled={busy}
                    onClick={() => onQuote(o.flight.id, of.booking_class.id)}
                    className={`rounded-lg border px-3 py-2 text-xs font-bold ${
                      sel?.flight_id === o.flight.id && sel?.class_id === of.booking_class.id
                        ? "border-navy-900 bg-navy-900 text-white"
                        : "border-line text-ink hover:border-navy-300"
                    }`}
                  >
                    {of.booking_class.name} · {money(of.total_minor, of.currency_code)}
                  </button>
                ))}
              </div>
            </div>
          ))}
        </div>
      )}
      {quote && (
        <div className="mt-3 rounded-lg bg-slate-50 p-3 text-sm">
          <p>
            Difference: <b>{money(quote.fare_diff_minor, quote.currency_code)}</b>
            {quote.change_fee_minor > 0 && <> + change fee <b>{money(quote.change_fee_minor, quote.currency_code)}</b></>}
          </p>
          <p className="mt-1 font-black">
            {quote.total_due_minor > 0
              ? `Pay ${money(quote.total_due_minor, quote.currency_code)}`
              : quote.total_due_minor < 0
                ? `Refund ${money(-quote.total_due_minor, quote.currency_code)}`
                : "No charge"}
          </p>
          <button
            type="button" disabled={busy} onClick={onApply}
            className="mt-2 rounded-lg bg-navy-900 px-4 py-2 text-sm font-bold text-white disabled:opacity-40"
          >
            Confirm change
          </button>
        </div>
      )}
    </div>
  );
}
