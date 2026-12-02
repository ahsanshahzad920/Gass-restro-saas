// Dev check for the SaaS landing page and /signup: renders / at 1366 and 390 px (no sideways scroll, sections
// present, JSON-LD parses), toggles pricing, then signs up a throwaway restaurant on the free trial and
// opens its Getting started page. Usage: node tools/landing-check.mjs [port]
import puppeteer from 'puppeteer-core';
import { execSync } from 'node:child_process';

const port = process.argv[2] || '8000';
const base = `http://dinein.localhost:${port}`;
const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

for (const [w, h, mobile] of [[1440, 900, false], [390, 844, true]]) {
    const p = await b.newPage();
    const errors = [];
    p.on('pageerror', (e) => errors.push(e.message));
    await p.setViewport({ width: w, height: h, isMobile: mobile, hasTouch: mobile });
    const res = await p.goto(base + '/', { waitUntil: 'networkidle0', timeout: 60000 });
    await p.evaluate(async () => { for (let y = 0; y < document.documentElement.scrollHeight; y += 700) { scrollTo(0, y); await new Promise((r) => setTimeout(r, 80)); } });
    await wait(1500);
    const info = await p.evaluate(() => ({
        sections: [...document.querySelectorAll('main section h1, main section h2')].map((x) => x.textContent.trim().slice(0, 40)),
        scrollWidth: document.documentElement.scrollWidth,
        jsonLd: [...document.querySelectorAll('script[type="application/ld+json"]')].map((s) => { try { return JSON.parse(s.textContent)['@type']; } catch { return 'INVALID'; } }),
        worksWith: [...document.querySelectorAll('#works-title + ul li')].map((l) => l.textContent.trim()),
        showcaseImages: [...document.querySelectorAll('#features article img')].map((i) => i.complete && i.naturalWidth > 0),
        templates: [...document.querySelectorAll('#templates li')].map((li) => ({ name: li.querySelector('h3')?.textContent.trim(), img: !!li.querySelector('img')?.naturalWidth, demo: !!li.querySelector('a[target=_blank]') })),
        restaurants: [...document.querySelectorAll('#restaurants-title ~ ul li h3')].map((h) => h.textContent.trim()),
        footer: [...document.querySelectorAll('footer nav a')].map((a) => a.textContent.trim()),
        logIn: document.querySelector('header a[href$="/log-in"]')?.textContent.trim(),
        starterCard: document.querySelector('#pricing article')?.innerText.replace(/\s+/g, ' ').slice(0, 220),
        cardHeights: [...document.querySelectorAll('#pricing article')].map((a) => Math.round(a.getBoundingClientRect().height)),
    }));
    // Pricing toggles: yearly + AUD shows a yearly AUD price.
    const toggled = await p.evaluate(async () => {
        const btn = (t) => [...document.querySelectorAll('#pricing .lp-toggle button')].find((x) => x.textContent.trim().startsWith(t));
        btn('Yearly')?.click(); btn('AUD')?.click();
        await new Promise((r) => setTimeout(r, 300));
        return [...document.querySelectorAll('#pricing article')].map((a) => [...a.querySelectorAll('[x-show]')].find((d) => d.offsetParent !== null)?.innerText.replace(/\s+/g, ' ').trim());
    });
    console.log(JSON.stringify({ width: w, status: res.status(), noSideScroll: info.scrollWidth <= w, ...info, yearlyAud: toggled, jsErrors: errors }));
    await p.evaluate(() => scrollTo(0, 0));
    await p.screenshot({ path: `storage/app/landing-${w}.png`, fullPage: true });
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
    // Test restaurants never stay: flag it is_test and delete it with its owner.
    const slug = slugState.match(/([a-z0-9-]+)\.dinein/)?.[1];
    if (slug) console.log(execSync(`bash -c ". .local/env.sh && php artisan tenants:purge --test ${slug}"`).toString().trim().split('
').pop());
    await ctx.close();
}
await b.close();
