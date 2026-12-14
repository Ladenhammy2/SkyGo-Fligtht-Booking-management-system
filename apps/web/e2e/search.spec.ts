import { expect, test } from "@playwright/test";

/**
 * Phase-7 gate: search → fare select on desktop + mobile.
 * Requires the API at :8000 and web dev server at :3001
 * (pnpm dev in apps/web), with the seeded SkyGo fixtures.
 */

const SEARCH_URL = "/results?o=JUB&d=DXB&date=2026-12-08&adt=1";

test.describe("search → fare select", () => {
  test("results render offers grouped by booking class", async ({ page }) => {
    await page.goto(SEARCH_URL);
    await expect(page.locator("article")).toHaveCount(1);
    // offers sorted cheapest first — all three priced classes present
    await expect(page.getByText("Economy Promo")).toBeVisible();
    await expect(page.getByText("Economy Flex")).toBeVisible();
    await expect(page.getByText("Business Flex").first()).toBeVisible();
  });

  test("select a fare → running total bar → continue to /book", async ({
    page,
  }) => {
    await page.goto(SEARCH_URL);
    await page
      .getByRole("button", { name: "Select", exact: true })
      .first()
      .click();
    await expect(page.getByText("Outbound selected")).toBeVisible();
    const cta = page.getByRole("button", { name: /Continue/ });
    await expect(cta).toBeEnabled();
    await cta.click();
    await page.waitForURL(/\/book\?flights=\d+&classes=\d+/, {
      timeout: 30_000,
    });
    await expect(
      page.getByRole("heading", { name: "Review", exact: true }),
    ).toBeVisible();
  });

  test("filters constrain the list", async ({ page }) => {
    await page.goto(SEARCH_URL);
    await expect(page.locator("article")).toHaveCount(1);
    // departure-time band with 0 matches → empty state
    await page.getByLabel("Before 6am").check();
    await expect(page.getByText("No flights match your filters")).toBeVisible();
    // matching band → card returns
    await page.getByLabel("After 6pm").check();
    await expect(page.locator("article")).toHaveCount(1);
    await page.getByRole("button", { name: "Reset all" }).click();
    await expect(page.locator("article")).toHaveCount(1);
  });

  test("departed/absent dates show empty state, never the flight", async ({
    page,
  }) => {
    await page.goto("/results?o=JUB&d=DXB&date=2026-12-09&adt=1");
    // 2026-12-09 has no published JUB→DXB flight
    await expect(page.locator("article")).toHaveCount(0);
  });
});
