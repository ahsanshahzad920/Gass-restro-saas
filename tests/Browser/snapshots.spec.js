import { expect, open, test } from './support.js';

const shots = {
    components: ['buttons', 'forms', 'feedback', 'navigation', 'data', 'empty'],
    menu: ['branding', 'plates', 'photos', 'long', 'focal'],
    orders: ['shell', 'rows'],
    charts: ['stats', 'lines', 'bars'],
};
const looks = { light: { theme: 'light' }, dark: { theme: 'dark' }, rtl: { dir: 'rtl' } };

for (const [name, ids] of Object.entries(shots)) {
    for (const [look, options] of Object.entries(looks)) {
        test(`${name} looks the same, ${look}`, async ({ page }) => {
            await open(page, name, options);
            await page.evaluate(() => Promise.all([...document.images].map((image) => ((image.loading = 'eager'), image.decode().catch(() => {})))));
            for (const id of ids) await expect(page.locator(`[data-shot=${id}]`)).toHaveScreenshot(`${id}-${look}.png`);
        });
    }
}

test('the phone layout looks the same', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await open(page, 'menu');
    await page.evaluate(() => Promise.all([...document.images].map((image) => ((image.loading = 'eager'), image.decode().catch(() => {})))));
    await expect(page.locator('[data-shot=plates]')).toHaveScreenshot('plates-phone.png');
    await open(page, 'orders');
    await expect(page.locator('[data-shot=shell]')).toHaveScreenshot('shell-phone.png');
});
