import { execSync } from "node:child_process";
import path from "node:path";
import { expect, test } from "@playwright/test";

/**
 * Phase-13: book + settle on a dedicated flight inside the check-in
 * window → /manage renders the segment card → seat pick from the
 * mini-grid → boarding pass card with BCBP QR → gate scan + manifest
 * reconciliation verified through the real services via tinker.
 * A second passenger path exercises auto-assign (no explicit seat).
 */

const API = "http://127.0.0.1:8000/api/v1";
const API_DIR = path.resolve(__dirname, "..", "..", "api");
const SURNAME = "Checkine2e";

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
let flightNo = "";

function ensureFixture(workerIndex: number): void {
  if (flightId !== 0) return;
  const out = execSync(
    `php artisan tinker --execute="include 'e2e_checkin_setup.php';"`,
    {
      cwd: API_DIR, encoding: "utf-8",
      env: { ...process.env, E2E_TAG: String(workerIndex) },
    },
  );
  const ids = JSON.parse(out.match(/\{[\s\S]*\}/)?.[0] ?? "{}") as Record<string, number | string>;
  if (!ids.flight_id || !ids.family_id) throw new Error(`fixture failed: ${out}`);
  flightId = Number(ids.flight_id);
  familyId = Number(ids.family_id);
  flightNo = String(ids.flight_number);
}

/** draft → travellers → hold → fake-rail settle on the fixture flight */
async function settleBooking(pax = 1): Promise<{ pnr: string; id: number }> {
  const b = await j("/bookings", {
    method: "POST",
    body: {
      flights: [flightId], families: [familyId], pax: { ADT: pax },
      contact_email: "e2e@checkin.dev",
    },
  });
  const pnr = b.pnr as string;
  const token = b.access_token as string;
  const travellers = Array.from({ length: pax }, () => ({
    type: "ADT", title: "Ms",
    first_name: "E2e", last_name: SURNAME, dob: "1990-02-14",
  }));
  await j(`/bookings/${pnr}/travellers`, {
    method: "PUT", token,
    body: { contact_email: "e2e@checkin.dev", passengers: travellers },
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

async function openManage(page: import("@playwright/test").Page, pnr: string): Promise<void> {
  await page.goto("/manage");
  await page.getByPlaceholder("e.g. KX7Q2P").fill(pnr);
  await page.getByPlaceholder("As on your ticket").fill(SURNAME);
  await page.getByRole("button", { name: "Find my booking" }).click();
  await expect(page.getByText(pnr)).toBeVisible({ timeout: 30_000 });
}

/** gate-scan the issued pass + pull reconciliation, via the real services */
function gateScanAndRecon(passNo: string): { result: string; boarded: number } {
  const out = execSync(
    `php artisan tinker --execute="` +
    `$flight = App\\Models\\Flight::withoutGlobalScopes()->find(${flightId});` +
    `$r = app(App\\Domain\\Checkin\\Services\\GateScanService::class)->scan('${passNo}', $flight, 'G1', null, 'e2e-'.str()->random(6));` +
    `$recon = app(App\\Domain\\Checkin\\Services\\CheckinService::class)->reconciliation($flight);` +
    `echo json_encode(['result' => $r['result']->value, 'boarded' => $recon['boarded']]);"`,
    { cwd: API_DIR, encoding: "utf-8" },
  );
  const m = out.match(/\{[\s\S]*\}/)?.[0];
  if (!m) throw new Error(`scan/recon failed: ${out}`);
  return JSON.parse(m) as { result: string; boarded: number };
}

test.describe("self-service check-in", () => {
  test.setTimeout(150_000);

  test.beforeAll(async ({}, testInfo) => {
    ensureFixture(testInfo.workerIndex);
    for (let i = 0; i < 30; i++) {
      const r = await fetch(`${process.env.WEB_BASE_URL ?? "http://localhost:3001"}/manage`);
      if (r.ok) return;
      await sleep(2000);
    }
  });

  test("book → manage check-in → seat pick → BCBP pass → gate boards pax", async ({ page }) => {
    page.on("pageerror", (e) => console.log("PAGEERROR:", e.message));
    const { pnr } = await settleBooking(1);
    await openManage(page, pnr);

    // segment card inside the window
    await expect(page.getByText(flightNo).first()).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText(/Open until/)).toBeVisible();

    // pick a seat from the mini-grid
    await page.getByRole("button", { name: "Choose seat (or auto-assign)" }).click();
    await expect(page.getByText(/Pick a seat/)).toBeVisible();
    const cellA = page.locator("button", { hasText: /^A$/ }).first();
    await cellA.click();
    await expect(page.getByRole("button", { name: /Seat 9A/ })).toBeVisible();

    // travel doc required for the pass
    await page.getByPlaceholder("Passport / ID number (required for the pass)").fill("P99881");
    await page.getByRole("button", { name: "Check in" }).click();

    // boarding pass card: pass number + QR svg + PDF link
    const passNo = page.getByText(/BP\d{10}/);
    await expect(passNo).toBeVisible({ timeout: 30_000 });
    await expect(page.locator("span.h-16 svg")).toBeVisible();
    await expect(page.getByRole("link", { name: "Boarding pass PDF" })).toBeVisible();
    await expect(page.getByText("All checked in")).toBeVisible();

    // gate scan the issued pass — DB-verified, boards the pax
    const { result, boarded } = gateScanAndRecon((await passNo.innerText()).trim());
    expect(result).toBe("ok");
    expect(boarded).toBeGreaterThanOrEqual(1);

    // the manage card now shows the boarded state
    await openManage(page, pnr);
    await expect(page.getByText(/boarded/)).toBeVisible({ timeout: 30_000 });
  });

  test("auto-assign issues a pass without a seat pick", async ({ page }) => {
    page.on("pageerror", (e) => console.log("PAGEERROR:", e.message));
    const { pnr } = await settleBooking(1);
    await openManage(page, pnr);
    await expect(page.getByText(flightNo).first()).toBeVisible({ timeout: 30_000 });

    await page.getByPlaceholder("Passport / ID number (required for the pass)").fill("P11223");
    await page.getByRole("button", { name: "Check in" }).click();

    await expect(page.getByText(/BP\d{10}/)).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText(/seat/)).toBeVisible();
    await expect(page.getByText("All checked in")).toBeVisible();
  });
});
