import { execSync } from "node:child_process";
import path from "node:path";
import { expect, test } from "@playwright/test";

/**
 * Phase-12: book + settle on a dedicated flight → ops cancels it →
 * /manage shows the disruption banner → OTP step-up → free rebook onto
 * the offered alternative → second booking → voucher refund.
 * Dedicated SK998/SK999 fixtures keep this spec independent of the
 * shared SK131/SK132 traffic other specs book.
 */

const API = "http://127.0.0.1:8000/api/v1";
const API_DIR = path.resolve(__dirname, "..", "..", "api");
const SURNAME = "Disrupte2e";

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

let flightId = 0;
let familyId = 0;

function ensureFixture(workerIndex: number): void {
  if (flightId !== 0) return;
  const out = execSync(
    `php artisan tinker --execute="include 'e2e_disruption_setup.php';"`,
    {
      cwd: API_DIR, encoding: "utf-8",
      env: { ...process.env, E2E_TAG: String(workerIndex) },
    },
  );
  const ids = JSON.parse(out.match(/\{[\s\S]*\}/)?.[0] ?? "{}") as Record<string, number | string>;
  if (!ids.flight_id || !ids.alt_id) throw new Error(`fixture failed: ${out}`);
  flightId = Number(ids.flight_id);
  familyId = Number(ids.family_id);
}

/** (re)schedule + cancel the fixture flight via the real ops transition */
function cancelFlight(): void {
  execSync(
    `php artisan tinker --execute="DB::table('flights')->where('id',${flightId})->update(['status'=>'scheduled']); app(App\\Domain\\Operations\\Services\\OperationsService::class)->setStatus(App\\Models\\Flight::withoutGlobalScopes()->find(${flightId}), App\\Domain\\Network\\Enums\\FlightStatus::Cancelled, 'e2e storm', null, null);"`,
    { cwd: API_DIR, encoding: "utf-8" },
  );
}

/** draft → travellers → hold → fake-rail settle on the fixture flight */
async function settleBooking(): Promise<{ pnr: string; id: number }> {
  const b = await j("/bookings", {
    method: "POST",
    body: {
      flights: [flightId], families: [familyId], pax: { ADT: 1 },
      contact_email: "e2e@disrupt.dev",
    },
  });
  const pnr = b.pnr as string;
  const token = b.access_token as string;
  await j(`/bookings/${pnr}/travellers`, {
    method: "PUT", token,
    body: {
      contact_email: "e2e@disrupt.dev",
      passengers: [{ type: "ADT", title: "Ms", first_name: "E2e", last_name: SURNAME, dob: "1990-02-14" }],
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

async function openManage(page: import("@playwright/test").Page, pnr: string): Promise<void> {
  await page.goto("/manage");
  await page.getByPlaceholder("e.g. KX7Q2P").fill(pnr);
  await page.getByPlaceholder("As on your ticket").fill(SURNAME);
  await page.getByRole("button", { name: "Find my booking" }).click();
  await expect(page.getByText(pnr)).toBeVisible({ timeout: 30_000 });
}

async function verifyOtp(page: import("@playwright/test").Page, id: number): Promise<void> {
  await page.getByRole("button", { name: "Email me a code" }).click();
  await expect(page.getByText("Code sent — check your email.")).toBeVisible({ timeout: 15_000 });
  const code = readOtp(id);
  await page.getByPlaceholder("6-digit code").fill(code);
  await page.getByRole("button", { name: "Verify", exact: true }).click();
  await expect(page.getByText(/Verified — sensitive actions unlocked/)).toBeVisible({ timeout: 15_000 });
}

test.describe("disruption self-service", () => {
  test.setTimeout(150_000);

  test.beforeAll(async ({}, testInfo) => {
    ensureFixture(testInfo.workerIndex);
    for (let i = 0; i < 30; i++) {
      const r = await fetch(`${process.env.WEB_BASE_URL ?? "http://localhost:3001"}/manage`);
      if (r.ok) return;
      await sleep(2000);
    }
  });

  test("cancel → banner → OTP → free rebook onto the offered flight", async ({ page }) => {
    page.on("pageerror", (e) => console.log("PAGEERROR:", e.message));
    const { pnr, id } = await settleBooking();
    cancelFlight();

    await openManage(page, pnr);
    await expect(page.getByText("Flight cancelled")).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText("e2e storm")).toBeVisible();
    // rebook is OTP-gated — button demands verification first
    await expect(page.getByRole("button", { name: "Verify to rebook" })).toBeVisible();
    // pick the first offered alternative — dev fixtures accumulate on
    // this route, so capture its number rather than assuming ours
    const firstCard = page.locator("label", {
      has: page.locator('input[name="disruption-flight"]'),
    }).first();
    await firstCard.locator("input").check();
    const pickedNo = (await firstCard.innerText()).match(/SK\d+/)?.[0] ?? "";
    expect(pickedNo).not.toBe("");
    await verifyOtp(page, id);
    await page.getByRole("button", { name: "Move me (free)" }).click();
    await expect(
      page.getByText(/Rebooked — your updated itinerary is below/),
    ).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText(pickedNo).first()).toBeVisible();
  });

  test("cancel → banner → OTP → voucher refund", async ({ page }) => {
    page.on("pageerror", (e) => console.log("PAGEERROR:", e.message));
    const { pnr, id } = await settleBooking();
    cancelFlight();

    await openManage(page, pnr);
    await expect(page.getByText("Flight cancelled")).toBeVisible({ timeout: 30_000 });
    await verifyOtp(page, id);
    await page.getByRole("button", { name: "Take a voucher" }).click();
    await expect(page.getByText(/Travel voucher issued/)).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText("cancelled", { exact: true })).toBeVisible();
  });
});
