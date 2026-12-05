import { useQuery } from "@tanstack/react-query";
import { PageHeader } from "@skygo/ui";

interface HealthResponse {
  status: string;
  checks: Record<string, string>;
}

/**
 * Phase-0 smoke screen — proves the admin→API path works.
 * Replaced by the real shell (sidebar/topbar, RBAC nav) in Phase 1.
 */
export default function App() {
  const { data, isPending, error } = useQuery<HealthResponse>({
    queryKey: ["health"],
    queryFn: async () => {
      const res = await fetch("/api/v1/health", {
        headers: { Accept: "application/json" },
      });
      if (!res.ok) {
        throw new Error(`Health check failed: ${String(res.status)}`);
      }
      return res.json() as Promise<HealthResponse>;
    },
    retry: false,
  });

  return (
    <main className="mx-auto max-w-3xl p-8">
      <PageHeader
        title="SkyGo Admin"
        breadcrumbs={[{ label: "System" }, { label: "Health" }]}
      />
      <div className="rounded-lg border border-[--color-border] bg-[--color-surface] p-6">
        {isPending && <p className="text-[--color-text-muted]">Checking API…</p>}
        {error && (
          <p className="text-[--color-danger]">
            API unreachable — start it with{" "}
            <code>php apps/api/artisan serve</code>
          </p>
        )}
        {data && (
          <dl className="grid grid-cols-2 gap-2 text-sm">
            <dt className="text-[--color-text-muted]">Status</dt>
            <dd className="font-medium">{data.status}</dd>
            {Object.entries(data.checks).map(([k, v]) => (
              <div key={k} className="contents">
                <dt className="text-[--color-text-muted]">{k}</dt>
                <dd className="font-medium">{v}</dd>
              </div>
            ))}
          </dl>
        )}
      </div>
    </main>
  );
}
