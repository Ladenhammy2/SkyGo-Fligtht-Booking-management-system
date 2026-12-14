import { expect, test } from "@playwright/test";

/**
 * Phase-8 gate: checkout review → countdown → reload recovery →
 * travellers → seats/extras → payment → confirmation.
 * Requires API :8000 + web dev :3001 with the seeded SkyGo fixtures
 * (flight 131 SK501 2026-12-08, class 5 = Y Economy Flex w/ free seat selection).
 */

const BOOK_URL = "/book?flights=131&classes=5&adt=1";

test.describe("checkout", () => {
  test("review → travellers → seats → payment → confirmation", async ({
    page,
  }) => {
    await page.goto(BOOK_URL);

    // step 0 — email gate (guest checkout)
    await expect(
      page.getByRole("heading", { name: "Review", exact: true }),
    ).toBeVisible();
    await page.getByLabel(/Email for your booking/).fill("e2e@checkout.dev");
    await page.getByRole("button", { name: /Continue as guest/ }).click();

    // step 1 — travellers
    await expect(
      page.getByRole("heading", { name: "Travellers" }),
    ).toBeVisible();
    await page.getByPlaceholder("First name *").fill("E2E");
    await page.getByPlaceholder("Last name *").fill("Traveller");
    await page
      .getByRole("button", { name: /Hold seats & continue/ })
      .click();

    // step 2 — seats & extras; countdown now running
    await expect(page.getByText(/Seats held — \d+:\d+ left to pay/)).toBeVisible(
      { timeout: 30_000 },
    );
    await expect(
      page.getByText("Seat selection is free on this fare"),
    ).toBeVisible({ timeout: 15_000 });
    // pick one seat in the grid — desktop takes the first, mobile the
    // last free cell so parallel workers can't race the same seat
    const freeSeats = page
      .getByRole("group", { name: "Seat map" })
      .locator("button:not([disabled])");
    await (test.info().project.name === "mobile"
      ? freeSeats.last()
      : freeSeats.first()
    ).click();
    // extras — nothing pre-selected, qtys start at 0
    await expect(page.getByText("Optional — nothing is pre-selected.")).toBeVisible();
    await page.getByRole("button", { name: /Continue to payment/ }).click();

    // step 3 — payment method (none pre-selected)
    await expect(
      page.getByRole("heading", { name: "Payment", exact: true }),
    ).toBeVisible({ timeout: 15_000 });
    await page.getByText("Pay at airport").click();
    await page.getByRole("button", { name: /Confirm — / }).click();

    // step 4 — confirmation with PNR
    await expect(page.getByText("Booking placed")).toBeVisible({
      timeout: 30_000,
    });
    await expect(page.getByText("Payment Pending")).toBeVisible();
    await expect(page.locator("text=PNR")).toBeVisible();
  });

  test("reload mid-checkout resumes the held booking", async ({ page }) => {
    await page.goto(BOOK_URL);
    await page.getByLabel(/Email for your booking/).fill("e2e-reload@checkout.dev");
    await page.getByRole("button", { name: /Continue as guest/ }).click();
    await page.getByPlaceholder("First name *").fill("Re");
    await page.getByPlaceholder("Last name *").fill("Loader");
    await page.getByRole("button", { name: /Hold seats & continue/ }).click();
    await expect(page.getByText(/Seats held — \d+:\d+ left to pay/)).toBeVisible(
      { timeout: 30_000 },
    );

    // hard reload — should resume at seats & extras, not restart at review
    await page.reload();
    await expect(
      page.getByText(/Seats held — \d+:\d+ left to pay/),
    ).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText("Your trip")).toBeVisible();
    // the itinerary card carries the PNR chip
    await expect(
      page.locator("aside").getByText(/^[A-Z0-9]{6}$/),
    ).toBeVisible();
  });
});
