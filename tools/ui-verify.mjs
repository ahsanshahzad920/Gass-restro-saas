// Dev check for the "Soft Coral" UI on both panels. For each page at 1440/1280/390 px it reports: sideways page scroll,
// leftover old-green colours (the basil scale from resources/css/tokens.css, scanned in computed styles), a top bar that
// is see-through when content scrolls under it, and toolbar buttons whose labels are cut off. Then it saves hover
// screenshots (primary button, sidebar item, segmented control, table row, chart bar) to storage/app/screens/ui-round2/.
// Needs a server with DINEIN_BROWSER_LOGIN=true. Usage: node tools/ui-verify.mjs [port]
import puppeteer from 'puppeteer-core';
import { readFileSync, mkdirSync } from 'node:fs';

const port = process.argv[2] || '8001';
const base = `http://dinein.localhost:${port}`;
const dir = 'storage/app/screens/ui-round2';
mkdirSync(dir, { recursive: true });

const hex = (h) => { const n = parseInt(h.slice(1), 16); return `rgb(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255})`; };
const tokens = readFileSync('resources/css/tokens.css', 'utf8');
const greens = [...new Set([...tokens.matchAll(/--color-basil-\d+:\s*(#[0-9a-f]{6})/gi)].map((m) => hex(m[1])).concat([hex('#1a5a3e'), hex('#0f3325'), hex('#13251c')]))];

const pages = [
    ['admin@example.com', ['/admin', '/admin/tenants', '/admin/settings', '/admin/payments', '/admin/users', '/admin/tenants/01m8sgnew5q0je15akmfx41rrx']],
    ['saffron@example.com', ['/manage/saffron-house/hub', '/manage/saffron-house/orders', '/manage/saffron-house/products', '/manage/saffron-house/settings']],
];

const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', protocolTimeout: 300000, args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
let bad = 0;
for (const [email, urls] of pages) {
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    await p.goto(`${base}/_browser/login?email=${encodeURIComponent(email)}&to=${urls[0]}`, { waitUntil: 'networkidle2', timeout: 120000 });
    for (const width of [1440, 1280, 390]) {
        await p.setViewport({ width, height: 900 });
        for (const url of urls) {
            await p.goto(base + url, { waitUntil: 'networkidle2', timeout: 120000 }).catch(() => null);
            await new Promise((r) => setTimeout(r, 1200));
            const r = await p.evaluate((greens) => {
                const out = { scroll: document.documentElement.scrollWidth > innerWidth + 1, green: [], topbar: '', cut: [] };
                for (const el of document.querySelectorAll('body *')) {
                    const cs = getComputedStyle(el);
                    for (const prop of ['color', 'backgroundColor', 'borderTopColor', 'fill', 'stroke']) {
                        if (greens.includes(cs[prop]) && (prop !== 'borderTopColor' || parseFloat(cs.borderTopWidth) > 0)) {
                            out.green.push(`${el.tagName.toLowerCase()}.${String(el.className).split(' ').slice(0, 2).join('.')} ${prop}`);
                        }
                    }
                }
                const tb = document.querySelector('.fi-topbar');
                if (tb) {
                    const bg = getComputedStyle(tb).backgroundColor;
                    const alpha = bg.startsWith('rgba') ? parseFloat(bg.split(',')[3]) : 1;
                    if (alpha < 0.6) out.topbar = `see-through (${bg})`;
                }
                for (const el of document.querySelectorAll('.fi-ta-header-toolbar .fi-btn, .fi-header .fi-btn, .c-seg button')) {
                    if (el.scrollWidth > el.clientWidth + 1) out.cut.push(el.textContent.trim().slice(0, 30));
                }
                out.green = [...new Set(out.green)].slice(0, 4);
                return out;
            }, greens);
            const fail = r.scroll || r.green.length || r.topbar || r.cut.length;
            if (fail) bad++;
            console.log(`${fail ? 'FAIL' : 'OK  '} ${String(width).padEnd(5)} ${url.padEnd(46)} ${r.scroll ? 'sideways-scroll ' : ''}${r.topbar} ${r.green.length ? 'green: ' + r.green.join(', ') : ''} ${r.cut.length ? 'cut: ' + r.cut.join(' | ') : ''}`);
        }
    }

    // Hover states (1440).
    await p.setViewport({ width: 1440, height: 900 });
    const hover = async (url, selector, name) => {
        await p.goto(base + url, { waitUntil: 'networkidle2', timeout: 120000 }).catch(() => null);
        await new Promise((r) => setTimeout(r, 1200));
        const el = await p.$(selector);
        if (!el) { console.log(`hover: ${name} — not found`); return; }
        await el.hover();
        await new Promise((r) => setTimeout(r, 400));
        const box = await el.boundingBox();
        const pad = 60;
        await p.screenshot({ path: `${dir}/hover-${name}.png`, clip: { x: Math.max(0, box.x - pad), y: Math.max(0, box.y - pad), width: Math.min(1440, box.width + pad * 2), height: box.height + pad * 2 } });
        console.log(`hover: ${dir}/hover-${name}.png`);
    };
    if (email.startsWith('admin')) {
        await hover('/admin/tenants', '.fi-header .fi-btn.fi-color-primary', 'primary-button');
        await hover('/admin/tenants', '.fi-sidebar-item:not(.fi-active) .fi-sidebar-item-btn', 'sidebar-item');
        await hover('/admin/tenants', '.fi-ta-row', 'table-row');
    } else {
        await hover('/manage/saffron-house/hub', '.c-seg button[aria-pressed="false"]', 'segmented-control');
        await hover('/manage/saffron-house/hub', '.c-bar-wrap', 'chart-bar');
    }
    await ctx.close();
}
await b.close();
console.log(bad ? `${bad} page checks failed` : 'All page checks passed');
