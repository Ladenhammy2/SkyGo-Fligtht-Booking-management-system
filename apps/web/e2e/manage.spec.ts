import { execSync } from "node:child_process";
import path from "node:path";
import { expect, test } from "@playwright/test";

/**
 * Phase-10 gate: book + settle via API → /manage lookup (PNR+surname) →
 * contact edit → assistance → OTP step-up (code read from the dev
 * notification outbox) → flight change → cancel → 24h refund.
 * Requires API :8000 + web dev :3001 + queue worker (settle is queued).
 */

const API = "http://127.0.0.1:8000/api/v1";
const API_DIR = path.resolve(__dirname, "..", "..", "api");
const SURNAME = "Managee2e";

async function j(
  p: string,
  opts: { method?: string; token?: string; body?: unknown } = {},
): Promise<Record<string, unknown>> {
  const url = `${API}${p}${opts.token ? `${p.includes("?") ? "&" : "?"}token=${opts.token}` : ""}`;
  const r = await fetch(url, {
    method: opts.method ?? "GET",
    headers: { "Content-Type": "application/json", Accept: "application/json" },
    body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
  });
  const json = (await r.json()) as { data?: Record<string, unknown>; message?: string };
  if (!r.ok) throw new Error(`${opts.method ?? "GET"} ${p} → ${r.status}: ${json.message ?? "?"}`);
  return json.data ?? (json as Record<string, unknown>);
}

const sleep = (ms: number) => new Promise((r) => setTimeout(r, ms));

/** draft → travellers → hold → fake-rail settle → returns {pnr, id} */
async function settleBooking(): Promise<{ pnr: string; id: number }> {
  const b = await j("/bookings", {
    method: "POST",
    body: {
      flights: [131], families: [2], pax: { ADT: 1 },
      contact_email: "e2e@manage.dev",
    },
  });
  const pnr = b.pnr as string;
  const token = b.access_token as string;
  await j(`/bookings/${pnr}/travellers`, {
    method: "PUT", token,
    body: {
      contact_email: "e2e@manage.dev",
      passengers: [{ type: "ADT", title: "Mr", first_name: "E2e", last_name: SURNAME, dob: "1990-02-14" }],
    },
  });
  await j(`/bookings/${pnr}/hold`, { method: "POST", token });
  const pay = await j(`/bookings/${pnr}/payments`, {
    method: "POST", token, body: { provider: "fake" },
  });
  await j(`/payments/${pay.reference as string}/simulate`, {
    method: "POST", token, body: { outcome: "succeeded" },
  });
  // settle is queued — gentle poll: guest throttle keys are domain|ip
  // SHARED across routes, so 1s polling would burn the 60/min bucket
  // for both parallel projects
  for (let i = 0; i < 30; i++) {
    await sleep(2000);
    const s = await j(`/payments/${pay.reference as string}`, { token });
    if (s.status === "succeeded") return { pnr, id: b.id as number };
  }
  throw new Error(`payment ${pay.reference as string} never settled`);
}

/** latest OTP code for this booking from the dev notification outbox */
function readOtp(bookingId: number): string {
  const out = execSync(
    `php artisan tinker --execute="echo DB::table('notifications')->where('booking_id',${bookingId})->where('template_key','manage_otp')->orderByDesc('id')->value('payload');"`,
    { cwd: API_DIR, encoding: "utf-8" },
  );
  const m = out.match(/\{[\s\S]*\}/)?.[0];
  const code = m ? (JSON.parse(m) as { code?: string }).code : undefined;
  if (!code) throw new Error(`no OTP in outbox for booking ${bookingId}: ${out}`);
  return code;
}

test.describe("manage booking", () => {
  test.setTimeout(150_000);

  test.beforeAll(async () => {
    // warm Next dev's cold compile of /manage — parallel projects
    // otherwise race the chunk manifest and one crashes on it
    for (let i = 0; i < 30; i++) {
      const r = await fetch(`${process.env.WEB_BASE_URL ?? "http://localhost:3001"}/manage`);
      if (r.ok) return;
      await sleep(2000);
    }
  });

  test("lookup → edit → OTP → change flight → cancel + refund", async ({ page }) => {
    page.on("pageerror", (e) => console.log("PAGEERROR:", e.message));
    const { pnr, id } = await settleBooking();

    await page.goto("/manage");
    await page.getByPlaceholder("e.g. KX7Q2P").fill(pnr);
    await page.getByPlaceholder("As on your ticket").fill(SURNAME);
    await page.getByRole("button", { name: "Find my booking" }).click();
    await expect(page.getByText(pnr)).toBeVisible({ timeout: 30_000 });

    // contact edit (access-token scope)
    await page.getByRole("button", { name: "Edit", exact: true }).click();
    await page.getByPlaceholder("Phone (optional)").fill("+249900000001");
    await page.getByRole("button", { name: "Save", exact: true }).click();
    await expect(page.getByText("Contact details saved.")).toBeVisible({ timeout: 15_000 });
    await expect(page.getByText("+249900000001")).toBeVisible();

    // assistance (access-token scope)
    await page.getByRole("button", { name: "Assistance" }).click();
    await page.getByPlaceholder("e.g. WCHR, UMNR, VGML").fill("WCHR");
    await page.getByRole("button", { name: "Save", exact: true }).click();
    await expect(page.getByText("Assistance saved.")).toBeVisible({ timeout: 15_000 });
    await expect(page.getByText("WCHR")).toBeVisible();

    // OTP step-up — code pulled from the dev notification outbox
    await page.getByRole("button", { name: "Email me a code" }).click();
    await expect(page.getByText("Code sent — check your email.")).toBeVisible({ timeout: 15_000 });
    const code = readOtp(id);
    await page.getByPlaceholder("6-digit code").fill(code);
    await page.getByRole("button", { name: "Verify", exact: true }).click();
    await expect(page.getByText(/Verified — sensitive actions unlocked/)).toBeVisible({ timeout: 15_000 });

    // flight change: 131 (2026-12-08) → 132 (2026-12-11)
    await page.getByRole("button", { name: "Change this flight" }).click();
    await page.locator('input[type="date"]').fill("2026-12-11");
    await page.getByRole("button", { name: "Search flights" }).click();
    const offer = page.getByRole("button", { name: /Flex/i }).first();
    await expect(offer).toBeVisible({ timeout: 30_000 });
    await offer.click();
    await expect(page.getByText(/Difference:/)).toBeVisible({ timeout: 15_000 });
    await page.getByRole("button", { name: "Confirm change" }).click();
    await expect(page.getByText(/Flight changed|Changed — refund/)).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText("2026-12-11")).toBeVisible();

    // cancel → 24h full refund
    await page.getByRole("button", { name: "Check refund amount" }).click();
    await expect(page.getByText(/Refund:/)).toBeVisible({ timeout: 15_000 });
    page.once("dialog", (d) => void d.accept());
    await page.getByRole("button", { name: "Cancel booking", exact: true }).click();
    await expect(page.getByText(/Cancelled — refund .* issued/)).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText("cancelled", { exact: true })).toBeVisible();
  });
});
