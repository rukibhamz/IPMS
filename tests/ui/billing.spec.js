import { test, expect } from "@playwright/test";
test("workspace branding, requests, invoice lifecycle and layouts", async ({
    page,
}) => {
    const errors = [];
    page.on("pageerror", (error) => errors.push(error.message));
    await page.goto("/dashboard");
    await expect(
        page.getByRole("heading", { name: "Dashboard" }),
    ).toBeVisible();
    for (const width of [1440, 1250, 1001, 1000, 821, 820, 560, 390, 360]) {
        await page.setViewportSize({ width, height: 900 });
        expect(
            await page.evaluate(
                () => document.body.scrollWidth <= innerWidth + 1,
            ),
        ).toBeTruthy();
    }
    await page.getByLabel("Toggle navigation").click();
    await page.locator('nav a[href="/settings"]').click();
    await page
        .getByLabel("Company name", { exact: true })
        .fill("Test Workshop");
    const png = await page.locator("#preview").screenshot();
    await page
        .locator("input[name=logo]")
        .setInputFiles({
            buffer: png,
            name: "company.png",
            mimeType: "image/png",
        });
    await page.getByText("Save changes", { exact: true }).click();
    await expect(page.locator("#preview img")).toBeVisible();
    await expect(page.locator("#preview strong")).toBeHidden();
    await page.goto("/w/demo/request");
    await expect(page.locator(".publicbrand img")).toBeVisible();
    await expect(page.locator(".publicbrand")).not.toContainText("Test Workshop");
    await page.locator(".service input[type=checkbox]").first().check();
    for (const [name, value] of Object.entries({
        full_name: "Test Client",
        email: "request@example.test",
        address: "Lagos",
        phone: "12345",
    }))
        await page.locator("[name=" + name + "]").fill(value);
    await page.getByText("Submit request").click();
    await expect(page.getByText("Request received")).toBeVisible();
    await page.goto("/requests");
    await page.locator("tbody tr a").first().click();
    await page.getByText("Review invoice").click();
    await page.getByText("Edit draft").click();
    await page.locator("#catalog").selectOption({ index: 2 });
    await expect(page.locator(".line")).toHaveCount(2);
    await page.locator(".line").first().getByLabel("Qty").fill("2");
    await expect(page.locator(".sums h2")).toContainText("322,500.00");
    await page.getByText("Save draft").click();
    await page.locator("[data-open=send]").click();
    await page
        .locator("#send button[type=submit],#send .button:not(.secondary)")
        .first()
        .click();
    await expect(page.getByText("Download PDF")).toBeVisible({
        timeout: 25000,
    });
    const file = page.waitForEvent("download");
    await page.getByText("Download PDF").click();
    expect((await file).suggestedFilename()).toMatch(/INV-.*pdf/);
    await page.locator("[data-open=pay]").click();
    await page.locator("#pay .button").first().click();
    await expect(page.getByText("Payment recorded.")).toBeVisible();
    await page.goto("/settings");
    await page.getByLabel("Remove logo").check();
    await page.getByText("Save changes", { exact: true }).click();
    await expect(page.locator("#preview img")).toBeHidden();
    expect(errors).toEqual([]);
});
