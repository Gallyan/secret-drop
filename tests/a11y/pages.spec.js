import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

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

const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

for (const path of PAGES) {
    for (const colorScheme of ['light', 'dark']) {
        test(`${path} (${colorScheme}) has no WCAG violation`, async ({ page }) => {
            await page.emulateMedia({ colorScheme });
            await page.addInitScript((scheme) => localStorage.setItem('theme', scheme), colorScheme);
            await page.goto(path, { waitUntil: 'load' });
            await page.waitForTimeout(300);

            const results = await new AxeBuilder({ page }).withTags(WCAG_TAGS).analyze();
            const summary = results.violations.map((v) => ({
                id: v.id,
                impact: v.impact,
                targets: v.nodes.slice(0, 5).map((n) => n.target.join(' ')),
            }));

            expect(summary).toEqual([]);
        });
    }
}
