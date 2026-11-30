import AxeBuilder from '@axe-core/playwright';
import { expect, test } from './support.js';

// The restaurant back office, signed in as the demo owner of Baobab Table.
const base = '/manage/baobab-table';

const signIn = async (page, { theme = 'light', locale = 'en', to = 'branches' } = {}) => {
    await page.addInitScript((value) => localStorage.setItem('theme', value), theme);
    await page.goto(`/_browser/login?email=owner@example.com&locale=${locale}&to=${encodeURIComponent(`${base}/${to}`)}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
};

const axe = async (page) => {
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    return violations.map((v) => `${v.id}: ${v.nodes.slice(0, 3).map((n) => n.html.slice(0, 140)).join(' | ')}`);
};

const sideways = (page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

for (const theme of ['light', 'dark']) {
    for (const [dir, locale] of [['ltr', 'en'], ['rtl', 'ar']]) {
        for (const screen of ['branches', 'staff', 'roles', 'settings', 'taxes', 'activity']) {
            test(`${screen} works, ${theme} ${dir}`, async ({ page }) => {
                await signIn(page, { theme, locale, to: screen });
                await expect(page.locator('html')).toHaveAttribute('dir', dir);
                expect(await axe(page)).toEqual([]);
            });
        }
    }
}

test('no screen scrolls sideways on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    for (const screen of ['branches', 'staff', 'roles', 'settings']) {
        await signIn(page, { to: screen });
        expect(await sideways(page), screen).toBeLessThanOrEqual(0);
    }
});

test('a branch can be added', async ({ page }) => {
    await signIn(page, { to: 'branches' });
    await page.getByRole('button', { name: 'New branch' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('textbox', { name: /^Name/ }).fill('Brunswick');
    await dialog.getByLabel('Short name').fill('brunswick');
    await dialog.getByRole('button', { name: 'Create', exact: true }).click();
    await expect(page.getByRole('cell', { name: /Brunswick/ })).toBeVisible();
});

test('a POS PIN can be set for a staff member', async ({ page }) => {
    await signIn(page, { to: 'staff' });
    const row = page.getByRole('row', { name: /Zanele Dube/ });
    await row.getByRole('button', { name: 'Actions' }).click();
    await page.getByRole('menuitem', { name: 'Set POS PIN' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('New PIN').fill('4826');
    expect(await axe(page)).toEqual([]);
    await dialog.getByRole('button', { name: 'Submit' }).click();
    await expect(page.getByText('PIN saved')).toBeVisible();
});

test('a default role can be copied and edited with select-all per module', async ({ page }) => {
    await signIn(page, { to: 'roles' });
    await page.getByRole('row', { name: /Kitchen/ }).first().getByRole('button', { name: 'Copy' }).click();
    await page.getByRole('dialog').getByLabel('Name').fill('Head chef');
    await page.getByRole('dialog').getByRole('button', { name: 'Submit' }).click();
    await page.getByRole('row', { name: /Head chef/ }).getByRole('button', { name: 'Edit' }).click();
    const editor = page.getByRole('dialog');
    await expect(editor.getByText('Change restaurant and branch settings')).toBeVisible();
    await editor.getByRole('button', { name: 'Select all' }).first().click();
    expect(await axe(page)).toEqual([]);
    await editor.getByRole('button', { name: 'Submit' }).click();
    await expect(page.getByText('Role saved')).toBeVisible();
});

test('settings save and say where each value comes from', async ({ page }) => {
    await signIn(page, { to: 'settings' });
    await expect(page.getByText('Default').first()).toBeVisible();
    await page.getByLabel('Order reference prefix').fill('BAO');
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(page.getByText('Settings saved')).toBeVisible();
    await expect(page.getByText('Set for the restaurant')).toBeVisible();
});

for (const theme of ['light', 'dark']) {
    test(`the notification bell opens, ${theme}`, async ({ page }) => {
        await signIn(page, { theme, to: 'branches' });
        await page.getByRole('button', { name: /notifications/i }).first().click();
        await expect(page.getByRole('dialog').getByRole('heading', { name: /notifications/i })).toBeVisible();
        expect(await axe(page)).toEqual([]);
    });
}
