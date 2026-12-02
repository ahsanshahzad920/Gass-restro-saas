// Dev check for the SaaS landing page and /signup: renders / at 1366 and 390 px (no sideways scroll, sections
// present, JSON-LD parses), toggles pricing, then signs up a throwaway restaurant on the free trial and
// opens its Getting started page. Usage: node tools/landing-check.mjs [port]
import puppeteer from 'puppeteer-core';

const port = process.argv[2] || '8000';
const base = `http://dinein.localhost:${port}`;
const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

for (const [w, h, mobile] of [[1366, 900, false], [390, 844, true]]) {
    const p = await b.newPage();
    const errors = [];
    p.on('pageerror', (e) => errors.push(e.message));
    await p.setViewport({ width: w, height: h, isMobile: mobile, hasTouch: mobile });
    const res = await p.goto(base + '/', { waitUntil: 'networkidle0', timeout: 60000 });
    const info = await p.evaluate(() => ({
        sections: [...document.querySelectorAll('main section h1, main section h2')].map((x) => x.textContent.trim().slice(0, 40)),
        scrollWidth: document.documentElement.scrollWidth,
        jsonLd: [...document.querySelectorAll('script[type="application/ld+json"]')].map((s) => { try { return JSON.parse(s.textContent)['@type']; } catch { return 'INVALID'; } }),
    }));
    // Pricing toggles: yearly + AUD shows a yearly AUD price.
    const toggled = await p.evaluate(async () => {
        const btn = (t) => [...document.querySelectorAll('#pricing .lp-toggle button')].find((x) => x.textContent.trim().startsWith(t));
        btn('Yearly')?.click(); btn('AUD')?.click();
        await new Promise((r) => setTimeout(r, 300));
        return [...document.querySelectorAll('#pricing article')].map((a) => [...a.querySelectorAll('[x-show]')].find((d) => d.offsetParent !== null)?.innerText.replace(/\s+/g, ' ').trim());
    });
    console.log(JSON.stringify({ width: w, status: res.status(), noSideScroll: info.scrollWidth <= w, scrollWidth: info.scrollWidth, sections: info.sections, jsonLd: info.jsonLd, yearlyAud: toggled, jsErrors: errors }));
    if (mobile) await p.screenshot({ path: 'storage/app/landing-390.png', fullPage: false });
    else await p.screenshot({ path: 'storage/app/landing-1366.png', fullPage: false });
    await p.close();
}

// Sign-up on the free trial.
{
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    await p.setViewport({ width: 1280, height: 900 });
    const errors = [];
    p.on('pageerror', (e) => errors.push(e.message));
    await p.goto(base + '/signup?plan=growth&currency=AUD', { waitUntil: 'networkidle0', timeout: 60000 });
    const stamp = Date.now().toString(36);
    await p.type('input[wire\\:model="name"]', 'Check Owner');
    await p.type('input[wire\\:model="email"]', `signup-${stamp}@example.com`);
    await p.type('input[wire\\:model="password"]', 'long-password-123');
    await p.click('form button[type=submit]');
    await wait(1500);
    await p.type('input[wire\\:model\\.live\\.debounce\\.400ms="restaurant"]', `Check Bistro ${stamp}`);
    await wait(1500);
    const slugState = await p.$eval('#slug-state', (e) => e.innerText.trim());
    await p.select('select[wire\\:model\\.live="country"]', 'AU');
    await wait(800);
    await p.click('form button[type=submit]');
    await wait(1500);
    const step3 = await p.evaluate(() => document.querySelector('h1')?.innerText);
    await p.click('input[wire\\:model="terms"]');
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle0', timeout: 60000 }).catch(() => null), p.click('form button[type=submit]')]);
    await wait(1000);
    console.log(JSON.stringify({ signup: { slugState, step3, landedOn: p.url().replace(base, ''), jsErrors: errors } }));
    await ctx.close();
}
await b.close();
