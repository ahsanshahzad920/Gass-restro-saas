// Screenshots for the SaaS landing page, run by `php artisan landing:capture-themes` (which starts a local
// server with the test sign-in enabled). Prints one JSON line: { name: relativePath }.
// Usage: node tools/capture-landing.mjs <port> <outDir> <tableToken>
import puppeteer from 'puppeteer-core';
import { mkdirSync } from 'node:fs';

const [port = '8011', out = 'storage/app/public/landing', token = ''] = process.argv.slice(2);
const edge = process.env.EDGE_PATH || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const central = `http://dinein.localhost:${port}`;
const site = (slug, path = '/') => `http://${slug}.dinein.localhost:${port}${path}`;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
mkdirSync(out, { recursive: true });

const browser = await puppeteer.launch({ executablePath: edge, headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1', '--ignore-gpu-blocklist', '--enable-unsafe-swiftshader'], protocolTimeout: 300000 });
const files = {};

// No cookie bar, every reveal finished, then time for photos and 3D scenes to settle.
const CLEAN = '.ws-cookie,[data-cookie-bar],.ws-whatsapp{display:none!important}.ws-reveal{opacity:1!important;transform:none!important;transition:none!important}html{scroll-behavior:auto!important}';
async function prepare(page) {
    await page.evaluateOnNewDocument(() => {
        try { localStorage.setItem('ws-cookies', 'essential'); } catch {}
    });
}
async function settle(page, full) {
    await page.addStyleTag({ content: CLEAN });
    await page.evaluate(() => document.documentElement.classList.remove('ws-cookie-open'));
    if (full) {
        // Scroll through once so lazy images load and scroll-triggered parts run.
        await page.evaluate(async () => {
            for (let y = 0; y < document.documentElement.scrollHeight; y += 600) { scrollTo(0, y); await new Promise((r) => setTimeout(r, 120)); }
            scrollTo(0, 0);
        });
    }
    await page.evaluate(() => Promise.race([new Promise((r) => setTimeout(r, 8000)), Promise.all([...document.images].filter((i) => !i.complete).map((i) => new Promise((r) => { i.onload = i.onerror = r; })))]));
    await wait(3500);
}
async function shot(page, name, options = {}) {
    const path = `${out}/${name}.webp`;
    await page.screenshot({ path, type: 'webp', quality: 82, ...options });
    files[name] = `landing/${name}.webp`;
}

// 1. The three theme demos: above the fold and full page at 1440 px.
for (const [theme, slug] of Object.entries({ heritage: 'saffron-house', dessert: 'sweet-swirl', fastfood: 'stackd-burgers' })) {
    const page = await browser.newPage();
    await prepare(page);
    await page.setViewport({ width: 1440, height: 900 });
    await page.goto(site(slug), { waitUntil: 'networkidle0', timeout: 90000 });
    await settle(page, true);
    await shot(page, `theme-${theme}`);
    await shot(page, `theme-${theme}-full`, { fullPage: true, quality: 72 });
    await page.close();
}

// 2. Online ordering page of a demo restaurant.
{
    const page = await browser.newPage();
    await prepare(page);
    await page.setViewport({ width: 1440, height: 900 });
    await page.goto(site('saffron-house', '/order'), { waitUntil: 'networkidle0', timeout: 90000 });
    await settle(page, false);
    await shot(page, 'app-ordering');
    await page.close();
}

// 3. POS and kitchen display, signed in as the demo owner of Baobab Table (it has order history).
{
    const ctx = await browser.createBrowserContext();
    const page = await ctx.newPage();
    await page.setViewport({ width: 1440, height: 900 });
    await page.goto(`${central}/_browser/login?email=owner%40example.com&to=/manage/baobab-table/kds`, { waitUntil: 'networkidle0', timeout: 90000 });
    await settle(page, false);
    await shot(page, 'app-kds');
    await page.goto(`${central}/manage/baobab-table/pos`, { waitUntil: 'networkidle0', timeout: 90000 });
    // Sign in at the till as the first staff tile (demo PIN 1111), open the register if it is closed.
    const tile = await page.$('button[wire\\:click^="pickStaff"]');
    if (tile) {
        await tile.click();
        await page.waitForSelector('input[wire\\:model="pin"]', { timeout: 10000 }).catch(() => null);
        await page.type('input[wire\\:model="pin"]', '1111').catch(() => null);
        await page.click('form[wire\\:submit="signIn"] button[type=submit]').catch(() => null);
        // The till is open once "Switch staff" (or the open-register form) shows; a busy local server can be slow.
        await page.waitForFunction(() => /Switch staff|Opening float/.test(document.body.innerText), { timeout: 30000, polling: 500 }).catch(() => null);
        await wait(1500);
        if (await page.$('form[wire\\:submit="openRegister"]')) {
            await page.type('form[wire\\:submit="openRegister"] input[wire\\:model="float"]', '200');
            await page.click('form[wire\\:submit="openRegister"] button[type=submit]');
            await wait(2500);
        }
    }
    await settle(page, false);
    await shot(page, 'app-pos');
    await ctx.close();
}

// 4. QR table ordering on a 390 px phone.
if (token) {
    const page = await browser.newPage();
    await prepare(page);
    await page.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
    await page.setUserAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1');
    await page.goto(site('baobab-table', `/t/${token}`), { waitUntil: 'networkidle0', timeout: 90000 });
    await settle(page, false);
    await shot(page, 'app-qr');
    await page.close();
}

await browser.close();
console.log(JSON.stringify(files));
