// Dev screenshots of the "Soft Coral" panels at 1440 and 390 px. Needs a server with DINEIN_BROWSER_LOGIN=true.
// Usage: node tools/coral-screens.mjs <before|after> [port] [only-name]
// Saves to storage/app/screens/coral-theme/<name>-<width>-<phase>.png
import puppeteer from 'puppeteer-core';
import { mkdirSync } from 'node:fs';

const phase = process.argv[2] || 'after';
const port = process.argv[3] || '8001';
const only = process.argv[4] || '';
const base = `http://dinein.localhost:${port}`;
const dir = process.env.SCREENS_DIR || 'storage/app/screens/coral-theme';
mkdirSync(dir, { recursive: true });

const shots = [
    ['restaurant-dashboard', 'saffron@example.com', '/manage/saffron-house/hub'],
    ['restaurant-dashboard-with-orders', 'owner@example.com', '/manage/baobab-table/hub'],
    ['platform-dashboard', 'admin@example.com', '/admin'],
    ['list-tenants', 'admin@example.com', '/admin/tenants'],
    ['form-settings', 'admin@example.com', '/admin/settings'],
    ['restaurant-view', 'admin@example.com', '/admin/tenants/01m8sgnew5q0je15akmfx41rrx'],
    ['login', null, '/login'],
    ['restaurant-orders', 'saffron@example.com', '/manage/saffron-house/orders'],
    ['error-403', 'saffron@example.com', '/admin/tools/backups'],
];

const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', protocolTimeout: 300000, args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const paths = [];
for (const [name, email, url] of shots) {
    if (only && !name.startsWith(only)) continue;
    for (const width of [1440, 390]) {
        const ctx = await b.createBrowserContext();
        const p = await ctx.newPage();
        const errors = [];
        p.on('pageerror', (e) => errors.push(e.message.slice(0, 120)));
        p.on('response', (r) => { if (r.status() >= 500) errors.push(`${r.status()} ${new URL(r.url()).pathname}`); });
        await p.setViewport({ width, height: width > 500 ? 900 : 844, deviceScaleFactor: 1 });
        if (email) await p.goto(`${base}/_browser/login?email=${encodeURIComponent(email)}&to=${encodeURIComponent(url)}`, { waitUntil: 'networkidle2', timeout: 120000 });
        await p.goto(base + url, { waitUntil: 'networkidle2', timeout: 120000 });
        await new Promise((r) => setTimeout(r, 2000));
        const overflow = await p.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1);
        const file = `${dir}/${name}-${width}-${phase}.png`;
        // Resize to the full height first and let the sidebar settle (a full-page capture resizes mid-transition).
        const h = await p.evaluate(() => document.documentElement.scrollHeight);
        await p.setViewport({ width, height: Math.min(h, 6000), deviceScaleFactor: 1 });
        await new Promise((r) => setTimeout(r, 1500));
        await p.screenshot({ path: file });
        paths.push(`${file}${overflow ? '  (page scrolls sideways!)' : ''}${errors.length ? '  errors: ' + errors.join(' | ') : ''}`);
        await ctx.close();
    }
}
await b.close();
console.log(paths.join('\n'));
