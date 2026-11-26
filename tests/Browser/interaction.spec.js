import { expect, open, test } from './support.js';

test('the palette opens, filters, moves and goes', async ({ page }) => {
    await open(page, 'components');
    await page.keyboard.press('Control+k');
    const input = page.getByRole('combobox', { name: 'Find or go to' });
    await expect(input).toBeFocused();
    await input.fill('kitch');
    await expect(page.locator('dialog[data-palette]').getByRole('option')).toHaveText(['Open orders']);
    await input.fill('zzz');
    await expect(page.getByText('Nothing matches')).toBeVisible();
    await input.fill('styleguide');
    await page.keyboard.press('ArrowDown');
    await page.keyboard.press('ArrowUp');
    await page.keyboard.press('ArrowUp');
    await expect(page.locator('dialog[data-palette]').getByRole('option', { selected: true })).toHaveText('Charts');
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/styleguide\/charts/);
});

test('escape closes the palette and focus returns', async ({ page }) => {
    await open(page, 'components');
    const button = page.locator('#feedback ~ div [data-palette-open]');
    await button.focus();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Escape');
    await expect(page.locator('dialog[data-palette]')).not.toBeVisible();
    await expect(button).toBeFocused();
});

test('dialogs keep focus inside and give it back', async ({ page }) => {
    await open(page, 'components');
    const trigger = page.getByRole('button', { name: 'Open a dialog' });
    await trigger.click();
    for (let i = 0; i < 6; i++) {
        await page.keyboard.press('Tab');
        expect(await page.evaluate(() => document.activeElement === document.body || document.querySelector('#demo-modal').contains(document.activeElement))).toBe(true);
    }
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
});

