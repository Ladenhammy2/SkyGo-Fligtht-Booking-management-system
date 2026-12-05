import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useState,
  type ReactNode,
} from "react";
import { api, getToken, setToken } from "@/api/client";
import type { AuthTokens, Me, User } from "@/api/types";

export type LoginResult = { kind: "ok" } | { kind: "2fa" };

interface AuthState {
  /** Null while restoring the session on first paint. */
  ready: boolean;
  user: User | null;
  login: (email: string, password: string) => Promise<LoginResult>;
  submitOtp: (code: string) => Promise<void>;
  logout: () => Promise<void>;
  hasPermission: (permission: string) => boolean;
  isSuperAdmin: boolean;
}

const AuthContext = createContext<AuthState | null>(null);

function applyTokens(tokens: AuthTokens): User {
  setToken(tokens.access_token);
  return tokens.user;
}

export function AuthProvider({ children }: { children: ReactNode }) {
  const [ready, setReady] = useState(false);
  const [user, setUser] = useState<User | null>(null);

  // Restore session from the persisted bearer token.
  useEffect(() => {
    const run = { cancelled: false };
    void (async () => {
      if (getToken()) {
        try {
          const me = await api.get<Me>("/me");
          if (!run.cancelled) setUser(me.user);
        } catch {
          setToken(null);
        }
      }
      if (!run.cancelled) setReady(true);
    })();
    return () => {
      run.cancelled = true;
    };
  }, []);

  const login = useCallback(
    async (email: string, password: string): Promise<LoginResult> => {
      const res = await api.post<AuthTokens | { two_factor: true }>("/login", {
        email,
        password,
      });
      if ("two_factor" in res) {
        return { kind: "2fa" };
      }
      setUser(applyTokens(res));
      return { kind: "ok" };
    },
    [],
  );

  const submitOtp = useCallback(async (code: string) => {
    const field = /^\d+$/.test(code) ? "code" : "recovery_code";
    const tokens = await api.post<AuthTokens>("/two-factor-challenge", {
      [field]: code,
    });
    setUser(applyTokens(tokens));
  }, []);

  const logout = useCallback(async () => {
    try {
      await api.post("/logout");
    } finally {
      setToken(null);
      setUser(null);
    }
  }, []);

  const isSuperAdmin = user?.roles.includes("super-admin") ?? false;

  const value = useMemo<AuthState>(
    () => ({
      ready,
      user,
      login,
      submitOtp,
      logout,
      isSuperAdmin,
      hasPermission: (permission) =>
        isSuperAdmin || (user?.permissions.includes(permission) ?? false),
    }),
    [ready, user, login, submitOtp, logout, isSuperAdmin],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error("useAuth must be used inside <AuthProvider>");
  return ctx;
}
