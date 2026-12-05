import type { ReactNode } from "react";

type Tone = "neutral" | "info" | "success" | "warning" | "danger";

const toneClasses: Record<Tone, string> = {
  neutral: "bg-slate-100 text-slate-700 ring-slate-300",
  info: "bg-(--color-navy-50) text-(--color-navy-700) ring-(--color-navy-200)",
  success: "bg-emerald-50 text-emerald-800 ring-emerald-300",
  warning: "bg-amber-50 text-amber-800 ring-amber-300",
  danger: "bg-red-50 text-red-800 ring-red-300",
};

/** Maps domain statuses to tones — extend as modules land. */
const statusTone: Record<string, Tone> = {
  // reservations
  draft: "neutral", held: "warning", confirmed: "success", cancelled: "danger", expired: "neutral",
  // payments
  unpaid: "neutral", pending: "warning", paid: "success", failed: "danger",
  partially_refunded: "warning", refunded: "neutral",
  // ticketing
  not_issued: "neutral", issued: "success", reissued: "info", voided: "danger",
  // flights
  scheduled: "info", delayed: "warning", boarding: "warning", departed: "info",
  arrived: "success", diverted: "danger",
  // generic
  active: "success", inactive: "neutral", published: "success",
};

export function StatusBadge({
  status,
  children,
}: {
  status: string;
  children?: ReactNode;
}) {
  const tone = statusTone[status] ?? "neutral";
  return (
    <span
      className={`inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset ${toneClasses[tone]}`}
      data-status={status}
    >
      {children ?? status.replace(/_/g, " ")}
    </span>
  );
}
