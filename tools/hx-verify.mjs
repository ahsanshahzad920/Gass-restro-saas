// Dev check for the heritage demo: (1) "Customise" Butter Chicken → choose Hot → add → card stepper 1 and
// header badge +1; (2) at 390 px: no horizontal scroll, back-to-top never over a "+" button, the order
// bar never hides the end of the page. Usage: node tools/hx-verify.mjs
import puppeteer from 'puppeteer-core';

const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const site = 'http://saffron-house.dinein.localhost:8000/';
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

// 1. Customise flow (desktop)
{
    const p = await b.newPage();
    await p.setViewport({ width: 1440, height: 900 });
    await p.goto(site, { waitUntil: 'networkidle0', timeout: 60000 });
    const before = await p.$eval('.hx-badge[data-cart-count]', (el) => Number(el.textContent));
    const card = await p.evaluateHandle(() => [...document.querySelectorAll('#featured .hc-card')].find((c) => c.querySelector('.hc-name').textContent.trim() === 'Butter Chicken'));
    const pill = await card.$('.hc-qty.is-choose .hc-plus');
    const label = await pill.evaluate((el) => el.textContent.trim());
    await pill.click();
    await wait(400);
    const modalOpen = await p.$eval('#ws-item-modal', (d) => d.open);
    await p.evaluate(() => [...document.querySelectorAll('#ws-item-modal label')].find((l) => l.textContent.trim().startsWith('Hot')).querySelector('input').click());
    await p.click('#ws-item-modal [data-item-form] button[type=submit]');
    await wait(1200);
    const qty = await card.evaluate((c) => c.querySelector('[data-qty-for]').dataset.qty);
    const after = await p.$eval('.hx-badge[data-cart-count]', (el) => Number(el.textContent));
    console.log(JSON.stringify({ customise: { buttonText: label, modalOpened: modalOpen, cardStepper: qty, badgeBefore: before, badgeAfter: after, ok: modalOpen && qty === '1' && after === before + 1 } }));
    // tidy up: remove it again with "−"
    await (await card.$('[data-qty-dec]')).click();
    await wait(800);
    await p.close();
}

// 2. Mobile 390 px overlap check
{
    const p = await b.newPage();
    await p.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    await p.goto(site, { waitUntil: 'networkidle0', timeout: 60000 });
    await p.evaluate(() => { try { localStorage.setItem('ws-cookies', 'essential'); } catch {} document.querySelector('.ws-cookie')?.remove(); document.documentElement.classList.remove('ws-cookie-open'); });
    // put one dish in the cart so the order bar shows
    await p.evaluate(() => document.querySelector('#featured .hc-qty:not(.is-choose) [data-qty-inc]').click());
    await wait(1200);
    const result = await p.evaluate(async () => {
        const hit = (a, b) => a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top;
        const fixed = ['.ws-backtop', '.ws-whatsapp', '.ws-concierge-fab'];
        const overlaps = new Set();
        const total = document.documentElement.scrollHeight;
        for (let y = 0; y < total; y += 300) {
            scrollTo({ top: y, behavior: 'instant' });
            await new Promise((r) => setTimeout(r, 30));
            for (const sel of fixed) {
                const f = document.querySelector(sel);
                if (!f || getComputedStyle(f).display === 'none' || f.offsetParent === null && getComputedStyle(f).position !== 'fixed') continue;
                const fr = f.getBoundingClientRect();
                if (!fr.width) continue;
                document.querySelectorAll('[data-qty-inc], .hc-plus, .hc-custom, .hx-add').forEach((btn) => {
                    const br = btn.getBoundingClientRect();
                    if (br.width && hit(fr, br)) overlaps.add(sel + ' over ' + (btn.closest('.hc-card')?.querySelector('.hc-name')?.textContent.trim() || 'button'));
                });
            }
        }
        scrollTo({ top: total, behavior: 'instant' });
        await new Promise((r) => setTimeout(r, 200));
        const dock = document.querySelector('.ws-dock').getBoundingClientRect();
        const last = document.querySelector('.hx-footer-bottom').getBoundingClientRect();
        return { scrollWidth: document.documentElement.scrollWidth, viewport: innerWidth, overlaps: [...overlaps], footerVisibleAboveOrderBar: last.bottom <= dock.top + 1 };
    });
    console.log(JSON.stringify({ mobile390: { ...result, ok: result.scrollWidth <= result.viewport && result.overlaps.length === 0 && result.footerVisibleAboveOrderBar } }));
    await p.evaluate(() => document.querySelector('#featured .hc-qty:not(.is-choose) [data-qty-dec]')?.click());
    await wait(600);
    await p.close();
}
await b.close();
