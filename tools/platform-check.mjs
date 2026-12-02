// Dev check: opens every Platform panel page (and the restaurant Billing page) as a demo user and reports
// HTTP errors, Laravel error pages and console errors. Needs a server started with DINEIN_BROWSER_LOGIN=true.
// Usage: node tools/platform-check.mjs [port]
import puppeteer from 'puppeteer-core';

const port = process.argv[2] || '8001';
const base = `http://dinein.localhost:${port}`;
const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });

async function visit(email, paths) {
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    await p.setViewport({ width: 1366, height: 900 });
    const errors = [];
    p.on('pageerror', (e) => errors.push('js: ' + e.message));
    await p.goto(`${base}/_browser/login?email=${encodeURIComponent(email)}&to=/admin`, { waitUntil: 'networkidle0', timeout: 60000 });
    const out = [];
    for (const path of paths) {
        errors.length = 0;
        const res = await p.goto(base + path, { waitUntil: 'networkidle0', timeout: 60000 });
        const title = await p.title();
        const bad = await p.evaluate(() => !!document.querySelector('.exception-message, #sf-resetcontent') || document.body.innerText.includes('Internal Server Error'));
        const msg = bad ? await p.evaluate(() => (document.querySelector('.exception-message, h1')?.innerText || '').slice(0, 200)) : '';
        out.push({ path, status: res.status(), ok: res.status() < 400 && !bad && errors.length === 0, title: title.slice(0, 50), msg: bad ? msg + ' :: ' + title.slice(0, 160) : '', js: errors.slice(0, 2) });
    }
    await ctx.close();
    return out;
}

const admin = ['/admin', '/admin/tenants', '/admin/tenants/create', '/admin/tenants/01m8q2btn499d2292fd38z9dbk', '/admin/plans', '/admin/plan-features', '/admin/subscriptions', '/admin/payments', '/admin/coupons', '/admin/gateways',
    '/admin/landing', '/admin/faqs', '/admin/testimonials', '/admin/posts', '/admin/pages', '/admin/announcements', '/admin/settings', '/admin/users', '/admin/roles', '/admin/permissions', '/admin/my-account',
    '/admin/audit', '/admin/health', '/admin/reports', '/admin/webhooks', '/admin/email-templates', '/admin/sent-emails', '/admin/contact-requests'];
const results = {
    admin: await visit('admin@example.com', admin),
    finance: await visit('finance@example.com', ['/admin', '/admin/payments']),
    owner: await visit('ember-and-oak@example.com', ['/manage/ember-and-oak/billing']),
};
for (const [who, rows] of Object.entries(results)) {
    for (const r of rows) console.log(`${r.ok ? 'OK  ' : 'FAIL'} ${who.padEnd(8)} ${String(r.status).padEnd(4)} ${r.path.padEnd(32)} ${r.msg} ${r.js.join(' | ')}`);
}
await b.close();
