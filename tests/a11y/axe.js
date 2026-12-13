import AxeBuilder from '@axe-core/playwright';
import { expect } from '@playwright/test';

const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

export const COLOR_SCHEMES = ['light', 'dark'];

/** Applies the theme before any script runs, as the theme toggle would have stored it. */
export async function useColorScheme(page, colorScheme) {
    await page.emulateMedia({ colorScheme });
    await page.addInitScript((scheme) => localStorage.setItem('theme', scheme), colorScheme);
}

/** Fails with the rule, impact and first offending elements of each WCAG violation on the page as it stands. */
export async function expectNoViolations(page) {
    const results = await new AxeBuilder({ page }).withTags(WCAG_TAGS).analyze();
    const summary = results.violations.map((v) => ({
        id: v.id,
        impact: v.impact,
        targets: v.nodes.slice(0, 5).map((n) => n.target.join(' ')),
    }));

    expect(summary).toEqual([]);
}
