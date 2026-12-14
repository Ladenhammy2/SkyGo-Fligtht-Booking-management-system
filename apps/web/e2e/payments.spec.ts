import { expect, test } from "@playwright/test";

/**
 * Phase-9 gate: checkout → provider hand-off → signed webhook settle →
 * return (polling-verified) → confirmed confirmation + issued documents.
 * Requires API :8000 + web dev :3001 with the seeded SkyGo fixtures
 * (flight 131 SK501 2026-12-08, class 5 = Y Economy Flex w/ free seat selection)
 * and QUEUE_CONNECTION=sync-ish worker for webhook processing.
 */

const BOOK_URL = "/book?flights=131&classes=5&adt=1";

test.describe("payments", () => {
  // full checkout + hosted-page settle runs long under parallel dev load
  test.setTimeout(120_000);
  test("fake rail: hand-off → webhook settle → return → booked + docs", async ({
    page,
  }) => {
    await page.goto(BOOK_URL);

    await page.getByLabel(/Email for your booking/).fill("e2e@payments.dev");
    await page.getByRole("button", { name: /Continue as guest/ }).click();
    await page.getByPlaceholder("First name *").fill("E2E");
    await page.getByPlaceholder("Last name *").fill("Payer");
    await page.getByRole("button", { name: /Hold seats & continue/ }).click();
    await expect(
      page.getByText(/Seats held — \d+:\d+ left to pay/),
    ).toBeVisible({ timeout: 30_000 });
    const freeSeats = page
      .getByRole("group", { name: "Seat map" })
      .locator("button:not([disabled])");
    await (
      test.info().project.name === "mobile"
        ? freeSeats.last()
        : freeSeats.first()
    ).click();
    await page.getByRole("button", { name: /Continue to payment/ }).click();

    // pick the dev/test rail — initiates + redirects to the hosted page
    await expect(
      page.getByRole("heading", { name: "Payment", exact: true }),
    ).toBeVisible({ timeout: 30_000 });
    await page.getByText("Card Fake").click();
    await page.getByRole("button", { name: /Confirm — / }).click();

    // hosted gateway — approve; signed webhook settles server-side
    await expect(page.getByText("FAKE GATEWAY")).toBeVisible({
      timeout: 30_000, // cold dev compile of /pay/sim on first hit
    });
    await page.getByRole("button", { name: "Pay now" }).click();
    await expect(page.getByText("Payment settled")).toBeVisible({
      timeout: 45_000,
    });

    // return — the URL is not trusted; /book?pnr&token re-fetches state
    await page.getByRole("link", { name: "Back to your booking" }).click();
    await expect(
      page.getByRole("heading", { name: "You're booked" }),
    ).toBeVisible({ timeout: 20_000 });
    await expect(page.getByText(/paid · card_fake/)).toBeVisible();
    // documents issued asynchronously on settle — poll for the links
    await expect(page.getByRole("link", { name: /PDF/ }).first()).toBeVisible({
      timeout: 30_000,
    });
  });

  test("fake rail: decline leaves the booking unpaid", async ({ page }) => {
    await page.goto(BOOK_URL);

    await page.getByLabel(/Email for your booking/).fill("e2e@payments.dev");
    await page.getByRole("button", { name: /Continue as guest/ }).click();
    await page.getByPlaceholder("First name *").fill("E2E");
    await page.getByPlaceholder("Last name *").fill("Decliner");
    await page.getByRole("button", { name: /Hold seats & continue/ }).click();
    await expect(
      page.getByText("Seat selection is free on this fare"),
    ).toBeVisible({ timeout: 30_000 });
    const freeSeats = page
      .getByRole("group", { name: "Seat map" })
      .locator("button:not([disabled])");
    await (
      test.info().project.name === "mobile"
        ? freeSeats.last()
        : freeSeats.first()
    ).click();
    await page.getByRole("button", { name: /Continue to payment/ }).click();
    await expect(
      page.getByRole("heading", { name: "Payment", exact: true }),
    ).toBeVisible({ timeout: 30_000 });
    await page.getByText("Card Fake").click();
    await page.getByRole("button", { name: /Confirm — / }).click();

    await expect(page.getByText("FAKE GATEWAY")).toBeVisible({
      timeout: 30_000,
    });
    await page.getByRole("button", { name: "Decline" }).click();
    await expect(page.getByText("Payment declined")).toBeVisible({
      timeout: 45_000,
    });
  });
});
