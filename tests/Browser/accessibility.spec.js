import AxeBuilder from '@axe-core/playwright';
import { expect, open, pages, test } from './support.js';

for (const name of pages) {
    for (const theme of ['light', 'dark']) {
        for (const dir of ['ltr', 'rtl']) {
            test(`${name} has no accessibility problems, ${theme} ${dir}`, async ({ page }) => {
                await open(page, name, { theme, dir });
                await page.evaluate(() => document.querySelectorAll('details').forEach((item) => (item.open = true)));
                const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
                expect(violations.map((v) => `${v.id}: ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join(' | ')}`)).toEqual([]);
            });
        }
    }

    for (const width of [320, 390, 768, 1280]) {
        test(`${name} does not scroll sideways at ${width}px`, async ({ page }) => {
            await page.setViewportSize({ width, height: 900 });
            for (const dir of ['ltr', 'rtl']) {
                await open(page, name, { dir });
                expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(0);
            }
        });
    }
}

test('open layers have no accessibility problems', async ({ page }) => {
    await open(page, 'components');
    const check = async () => expect((await new AxeBuilder({ page }).analyze()).violations.map((v) => v.id)).toEqual([]);
    await page.keyboard.press('Control+k');
    await check();
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Open a dialog' }).click();
    await check();
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'More actions' }).click();
    await check();
});

test('every brand colour stays readable on the page', async ({ page }) => {
    for (const primary of ['ffe600', 'f4c2c2', '00a0df', '111111', 'ffffff']) {
        for (const preset of ['default', 'slate']) {
            await open(page, 'menu', { query: `?preset=${preset}&primary=${primary}&accent=${primary}` });
            const { violations } = await new AxeBuilder({ page }).include('.site').withRules(['color-contrast']).analyze();
            expect(violations.flatMap((v) => v.nodes.map((n) => n.html))).toEqual([]);
        }
    }
});
