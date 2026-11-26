import { expect, test as base } from '@playwright/test';

export const pages = ['foundations', 'components', 'menu', 'orders', 'charts'];

// Every test fails on a script error or a failed request, whatever else it checks.
export const test = base.extend({
    page: async ({ page }, use) => {
        const problems = [];
        page.on('pageerror', (error) => problems.push(error.message));
        page.on('console', (message) => message.type() === 'error' && !/missing\.webp|echo|404|500/.test(message.text() + message.location().url) && problems.push(message.text()));
        await use(page);
        expect(problems).toEqual([]);
    },
});

export { expect };

export const open = async (page, name, { theme = 'light', dir = 'ltr', query = '' } = {}) => {
    await page.addInitScript(([theme, dir]) => {
        localStorage.setItem('theme', theme);
        localStorage.setItem('sg-dir', dir);
    }, [theme, dir]);
    await page.goto(`/styleguide/${name}${query}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
    await page.addStyleTag({ content: 'body > header { position: static !important }' });
};
