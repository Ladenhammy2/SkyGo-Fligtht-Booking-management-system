/**
 * Fetch wrapper for the SkyGo API.
 * - Bearer token from localStorage (`skygo.token`).
 * - Company/branch context headers from localStorage (`skygo.tenant`),
 *   matching ResolveCompanyContext middleware.
 * - Unwraps the `{ data }` envelope; throws ApiError on the `{ error }` envelope.
 * - `credentials: "include"` so Fortify's transient 2FA session cookie flows
 *   through the Vite proxy (login → two-factor-challenge).
 */

const TOKEN_KEY = "skygo.token";
const TENANT_KEY = "skygo.tenant";
export const API_BASE: string = (import.meta.env.VITE_API_URL as string | undefined) ?? "/api/v1";

export interface TenantSelection {
  company_id: number | null;
  branch_id: number | null;
}

export class ApiError extends Error {
  readonly status: number;
  readonly code: string;
  readonly fields: Record<string, string[]> | undefined;
  readonly details: { fields?: Record<string, string[]>; errors?: string[] } | undefined;

  constructor(
    status: number,
    code: string,
    message: string,
    fields?: Record<string, string[]>,
    details?: { fields?: Record<string, string[]>; errors?: string[] },
  ) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.code = code;
    this.fields = fields;
    this.details = details;
  }
}

export function getToken(): string | null {
  return localStorage.getItem(TOKEN_KEY);
}

export function setToken(token: string | null): void {
  if (token === null) {
    localStorage.removeItem(TOKEN_KEY);
  } else {
    localStorage.setItem(TOKEN_KEY, token);
  }
}

export function getTenantSelection(): TenantSelection {
  try {
    const raw = localStorage.getItem(TENANT_KEY);
    if (raw) return JSON.parse(raw) as TenantSelection;
  } catch {
    // corrupted value — fall through to default
  }
  return { company_id: null, branch_id: null };
}

export function setTenantSelection(sel: TenantSelection): void {
  localStorage.setItem(TENANT_KEY, JSON.stringify(sel));
}

export interface ApiOptions {
  method?: "GET" | "POST" | "PUT" | "PATCH" | "DELETE";
  body?: unknown;
  params?: Record<string, string | number | boolean | undefined>;
  /** Raw-path escape hatch (e.g. invite acceptance is public). */
  absolutePath?: string;
}

async function request<T>(path: string, opts: ApiOptions = {}): Promise<T> {
  const url = new URL(opts.absolutePath ?? `${API_BASE}${path}`, window.location.origin);
  for (const [key, value] of Object.entries(opts.params ?? {})) {
    if (value !== undefined && value !== "") {
      url.searchParams.set(key, String(value));
    }
  }

  const headers: Record<string, string> = {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  };
  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  const tenant = getTenantSelection();
  if (tenant.company_id !== null) headers["X-Company-Id"] = String(tenant.company_id);
  if (tenant.branch_id !== null) headers["X-Branch-Id"] = String(tenant.branch_id);
  if (opts.body !== undefined) headers["Content-Type"] = "application/json";

  const res = await fetch(url.toString(), {
    method: opts.method ?? "GET",
    headers,
    credentials: "include",
    body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
  });

  const json = (await res.json().catch(() => null)) as
    | { data?: T; error?: { code?: string; message?: string; details?: { fields?: Record<string, string[]>; errors?: string[] } }; two_factor?: boolean }
    | null;

  if (!res.ok) {
    const err = json?.error;
    throw new ApiError(
      res.status,
      err?.code ?? "http_error",
      err?.message ?? `Request failed (${String(res.status)})`,
      err?.details?.fields,
      err?.details,
    );
  }

  // A 200 that isn't JSON (e.g. a followed redirect to an HTML page) has no
  // usable payload — throw rather than return null into caller property reads.
  if (json === null) {
    throw new ApiError(res.status, "unexpected_response", "The server returned an unexpected response");
  }
  // 2FA challenge marker rides on a 200-level payload, pass through untouched.
  if (json.two_factor === true) return json as T;
  // Collections keep `data` + `meta` siblings — paginated lists ride
  // `meta.current_page`, custom envelopes like the ops board ride
  // `meta.window`. The caller needs both, so only unwrap payloads whose
  // `data` isn't an array travelling beside a `meta` envelope.
  if (
    typeof json === "object" &&
    "data" in json &&
    !(Array.isArray(json.data) && "meta" in json)
  ) {
    return json.data as T;
  }
  return json as T;
}

export const api = {
  get: <T>(path: string, params?: ApiOptions["params"]) => request<T>(path, { params }),
  post: <T>(path: string, body?: unknown, params?: ApiOptions["params"]) =>
    request<T>(path, { method: "POST", body, params }),
  put: <T>(path: string, body?: unknown) => request<T>(path, { method: "PUT", body }),
  patch: <T>(path: string, body?: unknown) => request<T>(path, { method: "PATCH", body }),
  delete: <T>(path: string) => request<T>(path, { method: "DELETE" }),
};

/** Authenticated file download — same headers as `request`, saved as `filename`. */
export async function apiDownload(path: string, filename: string): Promise<void> {
  const url = new URL(`${API_BASE}${path}`, window.location.origin);
  const headers: Record<string, string> = { "X-Requested-With": "XMLHttpRequest" };
  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  const tenant = getTenantSelection();
  if (tenant.company_id !== null) headers["X-Company-Id"] = String(tenant.company_id);
  if (tenant.branch_id !== null) headers["X-Branch-Id"] = String(tenant.branch_id);

  const res = await fetch(url.toString(), { headers, credentials: "include" });
  if (!res.ok) {
    throw new ApiError(res.status, "http_error", `Download failed (${String(res.status)})`);
  }
  const blob = await res.blob();
  const a = document.createElement("a");
  a.href = URL.createObjectURL(blob);
  a.download = filename;
  a.click();
  URL.revokeObjectURL(a.href);
}
