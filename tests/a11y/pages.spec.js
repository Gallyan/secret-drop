import { test } from '@playwright/test';
import { COLOR_SCHEMES, expectNoViolations, useColorScheme } from './axe.js';

/** Public and login pages, in a left-to-right and a right-to-left locale. */
const PAGES = [
    '/fr',
    '/fr/comment-ca-marche',
    '/fr/cas-d-usage',
    '/fr/faq',
    '/fr/mentions-legales',
    '/fr/admin',
    '/fr/superadmin',
    '/ar',
    `/s/${'0'.repeat(32)}`,
];

for (const path of PAGES) {
    for (const colorScheme of COLOR_SCHEMES) {
        test(`${path} (${colorScheme}) has no WCAG violation`, async ({ page }) => {
            await useColorScheme(page, colorScheme);
            await page.goto(path, { waitUntil: 'load' });
            await page.waitForTimeout(300);

            await expectNoViolations(page);
        });
    }
}
