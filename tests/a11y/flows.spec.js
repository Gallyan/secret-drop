import { expect, test } from '@playwright/test';
import { COLOR_SCHEMES, expectNoViolations, useColorScheme } from './axe.js';
import { issueMagicLink, removeSeededRows } from './fixtures.js';

const issuedTokens = [];

test.afterAll(() => {
    if (issuedTokens.length > 0) {
        removeSeededRows(issuedTokens);
    }
});

for (const colorScheme of COLOR_SCHEMES) {
    test(`creating then reading a secret (${colorScheme}) has no WCAG violation`, async ({ page }) => {
        await useColorScheme(page, colorScheme);
        await page.goto('/fr', { waitUntil: 'load' });
        await page.locator('#secret').fill('Accessibility check');
        // A single read goes through the confirmation screen before the secret is shown
        await page.locator('#maxViews').fill('1');
        await page.locator('form button[type="submit"]').click();

        const shareUrl = page.locator('#shareUrl');
        await expect(shareUrl).toBeVisible({ timeout: 30_000 });
        await expectNoViolations(page);

        await page.goto(await shareUrl.inputValue(), { waitUntil: 'load' });
        const reveal = page.getByRole('button', { name: 'Reveal the secret' });
        await expect(reveal).toBeVisible();
        await expectNoViolations(page);

        await reveal.click();
        await expect(page.getByRole('region', { name: 'Decrypted content' })).toContainText('Accessibility check');
        await expectNoViolations(page);
    });

    for (const area of ['admin', 'superadmin']) {
        test(`${area} dashboard (${colorScheme}) has no WCAG violation`, async ({ page }) => {
            const token = issueMagicLink(area);
            issuedTokens.push(token);

            await useColorScheme(page, colorScheme);
            await page.goto(`/fr/${area}/verify/${token}`, { waitUntil: 'load' });
            await expectNoViolations(page);

            await page.locator('form[action*="/verify/"] button').click();
            await page.waitForURL(`**/fr/${area}/dashboard`);
            await page.waitForTimeout(500);
            await expectNoViolations(page);
        });
    }
}
