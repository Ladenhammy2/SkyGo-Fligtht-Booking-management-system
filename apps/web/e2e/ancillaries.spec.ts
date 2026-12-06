import { execSync } from "node:child_process";
import path from "node:path";
import { expect, test } from "@playwright/test";

/**
 * Phase-11 gate: manage booking → OTP → buy an extra (scoped catalogue,
 * running total) → fake-rail servicing payment → EMD line issued → void.
 * Requires API :8000 + web dev :3001 + queue worker (settle is queued).
 */

const API = "http://127.0.0.1:8000/api/v1";
const API_DIR = path.resolve(__dirname, "..", "..", "api");
const SURNAME = "Ance2e";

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

async function settleBooking(): Promise<{ pnr: string; id: number }> {
  const b = await j("/bookings", {
    method: "POST",
    body: {
      flights: [131], families: [2], pax: { ADT: 1 },
      contact_email: "e2e@anc.dev",
    },
  });
  const pnr = b.pnr as string;
  const token = b.access_token as string;
  await j(`/bookings/${pnr}/travellers`, {
    method: "PUT", token,
    body: {
      contact_email: "e2e@anc.dev",
      passengers: [{ type: "ADT", title: "Mr", first_name: "Anc", last_name: SURNAME, dob: "1990-02-14" }],
    },
  });
  await j(`/bookings/${pnr}/hold`, { method: "POST", token });
  const pay = await j(`/bookings/${pnr}/payments`, {
    method: "POST", token, body: { provider: "fake" },
  });
  await j(`/payments/${pay.reference as string}/simulate`, {
    method: "POST", token, body: { outcome: "succeeded" },
  });
  for (let i = 0; i < 30; i++) {
    await sleep(2000);
    const s = await j(`/payments/${pay.reference as string}`, { token });
    if (s.status === "succeeded") return { pnr, id: b.id as number };
  }
  throw new Error(`payment ${pay.reference as string} never settled`);
}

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

test.describe("manage ancillaries", () => {
  test.setTimeout(180_000);

  test.beforeAll(async () => {
    for (let i = 0; i < 30; i++) {
      const r = await fetch(`${process.env.WEB_BASE_URL ?? "http://localhost:3001"}/manage`);
      if (r.ok) return;
      await sleep(2000);
    }
  });

  test("lookup → OTP → buy bag → sim pay → EMD issued → void", async ({ page }) => {
    page.on("pageerror", (e) => console.log("PAGEERROR:", e.message));
    const { pnr, id } = await settleBooking();

    // lookup + OTP step-up (extras purchase is money-moving)
    await page.goto("/manage");
    await page.getByPlaceholder("e.g. KX7Q2P").fill(pnr);
    await page.getByPlaceholder("As on your ticket").fill(SURNAME);
    await page.getByRole("button", { name: "Find my booking" }).click();
    await expect(page.getByText(pnr)).toBeVisible({ timeout: 30_000 });

    await page.getByRole("button", { name: "Email me a code" }).click();
    await expect(page.getByText("Code sent — check your email.")).toBeVisible({ timeout: 15_000 });
    await page.getByPlaceholder("6-digit code").fill(readOtp(id));
    await page.getByRole("button", { name: "Verify", exact: true }).click();
    await expect(page.getByText(/Verified — sensitive actions unlocked/)).toBeVisible({ timeout: 15_000 });

    // open the scoped catalogue and add one bag for the pax
    await page.getByRole("button", { name: "Add extras" }).click();
    const addBag = page.getByRole("button", { name: "Add Extra bag 23kg" });
    await expect(addBag).toBeVisible({ timeout: 30_000 });
    await addBag.click();
    await expect(page.getByText(/1 item selected/)).toBeVisible();

    // "Add & pay" → fake rail → sim → settle → return to confirmation
    await page.getByRole("button", { name: "Add & pay" }).click();
    await expect(page.getByText("Simulated hosted payment page")).toBeVisible({ timeout: 30_000 });
    await page.getByRole("button", { name: "Pay now" }).click();
    await expect(page.getByText("Payment settled")).toBeVisible({ timeout: 90_000 });
    await page.getByRole("link", { name: "Back to your booking" }).click();
    await expect(page.getByText("You're booked")).toBeVisible({ timeout: 30_000 });

    // back to manage — the issued EMD line is listed with its number
    await page.goto("/manage");
    await page.getByPlaceholder("e.g. KX7Q2P").fill(pnr);
    await page.getByPlaceholder("As on your ticket").fill(SURNAME);
    await page.getByRole("button", { name: "Find my booking" }).click();
    await expect(page.getByText(/Extra bag 23kg/)).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText(/\[EMD-/)).toBeVisible();

    // second OTP → void the EMD → refunded notice + voided chip
    await page.getByRole("button", { name: "Email me a code" }).click();
    await expect(page.getByText("Code sent — check your email.")).toBeVisible({ timeout: 15_000 });
    await page.getByPlaceholder("6-digit code").fill(readOtp(id));
    await page.getByRole("button", { name: "Verify", exact: true }).click();
    await expect(page.getByText(/Verified — sensitive actions unlocked/)).toBeVisible({ timeout: 15_000 });

    await page.getByRole("button", { name: "Void" }).click();
    await expect(page.getByText(/EMD voided/)).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText("voided", { exact: true })).toBeVisible();
  });
});
