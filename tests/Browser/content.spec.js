import { expect, open, test } from './support.js';

const escapes = (selector, allowed) => {
    const found = [];
    document.querySelectorAll(selector).forEach((box) => {
        const edge = box.getBoundingClientRect();
        box.querySelectorAll('*').forEach((inner) => {
            if (inner.closest(allowed) || inner.closest('details:not([open]) > :not(summary)')) return;
            const rect = inner.getBoundingClientRect();
            if (rect.width === 0 || getComputedStyle(inner).position === 'absolute') return;
            if (rect.left < edge.left - 1 || rect.right > edge.right + 1) found.push(`${box.querySelector('h3')?.id ?? ''} ${inner.tagName}.${inner.className} ${Math.round(rect.right - edge.right)}`);
        });
    });
    return found;
};

for (const width of [320, 390, 600, 768, 1024, 1280]) {
    for (const dir of ['ltr', 'rtl']) {
        test(`dish cards hold any content at ${width}px ${dir}`, async ({ page }) => {
            await page.setViewportSize({ width, height: 900 });
            await open(page, 'menu', { dir });
            await page.evaluate(() => document.querySelectorAll('.dish details').forEach((item) => (item.open = true)));
            expect(await page.evaluate(([fn]) => new Function(`return (${fn})('.dish', '.dish-plate, .dish-photo')`)(), [escapes.toString()])).toEqual([]);

            // Nothing sits under the plate.
            const hidden = await page.evaluate(() => [...document.querySelectorAll('.dish-plated')].flatMap((dish) => {
                const plate = dish.querySelector('.dish-plate').getBoundingClientRect();
                const range = document.createRange();
                return [...dish.querySelectorAll('.dish-name, .dish-text > p, .pill, summary')].filter((part) => {
                    range.selectNodeContents(part);
                    return [...range.getClientRects()].some((r) => r.right > plate.left + 4 && r.left < plate.right - 4 && r.bottom > plate.top + 4 && r.top < plate.bottom - 4);
                }).map((part) => part.textContent.trim().slice(0, 40));
            }));
            expect(hidden).toEqual([]);
        });
    }
}

for (const density of ['comfortable', 'compact']) {
    test(`order rows hold any content, ${density}`, async ({ page }) => {
        await page.addInitScript((value) => localStorage.setItem('density', value), density);
        for (const dir of ['ltr', 'rtl']) {
            await open(page, 'orders', { dir });
            const cells = await page.evaluate(() => [...document.querySelectorAll('.grid-table td')].filter((cell) => [...cell.querySelectorAll('*')].some((inner) => {
                const rect = inner.getBoundingClientRect();
                const edge = cell.getBoundingClientRect();
                return rect.width > 1 && (rect.left < edge.left - 1 || rect.right > edge.right + 1);
            })).map((cell) => cell.textContent.trim().slice(0, 50)));
            expect(cells).toEqual([]);
        }
    });
}

test('compact rows fit clearly more orders', async ({ page }) => {
    await open(page, 'orders');
    const height = () => page.locator('#shell ~ div tbody').evaluate((body) => body.getBoundingClientRect().height);
    const before = await height();
    await page.getByRole('button', { name: 'Compact' }).click();
    expect(await height()).toBeLessThan(before * 0.75);
    await page.reload();
    await expect(page.getByRole('button', { name: 'Compact' })).toHaveAttribute('aria-pressed', 'true');
});

test('the browser writes money exactly like the server', async ({ page }) => {
    await open(page, 'menu');
    const clean = (text) => text.replace(/[  ]/g, ' ').replace(/[‎‏]/g, '');
    for (const dish of await page.locator('.dish:not(.dish-sold)').all()) {
        const total = dish.locator('[data-total]');
        const before = clean(await total.textContent());
        await dish.getByRole('button', { name: 'One more' }).click();
        await dish.getByRole('button', { name: 'One less' }).click();
        expect(clean(await total.textContent())).toBe(before);
    }
    await expect(page.locator('#m3-name ~ *, [aria-labelledby=m3-name] [data-total]').last()).toHaveText(/Rs\s950/);
    const first = page.locator('[aria-labelledby=m1-name]');
    await first.getByLabel('To share').check();
    await first.getByText('14 extras').click();
    await first.getByLabel('Grilled halloumi').check();
    await first.getByRole('button', { name: 'One more' }).click();
    await expect(first.locator('[data-total]')).toHaveText('$68.50');
});

test('photos keep their focal point, and missing ones leave no plate', async ({ page }) => {
    await open(page, 'menu');
    await expect(page.locator('[aria-labelledby=m2-name] .dish-plate img')).toHaveCSS('object-position', '37% 74%');
    for (const id of ['m5', 'm6']) {
        await expect(page.locator(`[aria-labelledby=${id}-name] .dish-plate`)).toHaveCount(0);
        await expect(page.locator(`[aria-labelledby=${id}-name]`)).not.toHaveClass(/dish-plated/);
    }
    await expect(page.locator('[aria-labelledby=p3-name] .dish-photo')).toHaveAttribute('data-small', '');
});

test('no price carries a hardcoded dollar sign', async ({ page }) => {
    await open(page, 'menu');
    const prices = await page.locator('[data-total]').allTextContents();
    expect(prices.some((p) => p.startsWith('Rs'))).toBe(true);
    expect(prices.some((p) => p.startsWith('KWD'))).toBe(true);
});
