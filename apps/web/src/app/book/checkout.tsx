"use client";

import { use, useCallback, useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import type {
  Booking,
  BookingDocument,
  Extra,
  Pax,
  PaymentMethod,
  SeatMap,
} from "@/lib/api";
import {
  choosePayment,
  createBooking,
  createHold,
  documentUrl,
  getBooking,
  getDocuments,
  getExtras,
  getPaymentMethods,
  getSeatMap,
  initiatePayment,
  localTime,
  money,
  putAncillaries,
  putSeats,
  putTravellers,
  restartBooking,
} from "@/lib/api";
import { CheckoutSidebar } from "./sidebar";
import { SeatPicker } from "./seat-picker";

const LS_KEY = "skygo.checkout.v1";
const STEPS = [
  "Review",
  "Travellers",
  "Seats & extras",
  "Payment",
  "Confirmation",
];
const HOLD_TTL_MIN = 15;

type Selection = {
  flights: number[];
  families: number[];
  pax: Pax;
};

type Stored = { key: string; pnr: string; token: string };

export function CheckoutFlow({
  searchParams,
}: {
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const sp = use(searchParams);
  const pick = (k: string) => {
    const v = sp[k];
    return (Array.isArray(v) ? v[0] : v) ?? "";
  };
  const selection: Selection = {
    flights: pick("flights").split(",").filter(Boolean).map(Number),
    families: pick("families").split(",").filter(Boolean).map(Number),
    pax: {
      ADT: Math.max(1, Number(pick("adt") || 1)),
      CHD: Number(pick("chd") || 0),
      INF: Number(pick("inf") || 0),
    },
  };
  // Provider return: /book?pnr=…&token=… — re-fetch authoritative state
  // (the return URL itself is never trusted).
  const retPnr = pick("pnr");
  const retToken = pick("token");
  if (retPnr && retToken) {
    return (
      <div className="mx-auto max-w-6xl px-5 pb-20">
        <ReturnView pnr={retPnr} token={retToken} />
      </div>
    );
  }

  const valid =
    selection.flights.length > 0 &&
    selection.flights.length === selection.families.length;

  return (
    <div className="mx-auto max-w-6xl px-5 pb-20">
      {valid ? <CheckoutInner selection={selection} /> : <InvalidSelection />}
    </div>
  );
}

function ReturnView({ pnr, token }: { pnr: string; token: string }) {
  const [booking, setBooking] = useState<Booking | null>(null);
  const [loadError, setLoadError] = useState(false);

  useEffect(() => {
    let live = true;
    getBooking(pnr, token)
      .then((b) => {
        if (live) setBooking(b);
      })
      .catch(() => {
        if (live) setLoadError(true);
      });
    return () => {
      live = false;
    };
  }, [pnr, token]);

  if (loadError) {
    return (
      <div className="py-20 text-center">
        <h1 className="font-display text-3xl font-black text-ink">
          Booking not found
        </h1>
        <p className="mt-2 text-ink-soft">
          We could not load this booking — check your confirmation email.
        </p>
      </div>
    );
  }
  if (booking === null) {
    return (
      <div className="py-20 text-center text-ink-soft">
        Confirming your payment…
      </div>
    );
  }
  return <ConfirmationStep booking={booking} />;
}

function InvalidSelection() {
  return (
    <div className="py-20 text-center">
      <h1 className="font-display text-3xl font-black text-ink">
        Nothing to book
      </h1>
      <p className="mt-2 text-ink-soft">
        Pick flights and a fare on the results page first.
      </p>
      <Link
        href="/"
        className="mt-6 inline-block rounded-xl bg-navy-900 px-6 py-3 text-sm font-bold text-white"
      >
        Search flights
      </Link>
    </div>
  );
}

function CheckoutInner({ selection }: { selection: Selection }) {
  const router = useRouter();
  const selKey = JSON.stringify(selection);
  const [booking, setBooking] = useState<Booking | null>(null);
  const [step, setStep] = useState(0);
  const [busy, setBusy] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [secondsLeft, setSecondsLeft] = useState(0);
  const [expiredFlash, setExpiredFlash] = useState(false);
  const creds = useRef<Stored | null>(null);

  const applyBooking = useCallback((b: Booking) => {
    setBooking(b);
    setSecondsLeft(b.status === "held" ? Math.ceil(b.hold_seconds_left) : 0);
    setStep(
      b.status === "payment_pending" || b.status === "confirmed"
        ? 4
        : b.status === "held"
          ? 2
          : b.passengers.length > 0
            ? 1
            : 0,
    );
  }, []);

  // ---- boot: resume stored booking for this selection, else wait for email ----
  useEffect(() => {
    let stored: Stored | null = null;
    try {
      stored = JSON.parse(
        localStorage.getItem(LS_KEY) ?? "null",
      ) as Stored | null;
    } catch {
      /* storage unavailable — still allow guest create */
    }
    if (stored?.key === selKey && stored.pnr && stored.token) {
      creds.current = stored;
      getBooking(stored.pnr, stored.token)
        .then((b) => {
          applyBooking(b);
          setBusy(false);
        })
        .catch(() => {
          localStorage.removeItem(LS_KEY);
          creds.current = null;
          setBooking(null);
          setStep(0);
          setBusy(false);
        });
      return;
    }
    const t = setTimeout(() => setBusy(false), 0);
    return () => clearTimeout(t);
  }, [selKey, applyBooking]);

  // ---- countdown ----
  useEffect(() => {
    if (booking?.status !== "held" || secondsLeft <= 0) return;
    const t = setInterval(
      () => setSecondsLeft((s) => Math.max(0, s - 1)),
      1000,
    );
    return () => clearInterval(t);
  }, [booking?.status, secondsLeft > 0]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (booking?.status !== "held" || secondsLeft !== 0 || expiredFlash) return;
    // hold just lapsed client-side; the sweeper flips status server-side
    const t = setTimeout(() => {
      setExpiredFlash(true);
      if (creds.current) {
        getBooking(creds.current.pnr, creds.current.token)
          .then(applyBooking)
          .catch(() => undefined);
      }
    }, 0);
    return () => clearTimeout(t);
  }, [secondsLeft, booking?.status, expiredFlash, applyBooking]);

  const remember = (b: Booking) => {
    const stored: Stored = { key: selKey, pnr: b.pnr, token: b.access_token };
    creds.current = stored;
    try {
      localStorage.setItem(LS_KEY, JSON.stringify(stored));
    } catch {
      /* private mode — resume won't survive reload */
    }
  };

  const run = async (fn: () => Promise<Booking>) => {
    setError(null);
    setBusy(true);
    try {
      const b = await fn();
      applyBooking(b);
      return b;
    } catch (e) {
      setError(e instanceof Error ? e.message : "Something went wrong");
      return null;
    } finally {
      setBusy(false);
    }
  };

  const runPlain = async <T,>(fn: () => Promise<T>): Promise<T | null> => {
    setError(null);
    setBusy(true);
    try {
      return await fn();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Something went wrong");
      return null;
    } finally {
      setBusy(false);
    }
  };

  const onRestart = () =>
    run(async () => {
      const b = await restartBooking(booking!.pnr, booking!.access_token);
      setExpiredFlash(false);
      return b;
    });

  const status = booking?.status ?? "draft";
  const terminal = status === "expired" || status === "cancelled";

  return (
    <div>
      <Stepper step={step} />
      {error && (
        <div className="mt-4 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800">
          {error}
        </div>
      )}
      {terminal && (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm">
          <span className="font-semibold text-amber-900">
            This booking{" "}
            {status === "expired" ? "hold lapsed" : "was cancelled"}. You can
            restart it — we&apos;ll try to re-hold your seats.
          </span>
          <button
            type="button"
            onClick={onRestart}
            disabled={busy}
            className="rounded-lg bg-navy-900 px-4 py-2 text-xs font-bold text-white disabled:opacity-50"
          >
            Restart booking
          </button>
        </div>
      )}
      {status === "held" && secondsLeft === 0 && (
        <div className="mt-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900">
          Your seat hold just expired — the countdown hit zero. Restart below.
        </div>
      )}

      <div className="mt-6 grid gap-8 lg:grid-cols-[1fr_340px]">
        <div className="min-w-0">
          {busy && !booking ? (
            <div className="rounded-2xl border border-line bg-white p-10 text-center text-ink-soft">
              Loading your booking…
            </div>
          ) : booking ? (
            <>
              {step === 0 && status === "draft" && (
                <ReviewStep booking={booking} onContinue={() => setStep(1)} />
              )}
              {step === 1 && (
                <TravellersStep
                  booking={booking}
                  busy={busy}
                  onBack={() => setStep(0)}
                  onSubmit={async (pax, email, phone) => {
                    const b = await run(() =>
                      putTravellers(booking.pnr, booking.access_token, {
                        passengers: pax,
                        contact_email: email,
                        contact_phone: phone || undefined,
                      }),
                    );
                    if (!b) return;
                    if (b.status === "draft") {
                      const h = await run(() =>
                        createHold(b.pnr, booking.access_token, HOLD_TTL_MIN),
                      );
                      if (!h) return;
                    }
                    setExpiredFlash(false);
                    setStep(2);
                  }}
                />
              )}
              {step === 2 && (
                <ExtrasStep
                  booking={booking}
                  token={booking.access_token}
                  busy={busy}
                  setError={setError}
                  run={run}
                  onDone={() => setStep(3)}
                />
              )}
              {step === 3 && (
                <PaymentStep
                  booking={booking}
                  busy={busy}
                  onSubmit={async (provider) => {
                    const b = await run(() =>
                      choosePayment(
                        booking.pnr,
                        booking.access_token,
                        provider.method,
                      ),
                    );
                    if (!b) return;
                    const init = await runPlain(() =>
                      initiatePayment(
                        b.pnr,
                        b.access_token,
                        provider.key,
                        crypto.randomUUID(),
                      ),
                    );
                    if (!init) return;
                    if (init.redirect_url) {
                      const sep = init.redirect_url.includes("?") ? "&" : "?";
                      router.push(
                        `${init.redirect_url}${sep}pnr=${encodeURIComponent(b.pnr)}&token=${encodeURIComponent(b.access_token)}`,
                      );
                      return;
                    }
                    setStep(4);
                  }}
                />
              )}
              {step === 4 && <ConfirmationStep booking={booking} />}
            </>
          ) : (
            <EmailGate
              selection={selection}
              busy={busy}
              onSubmit={async (email, phone) => {
                const b = await run(() =>
                  createBooking({
                    ...selection,
                    contact_email: email,
                    contact_phone: phone || undefined,
                  }),
                );
                if (b) {
                  remember(b);
                  setStep(1);
                }
              }}
            />
          )}
        </div>

        {booking && (
          <CheckoutSidebar booking={booking} secondsLeft={secondsLeft} />
        )}
      </div>
    </div>
  );
}

// ---------------------------------------------------------------------------
// stepper
// ---------------------------------------------------------------------------

function Stepper({ step }: { step: number }) {
  return (
    <ol className="flex flex-wrap items-center gap-y-2 border-b border-line pb-4">
      {STEPS.map((label, i) => (
        <li key={label} className="flex items-center">
          {i > 0 && <span className="mx-2 h-px w-6 bg-line" aria-hidden />}
          <span
            className={[
              "grid size-6 place-items-center rounded-full text-xs font-black",
              i < step
                ? "bg-emerald-600 text-white"
                : i === step
                  ? "bg-navy-700 text-white"
                  : "bg-line text-ink-soft",
            ].join(" ")}
          >
            {i < step ? "✓" : i + 1}
          </span>
          <span
            className={`ml-2 text-xs font-bold uppercase tracking-wider ${
              i === step ? "text-ink" : "text-ink-soft"
            }`}
          >
            {label}
          </span>
        </li>
      ))}
    </ol>
  );
}

// ---------------------------------------------------------------------------
// step 0 — review + email gate (+ optional sign-in modal)
// ---------------------------------------------------------------------------

function EmailGate({
  selection,
  busy,
  onSubmit,
}: {
  selection: Selection;
  busy: boolean;
  onSubmit: (email: string, phone: string) => void;
}) {
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [signIn, setSignIn] = useState(false);
  const paxTotal = selection.pax.ADT + selection.pax.CHD + selection.pax.INF;

  return (
    <div className="rounded-2xl border border-line bg-white p-6">
      <h2 className="font-display text-2xl font-black text-ink">Review</h2>
      <p className="mt-1 text-sm text-ink-soft">
        {selection.flights.length} flight
        {selection.flights.length === 1 ? "" : "s"} · {paxTotal} traveller
        {paxTotal === 1 ? "" : "s"}
      </p>

      <div className="mt-5 space-y-4">
        <label className="block text-sm">
          <span className="font-semibold text-ink">
            Email for your booking *
          </span>
          <input
            type="email"
            required
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="you@example.com"
            className="mt-1 w-full rounded-xl border border-line bg-white px-4 py-3 text-ink outline-none focus:border-navy-600"
          />
        </label>
        <label className="block text-sm">
          <span className="font-semibold text-ink">Phone (optional)</span>
          <input
            type="tel"
            value={phone}
            onChange={(e) => setPhone(e.target.value)}
            placeholder="+211 9xx xxx xxx"
            className="mt-1 w-full rounded-xl border border-line bg-white px-4 py-3 text-ink outline-none focus:border-navy-600"
          />
        </label>

        <button
          type="button"
          disabled={busy || !email.includes("@")}
          onClick={() => onSubmit(email.trim(), phone.trim())}
          className="w-full rounded-xl bg-navy-900 py-3.5 text-sm font-bold text-white transition hover:bg-navy-700 disabled:opacity-50"
        >
          {busy ? "Creating booking…" : "Continue as guest"}
        </button>

        <div className="text-center">
          <button
            type="button"
            onClick={() => setSignIn(true)}
            className="text-sm font-semibold text-navy-700 underline-offset-4 hover:underline"
          >
            Have a SkyGo account? Sign in
          </button>
        </div>
      </div>

      {signIn && (
        <div
          className="fixed inset-0 z-50 grid place-items-center bg-navy-950/50 p-4"
          role="dialog"
          aria-modal="true"
        >
          <div className="w-full max-w-sm rounded-2xl bg-white p-6 shadow-xl">
            <h3 className="font-display text-xl font-black text-ink">
              Sign in
            </h3>
            <p className="mt-1 text-sm text-ink-soft">
              Member accounts arrive with SkyGo Loyalty. For now, continue as a
              guest — your booking is secured by your PNR.
            </p>
            <div className="mt-5 flex gap-3">
              <button
                type="button"
                onClick={() => setSignIn(false)}
                className="flex-1 rounded-xl bg-navy-900 py-3 text-sm font-bold text-white"
              >
                Continue as guest
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}

function ReviewStep({
  booking,
  onContinue,
}: {
  booking: Booking;
  onContinue: () => void;
}) {
  return (
    <div className="rounded-2xl border border-line bg-white p-6">
      <h2 className="font-display text-2xl font-black text-ink">Review</h2>
      <p className="mt-1 text-sm text-ink-soft">
        Confirm your itinerary before adding traveller details.
      </p>
      <div className="mt-4 space-y-3">
        {booking.segments.map((seg) => {
          const o = seg.flight.route.origin;
          const d = seg.flight.route.destination;
          return (
            <div
              key={seg.id}
              className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-surface px-4 py-3"
            >
              <div>
                <div className="text-sm font-black text-ink">
                  {o.iata_code} → {d.iata_code}
                  <span className="ml-2 font-mono text-xs font-bold text-ink-soft">
                    {seg.flight.flight_number}
                  </span>
                </div>
                <div className="text-xs text-ink-soft">
                  {seg.flight.flight_date} ·{" "}
                  {localTime(seg.flight.dep_at_utc, o.timezone)}–
                  {localTime(seg.flight.arr_at_utc, d.timezone)} ·{" "}
                  {seg.fare_family?.name}
                </div>
              </div>
              <div className="text-sm font-bold text-ink">
                {money(seg.fare_minor, booking.currency_code)}
              </div>
            </div>
          );
        })}
      </div>
      <button
        type="button"
        onClick={onContinue}
        className="mt-6 w-full rounded-xl bg-navy-900 py-3.5 text-sm font-bold text-white hover:bg-navy-700"
      >
        Looks right — add travellers
      </button>
    </div>
  );
}

// ---------------------------------------------------------------------------
// step 1 — travellers (essentials only)
// ---------------------------------------------------------------------------

type PaxForm = {
  type: string;
  title: string;
  first_name: string;
  last_name: string;
  dob: string;
  gender: string;
  nationality: string;
  document_no: string;
};

const TYPE_LABEL: Record<string, string> = {
  ADT: "Adult",
  CHD: "Child",
  INF: "Infant",
};

function TravellersStep({
  booking,
  busy,
  onBack,
  onSubmit,
}: {
  booking: Booking;
  busy: boolean;
  onBack: () => void;
  onSubmit: (pax: PaxForm[], email: string, phone: string) => void;
}) {
  const manifest: PaxForm[] = (() => {
    const list: PaxForm[] = [];
    (["ADT", "CHD", "INF"] as const).forEach((t) => {
      const savedOfType = booking.passengers.filter((p) => p.type === t);
      for (let i = 0; i < (booking.pax[t] ?? 0); i++) {
        const saved = savedOfType[i];
        list.push({
          type: t,
          title: saved?.title ?? "",
          first_name: saved?.first_name ?? "",
          last_name: saved?.last_name ?? "",
          dob: saved?.dob ?? "",
          gender: "",
          nationality: "SS",
          document_no: saved?.document_no ?? "",
        });
      }
    });
    return list;
  })();

  const [forms, setForms] = useState<PaxForm[]>(manifest);
  const [email, setEmail] = useState(booking.contact_email);
  const [phone, setPhone] = useState(booking.contact_phone ?? "");
  const patch = (i: number, k: keyof PaxForm, v: string) =>
    setForms((f) => f.map((p, j) => (j === i ? { ...p, [k]: v } : p)));

  const incomplete = forms.some(
    (p) => !p.first_name.trim() || !p.last_name.trim(),
  );

  return (
    <div className="rounded-2xl border border-line bg-white p-6">
      <h2 className="font-display text-2xl font-black text-ink">Travellers</h2>
      <p className="mt-1 text-sm text-ink-soft">
        Names must match the travel document exactly.
      </p>

      <div className="mt-5 space-y-5">
        {forms.map((p, i) => (
          <fieldset
            key={`${p.type}-${i}`}
            className="rounded-xl border border-line p-4"
          >
            <legend className="px-1 text-xs font-black uppercase tracking-wider text-navy-700">
              {TYPE_LABEL[p.type]}{" "}
              {forms.slice(0, i + 1).filter((x) => x.type === p.type).length}
            </legend>
            <div className="grid gap-3 sm:grid-cols-4">
              <select
                value={p.title}
                onChange={(e) => patch(i, "title", e.target.value)}
                className="rounded-lg border border-line px-3 py-2.5 text-sm"
                aria-label="Title"
              >
                <option value="">Title</option>
                <option>Mr</option>
                <option>Mrs</option>
                <option>Ms</option>
                <option>Dr</option>
              </select>
              <input
                value={p.first_name}
                onChange={(e) => patch(i, "first_name", e.target.value)}
                placeholder="First name *"
                className="rounded-lg border border-line px-3 py-2.5 text-sm sm:col-span-1"
              />
              <input
                value={p.last_name}
                onChange={(e) => patch(i, "last_name", e.target.value)}
                placeholder="Last name *"
                className="rounded-lg border border-line px-3 py-2.5 text-sm sm:col-span-2"
              />
              <label className="text-xs text-ink-soft sm:col-span-2">
                Date of birth
                <input
                  type="date"
                  value={p.dob}
                  onChange={(e) => patch(i, "dob", e.target.value)}
                  className="mt-0.5 w-full rounded-lg border border-line px-3 py-2.5 text-sm text-ink"
                />
              </label>
              <select
                value={p.gender}
                onChange={(e) => patch(i, "gender", e.target.value)}
                className="self-end rounded-lg border border-line px-3 py-2.5 text-sm"
                aria-label="Gender"
              >
                <option value="">Gender</option>
                <option value="M">Male</option>
                <option value="F">Female</option>
              </select>
              <input
                value={p.nationality}
                onChange={(e) =>
                  patch(i, "nationality", e.target.value.toUpperCase())
                }
                placeholder="Nationality (ISO)"
                maxLength={2}
                className="self-end rounded-lg border border-line px-3 py-2.5 text-sm"
              />
              <input
                value={p.document_no}
                onChange={(e) => patch(i, "document_no", e.target.value)}
                placeholder="Passport / ID no."
                className="rounded-lg border border-line px-3 py-2.5 text-sm sm:col-span-2"
              />
            </div>
          </fieldset>
        ))}

        <div className="grid gap-3 sm:grid-cols-2">
          <input
            type="email"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="Contact email *"
            className="rounded-lg border border-line px-3 py-2.5 text-sm"
          />
          <input
            type="tel"
            value={phone}
            onChange={(e) => setPhone(e.target.value)}
            placeholder="Contact phone"
            className="rounded-lg border border-line px-3 py-2.5 text-sm"
          />
        </div>
      </div>

      <div className="mt-6 flex gap-3">
        <button
          type="button"
          onClick={onBack}
          className="rounded-xl border border-line px-5 py-3 text-sm font-bold text-ink"
        >
          Back
        </button>
        <button
          type="button"
          disabled={busy || incomplete || !email.includes("@")}
          onClick={() => onSubmit(forms, email.trim(), phone.trim())}
          className="flex-1 rounded-xl bg-navy-900 py-3.5 text-sm font-bold text-white hover:bg-navy-700 disabled:opacity-50"
        >
          {busy ? "Saving…" : "Hold seats & continue"}
        </button>
      </div>
    </div>
  );
}

// ---------------------------------------------------------------------------
// step 2 — seats + extras (nothing pre-selected)
// ---------------------------------------------------------------------------

function ExtrasStep({
  booking,
  token,
  busy,
  setError,
  run,
  onDone,
}: {
  booking: Booking;
  token: string;
  busy: boolean;
  setError: (e: string | null) => void;
  run: (fn: () => Promise<Booking>) => Promise<Booking | null>;
  onDone: () => void;
}) {
  const [maps, setMaps] = useState<Record<number, SeatMap>>({});
  const [picks, setPicks] = useState<Record<number, number[]>>({});
  const [extras, setExtras] = useState<Extra[]>([]);
  const [qty, setQty] = useState<Record<number, number>>({});

  useEffect(() => {
    let live = true;
    Promise.all([
      Promise.all(
        booking.segments.map((s) => getSeatMap(booking.pnr, token, s.leg)),
      ),
      getExtras(booking.pnr, token),
    ])
      .then(([ms, ex]) => {
        if (!live) return;
        const m: Record<number, SeatMap> = {};
        const p: Record<number, number[]> = {};
        for (const sm of ms) {
          m[sm.leg] = sm;
          p[sm.leg] = [...sm.selected];
        }
        setMaps(m);
        setPicks(p);
        setExtras(ex);
        const q: Record<number, number> = {};
        for (const a of booking.ancillaries) {
          if (!a.meta?.seat) q[a.ancillary_id] = a.qty;
        }
        setQty(q);
      })
      .catch((e) => setError(e instanceof Error ? e.message : "Load failed"));
    return () => {
      live = false;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [booking.pnr]);

  const seatLegs = booking.segments.filter(
    (s) => maps[s.leg] && maps[s.leg].seat_rule !== "none",
  );
  const seatsPending = seatLegs.filter(
    (s) => (picks[s.leg]?.length ?? 0) !== maps[s.leg].seat_qty,
  );

  const submit = async () => {
    setError(null);
    for (const s of seatLegs) {
      const ids = picks[s.leg] ?? [];
      if (ids.length > 0 && ids.length === maps[s.leg].seat_qty) {
        const r = await run(() => putSeats(booking.pnr, token, s.leg, ids));
        if (!r) return;
      }
    }
    const items = Object.entries(qty)
      .filter(([, q]) => q > 0)
      .map(([id, q]) => ({ ancillary_id: Number(id), qty: q }));
    const r = await run(() => putAncillaries(booking.pnr, token, items));
    if (r) onDone();
  };

  return (
    <div className="space-y-6">
      {seatLegs.map((seg) => (
        <section
          key={seg.id}
          className="rounded-2xl border border-line bg-white p-6"
        >
          <h3 className="font-display text-lg font-black text-ink">
            Seats — {seg.flight.route.origin.iata_code} →{" "}
            {seg.flight.route.destination.iata_code}
          </h3>
          <div className="mt-4 overflow-x-auto">
            <SeatPicker
              map={maps[seg.leg]}
              value={picks[seg.leg] ?? []}
              onChange={(ids) => setPicks((p) => ({ ...p, [seg.leg]: ids }))}
              currency={booking.currency_code}
            />
          </div>
        </section>
      ))}

      <section className="rounded-2xl border border-line bg-white p-6">
        <h3 className="font-display text-lg font-black text-ink">
          Extras for the journey
        </h3>
        <p className="mt-1 text-sm text-ink-soft">
          Optional — nothing is pre-selected.
        </p>
        <div className="mt-4 space-y-3">
          {extras.length === 0 && (
            <p className="text-sm text-ink-soft">No extras on this route.</p>
          )}
          {extras.map((x) => (
            <div
              key={x.id}
              className="flex items-center justify-between gap-4 rounded-xl border border-line px-4 py-3"
            >
              <div>
                <div className="text-sm font-bold text-ink">{x.name}</div>
                {x.description && (
                  <div className="text-xs text-ink-soft">{x.description}</div>
                )}
                <div className="mt-0.5 text-xs font-bold text-navy-700">
                  {money(x.unit_minor, booking.currency_code)}
                </div>
              </div>
              <div className="flex items-center gap-2">
                <button
                  type="button"
                  aria-label={`Remove ${x.name}`}
                  onClick={() =>
                    setQty((q) => ({
                      ...q,
                      [x.id]: Math.max(0, (q[x.id] ?? 0) - 1),
                    }))
                  }
                  className="grid size-8 place-items-center rounded-lg border border-line text-lg font-bold text-ink disabled:opacity-30"
                  disabled={(qty[x.id] ?? 0) === 0}
                >
                  −
                </button>
                <span className="w-5 text-center text-sm font-bold">
                  {qty[x.id] ?? 0}
                </span>
                <button
                  type="button"
                  aria-label={`Add ${x.name}`}
                  onClick={() =>
                    setQty((q) => ({ ...q, [x.id]: (q[x.id] ?? 0) + 1 }))
                  }
                  className="grid size-8 place-items-center rounded-lg border border-line text-lg font-bold text-ink"
                >
                  +
                </button>
              </div>
            </div>
          ))}
        </div>
      </section>

      {seatsPending.length > 0 &&
        (picks[seatLegs[0]?.leg]?.length ?? 0) > 0 && (
          <p className="text-sm font-semibold text-amber-700">
            {seatsPending.length} leg(s) still need{" "}
            {seatLegs.map((s) => maps[s.leg].seat_qty).join("/")} seat(s) picked
            — partial selections aren&apos;t saved.
          </p>
        )}

      <button
        type="button"
        disabled={busy}
        onClick={submit}
        className="w-full rounded-xl bg-navy-900 py-3.5 text-sm font-bold text-white hover:bg-navy-700 disabled:opacity-50"
      >
        {busy ? "Saving…" : "Continue to payment"}
      </button>
    </div>
  );
}

// ---------------------------------------------------------------------------
// step 3 — payment method (provider hand-off; settlement via webhooks)
// ---------------------------------------------------------------------------

const METHOD_NOTES: Record<string, string> = {
  card: "Visa / Mastercard — hosted page, card never touches SkyGo.",
  card_fake: "Dev/test rail — simulated gateway page.",
  mobile_money: "MoMo prompt to the payer's phone.",
  pay_at_airport: "Hold the fare now, settle at the SkyGo desk.",
};

function PaymentStep({
  booking,
  busy,
  onSubmit,
}: {
  booking: Booking;
  busy: boolean;
  onSubmit: (provider: PaymentMethod) => void;
}) {
  const [methods, setMethods] = useState<PaymentMethod[] | null>(null);
  const [method, setMethod] = useState<PaymentMethod | null>(null);
  const [loadError, setLoadError] = useState<string | null>(null);

  useEffect(() => {
    let live = true;
    getPaymentMethods(booking.pnr, booking.access_token)
      .then((m) => {
        if (live) setMethods(m);
      })
      .catch((e: Error) => {
        if (live) setLoadError(e.message);
      });
    return () => {
      live = false;
    };
  }, [booking.pnr, booking.access_token]);

  return (
    <div className="rounded-2xl border border-line bg-white p-6">
      <h2 className="font-display text-2xl font-black text-ink">Payment</h2>
      <p className="mt-1 text-sm text-ink-soft">
        Choose how to settle{" "}
        <span className="font-bold text-ink">
          {money(booking.total_minor, booking.currency_code)}
        </span>
        . Nothing is charged until the hold converts.
      </p>
      {loadError && (
        <p className="mt-3 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">
          {loadError}
        </p>
      )}
      <div
        className="mt-5 space-y-3"
        role="radiogroup"
        aria-label="Payment method"
      >
        {methods === null && !loadError && (
          <p className="text-sm text-ink-soft">Loading payment methods…</p>
        )}
        {methods?.map((m) => (
          <label
            key={m.key}
            className={`flex cursor-pointer items-start gap-3 rounded-xl border px-4 py-3 transition ${
              method?.key === m.key
                ? "border-navy-600 bg-navy-50"
                : "border-line hover:border-navy-600"
            }`}
          >
            <input
              type="radio"
              name="paymethod"
              value={m.key}
              checked={method?.key === m.key}
              onChange={() => setMethod(m)}
              className="mt-1"
            />
            <span>
              <span className="block text-sm font-bold text-ink">
                {m.label}
              </span>
              <span className="block text-xs text-ink-soft">
                {METHOD_NOTES[m.method] ?? m.method}
              </span>
            </span>
          </label>
        ))}
      </div>
      <button
        type="button"
        disabled={busy || method === null}
        onClick={() => method && onSubmit(method)}
        className="mt-6 w-full rounded-xl bg-navy-900 py-3.5 text-sm font-bold text-white hover:bg-navy-700 disabled:opacity-50"
      >
        {busy
          ? "Submitting…"
          : `Confirm — ${money(booking.total_minor, booking.currency_code)}`}
      </button>
    </div>
  );
}

// ---------------------------------------------------------------------------
// step 4 — confirmation
// ---------------------------------------------------------------------------

function ConfirmationStep({ booking }: { booking: Booking }) {
  const pending = booking.payment_status === "pending";
  const [docs, setDocs] = useState<BookingDocument[]>([]);

  useEffect(() => {
    if (booking.payment_status !== "paid") return;
    let live = true;
    let tries = 0;
    const tick = () => {
      getDocuments(booking.pnr, booking.access_token)
        .then((d) => {
          if (!live) return;
          setDocs(d);
          tries += 1;
          // PDFs generate async on settle — keep polling briefly
          if (d.length === 0 && tries < 15) timer = setTimeout(tick, 2000);
        })
        .catch(() => {});
    };
    let timer = setTimeout(tick, 0);
    return () => {
      live = false;
      clearTimeout(timer);
    };
  }, [booking.pnr, booking.access_token, booking.payment_status]);
  return (
    <div className="rounded-2xl border border-line bg-white p-8 text-center">
      <div
        className={`mx-auto grid size-14 place-items-center rounded-full text-2xl ${
          pending
            ? "bg-amber-100 text-amber-700"
            : "bg-emerald-100 text-emerald-700"
        }`}
        aria-hidden
      >
        {pending ? "⏳" : "✓"}
      </div>
      <h2 className="mt-4 font-display text-3xl font-black text-ink">
        {pending ? "Booking placed" : "You're booked"}
      </h2>
      <p className="mt-2 text-sm text-ink-soft">
        {pending
          ? `Your fare is locked in. We'll email ${booking.contact_email} as soon as the payment settles.`
          : `Confirmation is on its way to ${booking.contact_email}.`}
      </p>
      <div className="mx-auto mt-6 inline-flex items-center gap-3 rounded-2xl border-2 border-dashed border-navy-600 bg-navy-50 px-8 py-4">
        <span className="text-xs font-bold uppercase tracking-widest text-ink-soft">
          PNR
        </span>
        <span className="font-mono text-3xl font-black tracking-widest text-navy-900">
          {booking.pnr}
        </span>
      </div>
      <dl className="mx-auto mt-6 grid max-w-sm gap-2 text-left text-sm">
        <div className="flex justify-between">
          <dt className="text-ink-soft">Status</dt>
          <dd className="font-bold capitalize text-ink">
            {booking.status.replace("_", " ")}
          </dd>
        </div>
        <div className="flex justify-between">
          <dt className="text-ink-soft">Payment</dt>
          <dd className="font-bold capitalize text-ink">
            {booking.payment_status} · {booking.payment_method}
          </dd>
        </div>
        <div className="flex justify-between">
          <dt className="text-ink-soft">Total</dt>
          <dd className="font-bold text-ink">
            {money(booking.total_minor, booking.currency_code)}
          </dd>
        </div>
      </dl>
      {docs.length > 0 && (
        <div className="mx-auto mt-6 flex max-w-sm flex-wrap justify-center gap-2">
          {docs.map((d) => (
            <a
              key={d.id}
              href={documentUrl(booking.pnr, booking.access_token, d.kind)}
              className="rounded-lg border border-navy-600 bg-navy-50 px-4 py-2 text-xs font-bold text-navy-900 hover:bg-navy-100"
            >
              {d.kind === "eticket"
                ? "E-ticket"
                : d.kind === "itinerary"
                  ? "Itinerary"
                  : "Receipt"}{" "}
              PDF
            </a>
          ))}
        </div>
      )}
      <div className="mt-8 flex flex-wrap justify-center gap-3">
        <Link
          href="/manage"
          className="rounded-xl bg-navy-900 px-6 py-3 text-sm font-bold text-white"
        >
          Manage booking
        </Link>
        <Link
          href="/"
          className="rounded-xl border border-line px-6 py-3 text-sm font-bold text-ink"
        >
          New search
        </Link>
      </div>
    </div>
  );
}
