import createClient, { type Middleware } from "openapi-fetch";
import type { paths } from "./generated/schema";

export interface ApiClientOptions {
  baseUrl: string;
  /** Bearer/cookie auth is handled by the browser for SPA calls; supply a
   * token here only for server-side or non-cookie contexts. */
  getIdempotencyKey?: () => string;
}

const idempotencyMiddleware = (getKey?: () => string): Middleware => ({
  onRequest({ request }) {
    // Booking/payment mutations MUST carry an Idempotency-Key (spec rule 6).
    if (request.method !== "GET" && request.method !== "HEAD") {
      if (!request.headers.has("Idempotency-Key") && getKey) {
        request.headers.set("Idempotency-Key", getKey());
      }
    }
    request.headers.set("Accept", "application/json");
    request.headers.set("X-Requested-With", "XMLHttpRequest");
    return request;
  },
});

export function createApiClient({ baseUrl, getIdempotencyKey }: ApiClientOptions) {
  const client = createClient<paths>({ baseUrl, credentials: "include" });
  client.use(idempotencyMiddleware(getIdempotencyKey));
  return client;
}

export type ApiClient = ReturnType<typeof createApiClient>;
