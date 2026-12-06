/** Small form/layout primitives styled on the SkyGo theme tokens. */
import { forwardRef, type ButtonHTMLAttributes, type InputHTMLAttributes, type SelectHTMLAttributes, type ReactNode } from "react";
import { cn } from "@/lib/utils";

export function Button({
  variant = "primary",
  className,
  ...props
}: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: "primary" | "secondary" | "danger" | "ghost" }) {
  const styles = {
    primary: "bg-(--color-admin-accent) text-white hover:bg-(--color-admin-accent-strong) disabled:opacity-50",
    secondary: "border border-(--color-border) bg-(--color-surface) text-(--color-text) hover:bg-(--color-app-bg) disabled:opacity-50",
    danger: "bg-(--color-danger) text-white hover:opacity-90 disabled:opacity-50",
    ghost: "text-(--color-text-muted) hover:text-(--color-text) hover:bg-(--color-app-bg) disabled:opacity-50",
  } as const;
  return (
    <button
      type="button"
      className={cn(
        "inline-flex items-center justify-center gap-2 rounded-(--radius-md) px-3 py-2 text-sm font-medium transition-colors",
        styles[variant],
        className,
      )}
      {...props}
    />
  );
}

export const Input = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>(
  function Input({ className, ...props }, ref) {
    return (
      <input
        ref={ref}
        className={cn(
          "w-full rounded-(--radius-md) border border-(--color-border) bg-(--color-surface) px-3 py-2 text-sm text-(--color-text)",
          "placeholder:text-(--color-text-muted) focus:border-(--color-brand) focus:outline-none focus:ring-1 focus:ring-(--color-brand)",
          className,
        )}
        {...props}
      />
    );
  },
);

export const Select = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement>>(
  function Select({ className, ...props }, ref) {
    return (
      <select
        ref={ref}
        className={cn(
          "rounded-(--radius-md) border border-(--color-border) bg-(--color-surface) px-3 py-2 text-sm text-(--color-text)",
          "focus:border-(--color-brand) focus:outline-none focus:ring-1 focus:ring-(--color-brand)",
          className,
        )}
        {...props}
      />
    );
  },
);

export function Field({
  label,
  error,
  children,
}: {
  label: string;
  error?: string | undefined;
  children: ReactNode;
}) {
  return (
    <label className="block">
      <span className="mb-1 block text-sm font-medium text-(--color-text)">{label}</span>
      {children}
      {error && <span className="mt-1 block text-xs text-(--color-danger)">{error}</span>}
    </label>
  );
}

export function Card({ title, children, actions, className }: { title?: string; children: ReactNode; actions?: ReactNode; className?: string }) {
  return (
    <section className={`rounded-(--radius-lg) border border-(--color-border) bg-(--color-surface) p-4${className ? ` ${className}` : ""}`}>
      {(title ?? actions) && (
        <div className="mb-3 flex items-center justify-between">
          {title && <h2 className="text-sm font-semibold text-(--color-text)">{title}</h2>}
          {actions}
        </div>
      )}
      {children}
    </section>
  );
}

export function ErrorText({ children }: { children?: ReactNode }) {
  if (!children) return null;
  return <p className="rounded-(--radius-md) bg-(--color-danger)/10 px-3 py-2 text-sm text-(--color-danger)">{children}</p>;
}

/** Initials avatar — used wherever the design shows a user/entity thumbnail. */
export function Avatar({ name, className }: { name: string; className?: string }) {
  const initials = name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0]?.toUpperCase() ?? "")
    .join("");
  return (
    <span
      className={cn(
        "inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-(--color-admin-accent-soft) text-xs font-semibold text-(--color-admin-accent)",
        className,
      )}
      aria-hidden
    >
      {initials || "?"}
    </span>
  );
}
