"use client";

import { use, useCallback, useEffect, useRef, useState } from "react";
import Link from "next/link";
import { getPayment, money, simulatePayment } from "@/lib/api";

type Phase = "ready" | "processing" | "done" | "failed" | "error";

/**
 * Fake hosted-gateway page (dev/test rail). Approve/Decline posts the
 * signed webhook through the real pipeline; the page then polls our
 * own status endpoint — never trusting the redirect itself.
 */
export function Simulator({
  params,
  searchParams,
}: {
  params: Promise<{ ref: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const { ref } = use(params);
  const sp = use(searchParams);
  const pick = (k: string) => {
    const v = sp[k];
    return (Array.isArray(v) ? v[0] : v) ?? "";
  };
  const pnr = pick("pnr");
  const token = pick("token");

  const [phase, setPhase] = useState<Phase>("ready");
  const [status, setStatus] = useState<string | null>(null);
  const [amount, setAmount] = useState<{
    minor: number;
    currency: string;
  } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const pollRef = useRef<ReturnType<typeof setInterval> | null>(null);

  useEffect(() => {
    getPayment(ref, token)
      .then((p) => {
        setStatus(p.status);
        setAmount({ minor: p.amount_minor, currency: p.currency_code });
        if (p.status === "succeeded") setPhase("done");
      })
      .catch(() => setError("Could not load this payment."));
    return () => {
      if (pollRef.current) clearInterval(pollRef.current);
    };
  }, [ref, token]);

  const act = useCallback(
    (outcome: "succeeded" | "failed") => {
      setPhase("processing");
      setError(null);
      simulatePayment(ref, token, outcome)
        .then(() => {
          pollRef.current = setInterval(() => {
            getPayment(ref, token)
              .then((p) => {
                setStatus(p.status);
                if (p.status === "succeeded") {
                  if (pollRef.current) clearInterval(pollRef.current);
                  setPhase("done");
                } else if (p.status === "failed") {
                  if (pollRef.current) clearInterval(pollRef.current);
                  setPhase("failed");
                }
              })
              .catch(() => {});
          }, 2500); // under the 60/min throttle shared by the polling route
        })
        .catch((e: Error) => {
          setPhase("error");
          setError(e.message);
        });
    },
    [ref, token],
  );

  return (
    <div className="mx-auto max-w-md px-5 pb-24">
      <div className="rounded-2xl border border-line bg-white p-7 shadow-sm">
        <div className="flex items-center justify-between">
          <span className="font-display text-lg font-black tracking-wide text-navy-900">
            FAKE GATEWAY
          </span>
          <span className="rounded-full bg-amber-100 px-3 py-1 text-[10px] font-bold uppercase tracking-widest text-amber-700">
            dev / test rail
          </span>
        </div>
        <p className="mt-1 text-xs text-ink-soft">
          Simulated hosted payment page — no real money moves.
        </p>

        <div className="mt-6 rounded-xl bg-surface px-4 py-4">
          <div className="flex justify-between text-sm">
            <span className="text-ink-soft">Reference</span>
            <span className="font-mono font-bold text-ink">{ref}</span>
          </div>
          {pnr && (
            <div className="mt-1 flex justify-between text-sm">
              <span className="text-ink-soft">Booking</span>
              <span className="font-mono font-bold text-ink">{pnr}</span>
            </div>
          )}
          {amount && (
            <div className="mt-1 flex justify-between text-sm">
              <span className="text-ink-soft">Amount</span>
              <span className="font-bold text-ink">
                {money(amount.minor, amount.currency)}
              </span>
            </div>
          )}
          {status && (
            <div className="mt-1 flex justify-between text-sm">
              <span className="text-ink-soft">Status</span>
              <span className="font-bold capitalize text-ink">{status}</span>
            </div>
          )}
        </div>

        {error && (
          <p className="mt-4 rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">
            {error}
          </p>
        )}

        {phase === "done" ? (
          <div className="mt-6 text-center">
            <div className="mx-auto grid size-12 place-items-center rounded-full bg-emerald-100 text-xl text-emerald-700">
              ✓
            </div>
            <p className="mt-3 text-sm font-bold text-ink">Payment settled</p>
            <Link
              href={`/book?pnr=${encodeURIComponent(pnr)}&token=${encodeURIComponent(token)}`}
              className="mt-5 block rounded-xl bg-navy-900 py-3 text-sm font-bold text-white"
            >
              Back to your booking
            </Link>
          </div>
        ) : phase === "failed" ? (
          <div className="mt-6 text-center">
            <div className="mx-auto grid size-12 place-items-center rounded-full bg-red-100 text-xl text-red-700">
              ✕
            </div>
            <p className="mt-3 text-sm font-bold text-ink">Payment declined</p>
            <Link
              href={`/book?pnr=${encodeURIComponent(pnr)}&token=${encodeURIComponent(token)}`}
              className="mt-5 block rounded-xl border border-line py-3 text-sm font-bold text-ink"
            >
              Back to your booking
            </Link>
          </div>
        ) : (
          <div className="mt-6 grid grid-cols-2 gap-3">
            <button
              type="button"
              disabled={phase === "processing"}
              onClick={() => act("succeeded")}
              className="rounded-xl bg-navy-900 py-3.5 text-sm font-bold text-white hover:bg-navy-700 disabled:opacity-50"
            >
              {phase === "processing" ? "Processing…" : "Pay now"}
            </button>
            <button
              type="button"
              disabled={phase === "processing"}
              onClick={() => act("failed")}
              className="rounded-xl border border-line py-3.5 text-sm font-bold text-ink hover:border-red-400 hover:text-red-600 disabled:opacity-50"
            >
              Decline
            </button>
          </div>
        )}
      </div>
    </div>
  );
}
