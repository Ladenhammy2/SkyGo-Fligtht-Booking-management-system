import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import { useQueryClient } from "@tanstack/react-query";
import { api, getTenantSelection, setTenantSelection } from "@/api/client";
import type { ContextOptions } from "@/api/types";
import { useAuth } from "./auth";

interface TenantState {
  companyId: number | null;
  branchId: number | null;
  options: ContextOptions | null;
  switchContext: (companyId: number | null, branchId: number | null) => Promise<void>;
}

const TenantContext = createContext<TenantState | null>(null);

/**
 * Company/branch scope for the whole session. Selection is persisted to
 * localStorage and replayed as X-Company-Id / X-Branch-Id headers — the API
 * never stores it server-side (ContextController contract).
 */
export function TenantProvider({ children }: { children: ReactNode }) {
  const { user, ready } = useAuth();
  const queryClient = useQueryClient();
  const [selection, setSelection] = useState(getTenantSelection);
  const [options, setOptions] = useState<ContextOptions | null>(null);

  // Seed the selection from the user's defaults / server context once logged in.
  useEffect(() => {
    if (!ready || !user) return;
    const run = { cancelled: false };
    void (async () => {
      const stored = getTenantSelection();
      const hasStored = stored.company_id !== null;
      const initial = hasStored
        ? stored
        : { company_id: user.company_id, branch_id: user.branch_id };
      if (!hasStored) setTenantSelection(initial);
      try {
        const opts = await api.get<ContextOptions>("/context/options");
        if (run.cancelled) return;
        setOptions(opts);
        setSelection((current) => {
          const companyOk =
            current.company_id === null ||
            opts.companies.some((c) => c.id === current.company_id);
          const next = companyOk ? current : opts.current;
          setTenantSelection(next);
          return next;
        });
      } catch {
        // Options endpoint unreachable — keep whatever selection exists.
        if (!run.cancelled) setSelection(initial);
      }
    })();
    return () => {
      run.cancelled = true;
    };
  }, [ready, user]);

  const switchContext = useCallback(
    async (companyId: number | null, branchId: number | null) => {
      // Server validates the choice; headers are what actually scope queries.
      await api.post("/context/switch", {
        company_id: companyId,
        branch_id: branchId,
      });
      const next = { company_id: companyId, branch_id: branchId };
      setTenantSelection(next);
      setSelection(next);
      const opts = await api.get<ContextOptions>("/context/options");
      setOptions(opts);
      await queryClient.invalidateQueries();
    },
    [queryClient],
  );

  const value = useMemo<TenantState>(
    () => ({
      companyId: selection.company_id,
      branchId: selection.branch_id,
      options,
      switchContext,
    }),
    [selection, options, switchContext],
  );

  return <TenantContext.Provider value={value}>{children}</TenantContext.Provider>;
}

export function useTenant(): TenantState {
  const ctx = useContext(TenantContext);
  if (!ctx) throw new Error("useTenant must be used inside <TenantProvider>");
  return ctx;
}