test('menus work from the keyboard', async ({ page }) => {
    await open(page, 'components');
    const trigger = page.getByRole('button', { name: 'More actions' });
    await trigger.focus();
    await page.keyboard.press('ArrowDown');
    await expect(page.getByRole('menuitem', { name: 'Edit' })).toBeFocused();
    await page.keyboard.press('ArrowUp');
    await expect(page.getByRole('menuitem', { name: 'Remove' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    await expect(page.getByRole('menu')).toBeHidden();
});

for (const [dir, key] of [['ltr', 'ArrowRight'], ['rtl', 'ArrowLeft']]) {
    test(`tabs follow the reading direction, ${dir}`, async ({ page }) => {
        await open(page, 'components', { dir });
        await page.getByRole('tab', { name: 'Details' }).focus();
        await page.keyboard.press(key);
        await expect(page.getByRole('tab', { name: 'Photos' })).toBeFocused();
        await expect(page.getByText('Up to six photos.')).toBeVisible();
    });
}

test('problems stay on screen until dismissed', async ({ page }) => {
    await open(page, 'components');
    await page.clock.install();
    await page.getByRole('button', { name: 'Show a message' }).click();
    await page.getByRole('button', { name: 'Show a problem' }).click();
    await page.clock.fastForward(20_000);
    await expect(page.getByText('Dish saved')).toHaveCount(0);
    await expect(page.getByRole('alert').getByText('out of paper')).toBeVisible();
    await page.locator('.toast').getByRole('button', { name: 'Close' }).click();
    await expect(page.locator('.toast')).toHaveCount(0);
});

test('optimistic actions show at once and roll back on failure', async ({ page }) => {
    await open(page, 'components');
    const forms = page.locator('form[data-optimistic]');
    await forms.nth(0).getByRole('button').click();
    await expect(forms.nth(0).getByRole('button')).toHaveText('Ready');
    await forms.nth(1).getByRole('button').click();
    await expect(page.locator('.toast')).toContainText('did not reach the kitchen');
    await expect(forms.nth(1).getByRole('button')).toHaveText('Mark ready, and fail');
    await expect(forms.nth(0).getByRole('button')).toHaveText('Ready');
});

const stubAudio = (page) => page.addInitScript(() => {
    window.notes = 0;
    const param = { setValueAtTime() {}, exponentialRampToValueAtTime() {}, value: 0 };
    window.AudioContext = class {
        state = 'running';
        currentTime = 0;
        createOscillator() {
            window.notes++;
            return { frequency: param, connect: (n) => n, start() {}, stop() {} };
        }
        createGain() {
            return { gain: param, connect: (n) => n };
        }
    };
});

test('a new order is seen, heard, read out and stays until taken', async ({ page }) => {
    await stubAudio(page);
    await open(page, 'orders');
    const cue = page.locator('[data-order-cue]');
    await expect(cue).toBeHidden();
    await page.getByRole('button', { name: 'Play a new order' }).click();
    await expect(cue).toBeVisible();
    await expect(page.locator('[data-order-live]')).toHaveText('New order 1043. Delivery for Farah Siddiqui, 4 dishes');
    await expect(page).toHaveTitle(/^\(1\) /);
    expect(await page.evaluate(() => window.notes)).toBeGreaterThan(0);
    expect(await cue.evaluate((e) => getComputedStyle(e).animationName)).toBe('none');
    await page.getByRole('button', { name: 'Got it' }).click();
    await expect(cue).toBeHidden();
    await expect(page).not.toHaveTitle(/^\(/);
});

test('the bell can be muted, and that is remembered', async ({ page }) => {
    await stubAudio(page);
    await open(page, 'orders');
    await page.getByRole('switch', { name: 'Bell' }).uncheck();
    await page.reload();
    await expect(page.getByRole('switch', { name: 'Bell' })).not.toBeChecked();
    await page.getByRole('button', { name: 'Play a new order' }).click();
    await expect(page.locator('[data-order-cue]')).toBeVisible();
    expect(await page.evaluate(() => window.notes)).toBe(0);
});

test('a new order moves only when motion is welcome', async ({ browser }) => {
    const page = await (await browser.newContext({ reducedMotion: 'no-preference' })).newPage();
    await page.goto('/styleguide/orders');
    await page.getByRole('button', { name: 'Play a new order' }).click();
    expect(await page.locator('[data-order-cue]').evaluate((e) => getComputedStyle(e).animationName)).toBe('order-drop');
    await page.context().close();
});

test('the focal point moves with the keyboard and pointer', async ({ page }) => {
    await open(page, 'menu');
    const point = page.getByRole('slider', { name: 'Part of the photo' });
    await point.focus();
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('Shift+ArrowUp');
    await expect(page.locator('[name="focal[x]"]')).toHaveValue('39');
    await expect(page.locator('[name="focal[y]"]')).toHaveValue('64');
    await expect(page.locator('[data-focal-preview] img').first()).toHaveCSS('object-position', '39% 64%');
    const box = await page.locator('[data-focal]').boundingBox();
    await page.mouse.click(box.x + box.width * 0.25, box.y + box.height * 0.5);
    await expect(page.locator('[name="focal[x]"]')).toHaveValue('25');
});

test('charts read out from the keyboard and match their table', async ({ page }) => {
    await open(page, 'charts');
    const plot = page.getByRole('slider', { name: 'Orders by type' });
    await plot.focus();
    await page.keyboard.press('Home');
    await expect(plot).toHaveAttribute('aria-valuetext', 'Mon, Delivery 32, Pickup 18, Table 40');
    await page.keyboard.press('ArrowRight');
    await expect(page.locator('.chart-tip:visible')).toContainText('28');
    await page.keyboard.press('Escape');
    await expect(page.locator('.chart-tip:visible')).toHaveCount(0);
    await page.locator('[data-chart=bars] .chart-plot').hover({ position: { x: 20, y: 40 } });
    await expect(page.locator('.chart-tip:visible')).toContainText('6');
});

test('the theme is remembered and can follow the system', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.goto('/styleguide');
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
    await page.getByRole('button', { name: 'Light' }).click();
    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
    await page.getByRole('button', { name: 'Auto' }).click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
});

test('focus is always visible', async ({ page }) => {
    for (const name of ['components', 'orders', 'menu']) {
        await open(page, name);
        for (let i = 0; i < 45; i++) {
            await page.keyboard.press('Tab');
            const seen = await page.evaluate(() => {
                const e = document.activeElement;
                if (!e || e === document.body) return true;
                const shown = (x) => x && (getComputedStyle(x).outlineStyle !== 'none' && parseFloat(getComputedStyle(x).outlineWidth) >= 2);
                return shown(e) || shown(e.nextElementSibling) || e.outerHTML.slice(0, 120);
            });
            expect(seen).toBe(true);
        }
    }
});
