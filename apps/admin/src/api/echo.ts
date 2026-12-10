/**
 * Lazy Echo singleton — the ops board subscribes `private-ops.{company}`
 * over Reverb. Same-origin in dev via the vite `/reverb` ws proxy; in
 * production point VITE_REVERB_* at the real socket host.
 *
 * Private-channel auth posts to the bearer-friendly API route
 * (`/api/v1/broadcasting/auth`) with the same token + tenant headers the
 * REST client uses.
 */
import Echo from "laravel-echo";
import Pusher from "pusher-js";
import { API_BASE, getTenantSelection, getToken } from "./client";

declare global {
  interface Window {
    Pusher?: typeof Pusher;
  }
}
window.Pusher = Pusher;

let echo: Echo<"reverb"> | null = null;

export function getEcho(): Echo<"reverb"> | null {
  if (!getToken()) return null;
  if (echo) return echo;

  const env = import.meta.env;
  echo = new Echo<"reverb">({
    broadcaster: "reverb",
    key: (env.VITE_REVERB_APP_KEY as string | undefined) ?? "local-key",
    wsHost: (env.VITE_REVERB_HOST as string | undefined) ?? window.location.hostname,
    wsPort: Number((env.VITE_REVERB_PORT as string | undefined) ?? window.location.port) || 443,
    wssPort: Number((env.VITE_REVERB_PORT as string | undefined) ?? window.location.port) || 443,
    wsPath: (env.VITE_REVERB_PATH as string | undefined) ?? "/reverb",
    forceTLS: window.location.protocol === "https:",
    disableStats: true,
    enabledTransports: ["ws", "wss"],
    authEndpoint: `${API_BASE}/broadcasting/auth`,
    auth: {
      headers: {
        Accept: "application/json",
        "X-Requested-With": "XMLHttpRequest",
        ...(getToken() ? { Authorization: `Bearer ${getToken() ?? ""}` } : {}),
        ...(getTenantSelection().company_id !== null
          ? { "X-Company-Id": String(getTenantSelection().company_id) }
          : {}),
      },
    },
  });

  return echo;
}

/** Drop the socket (logout / tenant switch) so auth re-resolves cleanly. */
export function disconnectEcho(): void {
  echo?.disconnect();
  echo = null;
}
