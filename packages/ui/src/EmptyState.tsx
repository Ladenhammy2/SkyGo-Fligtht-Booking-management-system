import type { ReactNode } from "react";

export function EmptyState({
  title,
  description,
  action,
}: {
  title: string;
  description?: string | undefined;
  action?: ReactNode;
}) {
  return (
    <div className="flex flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-[--color-border] p-10 text-center">
      <p className="text-sm font-medium text-[--color-text]">{title}</p>
      {description && (
        <p className="max-w-sm text-sm text-[--color-text-muted]">{description}</p>
      )}
      {action && <div className="mt-2">{action}</div>}
    </div>
  );
}
