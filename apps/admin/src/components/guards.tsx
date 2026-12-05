import type { ReactNode } from "react";
import { Navigate, useLocation } from "react-router-dom";
import { useAuth } from "@/stores/auth";
import { EmptyState } from "@skygo/ui";

/** Blocks the whole SPA until session restore resolves, then requires a staff user. */
export function RequireAuth({ children }: { children: ReactNode }) {
  const { ready, user } = useAuth();
  const location = useLocation();

  if (!ready) {
    return (
      <div className="flex min-h-screen items-center justify-center text-sm text-[--color-text-muted]">
        Loading…
      </div>
    );
  }
  if (!user) {
    return <Navigate to="/login" replace state={{ from: location.pathname }} />;
  }
  if (user.type !== "staff") {
    return (
      <div className="flex min-h-screen items-center justify-center p-6">
        <EmptyState
          title="Staff access only"
          description="This portal is restricted to SkyGo staff accounts."
        />
      </div>
    );
  }
  return <>{children}</>;
}

/** 403-style screen when a linked page needs a permission the user lacks. */
export function RequirePermission({
  permission,
  children,
}: {
  permission: string;
  children: ReactNode;
}) {
  const { hasPermission } = useAuth();
  if (!hasPermission(permission)) {
    return (
      <EmptyState
        title="Not permitted"
        description={`Your account lacks the "${permission}" permission.`}
      />
    );
  }
  return <>{children}</>;
}
