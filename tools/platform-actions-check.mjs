// Dev check for the Platform panel as Super Admin at 1366 px: visits every page, reports server/JS errors
// and sideways scrolling, then opens every header and row action (first row, incl. "…" menus) and closes
// it again (Escape). Actions that run without a modal are listed as "ran". Destructive ones never run:
// they all ask for confirmation first, and the confirmation is cancelled.
// Needs a server with DINEIN_BROWSER_LOGIN=true. Usage: node tools/platform-actions-check.mjs [port]
import puppeteer from 'puppeteer-core';

const port = process.argv[2] || '8001';
const base = `http://dinein.localhost:${port}`;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const pages = ['/admin/sent-emails', '/admin', '/admin/tenants', '/admin/tenants/create', '/admin/plans', '/admin/plan-features', '/admin/subscriptions', '/admin/payments', '/admin/coupons',
    '/admin/webhooks', '/admin/gateways', '/admin/landing', '/admin/faqs', '/admin/testimonials', '/admin/posts', '/admin/pages', '/admin/announcements',
    '/admin/contact-requests', '/admin/email-templates', '/admin/sent-emails', '/admin/settings', '/admin/users', '/admin/users/create', '/admin/roles',
    '/admin/roles/create', '/admin/permissions', '/admin/audit', '/admin/health', '/admin/reports', '/admin/my-account'];
// Never click these even though they open a confirmation first.
const skip = /logout|impersonate|stopImpersonating/i;

const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', protocolTimeout: 300000, args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const p = await b.newPage();
await p.setViewport({ width: 1366, height: 900 });
let serverErrors = [];
p.on('response', (r) => { if (r.status() >= 500) serverErrors.push(`${r.status()} ${new URL(r.url()).pathname}`); });
p.on('pageerror', (e) => serverErrors.push('js: ' + e.message.slice(0, 120)));
p.on('dialog', (d) => d.dismiss());
await p.goto(`${base}/_browser/login?email=admin%40example.com&to=/admin`, { waitUntil: 'domcontentloaded', timeout: 90000 });

// A restaurant page too.
const tenantUrl = await p.evaluate(async (u) => { const r = await fetch(u); const h = await r.text(); const m = h.match(/href="([^"]*\/admin\/tenants\/[0-9a-z]{20,})"/); return m ? new URL(m[1], location.href).pathname : null; }, base + '/admin/tenants');
if (tenantUrl) pages.splice(3, 0, tenantUrl);

const report = [];
for (const path of pages) {
    serverErrors = [];
    await p.goto(base + path, { waitUntil: 'networkidle2', timeout: 120000 }).catch(() => null);
    await wait(500);
    const overflow = await p.evaluate(() => {
        const doc = document.documentElement.scrollWidth > innerWidth + 1;
        const tables = [...document.querySelectorAll('.fi-ta-content, .fi-ta-content-ctn')].some((t) => t.scrollWidth > t.clientWidth + 2);
        return doc ? 'page' : (tables ? 'table' : '');
    });
    const actions = await p.evaluate(() => {
        const seen = new Set();
        return [...document.querySelectorAll('[wire\\:click]')].map((el) => el.getAttribute('wire:click')).filter((c) => /mountAction|mountTableAction/.test(c) && !/mountTableBulkAction/.test(c))
            .filter((c) => { const name = (c.match(/['"]([\w-]+)['"]/) || [])[1] + (c.includes('mountTableAction') ? ':row' : ''); if (seen.has(name)) return false; seen.add(name); return true; });
    });
    const results = [];
    for (const call of actions) {
        const name = (call.match(/['"]([\w-]+)['"]/) || [])[1] || call;
        if (skip.test(name)) { results.push(name + ':skipped'); continue; }
        const before = serverErrors.length;
        const clicked = await p.evaluate((c) => { const el = [...document.querySelectorAll('[wire\\:click]')].find((e) => e.getAttribute('wire:click') === c); if (!el) return false; el.click(); return true; }, call);
        if (!clicked) { results.push(name + ':gone'); continue; }
        await wait(1500);
        const state = await p.evaluate(() => {
            const modal = [...document.querySelectorAll('.fi-modal-window')].some((m) => m.offsetParent !== null);
            const lwError = !!document.querySelector('#livewire-error');
            return lwError ? 'ERROR' : (modal ? 'modal' : 'ran');
        });
        results.push(name + ':' + (serverErrors.length > before ? 'ERROR(' + serverErrors.slice(before).join(',') + ')' : state));
        await p.keyboard.press('Escape');
        await wait(400);
        await p.evaluate(() => document.querySelector('#livewire-error')?.remove());
        if (!new URL(p.url()).pathname.startsWith(path.split('?')[0])) { await p.goto(base + path, { waitUntil: 'networkidle2', timeout: 120000 }).catch(() => null); }
    }
    report.push({ path, errors: [...new Set(serverErrors)].slice(0, 3), overflow, actions: results });
}
await b.close();
for (const r of report) {
    const bad = r.errors.length || r.overflow || r.actions.some((a) => a.includes('ERROR'));
    console.log(`${bad ? 'FAIL' : 'OK  '} ${r.path.padEnd(34)} ${r.overflow ? 'overflow:' + r.overflow + ' ' : ''}${r.errors.join(' ')}\n      ${r.actions.join('  ') || '(no actions)'}`);
}
