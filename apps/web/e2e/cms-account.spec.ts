import { execSync } from "node:child_process";
import path from "node:path";
import { expect, test } from "@playwright/test";

/**
 * Phase-14: CMS publishes reach the site without a deploy (banner strip,
 * FAQ section, offer hero, CMS policy page) and the customer account
 * covers register → trips → saved traveller → privacy export.
 */

const API_DIR = path.resolve(__dirname, "..", "..", "api");

function seedCms(workerIndex: number) {
  execSync(
    `php artisan tinker --execute="include 'e2e_cms_setup.php';"`,
    {
      cwd: API_DIR,
      env: { ...process.env, E2E_TAG: `-${workerIndex}` },
      stdio: "pipe",
    },
  );
}

test.beforeEach(({ }, testInfo) => {
  seedCms(testInfo.workerIndex);
});

test.describe("CMS content", () => {
  test("published banner renders on the homepage", async ({ page }) => {
    await page.goto("/");
    await expect(page.getByText(/E2E Banner/).first()).toBeVisible();
  });

  test("published FAQ renders on the homepage", async ({ page }) => {
    await page.goto("/");
    await expect(page.getByText(/E2E FAQ Question/).first()).toBeVisible();
  });

  test("published offer takes the offers-hero slot", async ({ page }) => {
    await page.goto("/offers");
    await expect(page.getByText(/E2E Offer/).first()).toBeVisible();
  });

  test("CMS page wins over the static info registry", async ({ page }, testInfo) => {
    // dedicated slug — only the CMS can serve it
    await page.goto(`/info/e2e-cms-page-${testInfo.workerIndex}`);
    await expect(page.locator("h1")).toContainText(/E2E Policy Page/);
    await expect(page.getByText("From the CMS")).toBeVisible();
  });
});

test.describe("customer account", () => {
  test("register → trips → saved traveller → privacy export", async ({ page }, testInfo) => {
    const email = `e2e${testInfo.workerIndex}${Date.now() % 100000}@skygo.test`;

    await page.goto("/account");
    await page.getByRole("button", { name: "New here? Create an account" }).click();
    await page.locator("label:has-text('Full name') input").fill("E2E Traveller");
    await page.locator("label:has-text('Email') input").fill(email);
    await page.locator("label:has-text('Password') input").fill("e2e-password-1");
    await page.getByRole("button", { name: "Create account", exact: true }).click();

    // lands on trips (empty state → search CTA)
    await expect(page.getByText("No trips yet.")).toBeVisible({ timeout: 15_000 });

    // saved traveller
    await page.getByRole("button", { name: "Travellers" }).click();
    await page.getByRole("button", { name: "+ Add traveller" }).click();
    await page.locator("label:has-text('First name') input").fill("Mona");
    await page.locator("label:has-text('Last name') input").fill("E2E");
    await page.getByRole("button", { name: "Save", exact: true }).click();
    await expect(page.getByText("Mona E2E")).toBeVisible();

    // privacy export echoes the account email
    await page.getByRole("button", { name: "Privacy" }).click();
    await page.getByRole("button", { name: "Export my data" }).click();
    await expect(page.locator("pre").getByText(email)).toBeVisible();
  });
});
