import AxeBuilder from '@axe-core/playwright';
import { expect, test } from './support.js';

const open = async (page, theme = 'light') => {
    await page.addInitScript((value) => localStorage.setItem('theme', value), theme);
    await page.goto('/styleguide/panel/orders', { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
};

for (const theme of ['light', 'dark']) {
    test(`the Filament panel has no accessibility problems, ${theme}`, async ({ page }) => {
        await open(page, theme);
        const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(violations.map((v) => `${v.id}: ${v.nodes.slice(0, 4).map((n) => n.html.slice(0, 160)).join(' | ')}`)).toEqual([]);
    });

    test(`the Filament panel uses the same colours, ${theme}`, async ({ page }) => {
        await open(page, theme);
        const token = (name) => page.evaluate((n) => {
            const probe = document.createElement('i');
            probe.style.color = `var(--color-${n})`;
            document.body.append(probe);
            const value = getComputedStyle(probe).color;
            probe.remove();
            return value;
        }, name);
        await expect(page.locator('.fi-body')).toHaveCSS('background-color', await token('paper'));
        await expect(page.locator('.fi-main-sidebar')).toHaveCSS('background-color', await token('sunken'));
        await expect(page.locator('.fi-sidebar-item.fi-active > .fi-sidebar-item-btn')).toHaveCSS('background-color', await token('primary'));
        await expect(page.locator('.fi-ta-ctn').first()).toHaveCSS('background-color', await token('card'));
    });

    test(`the Filament panel looks the same, ${theme}`, async ({ page }) => {
        await open(page, theme);
        await expect(page).toHaveScreenshot(`filament-${theme}.png`);
    });
}

test('the palette works inside Filament', async ({ page }) => {
    await open(page);
    await page.keyboard.press('Control+k');
    await expect(page.getByRole('combobox', { name: 'Find or go to' })).toBeFocused();
});

test('the Filament panel does not scroll sideways on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page);
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(0);
});
