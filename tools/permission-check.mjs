// Dev check for Platform permissions: signs in as each demo platform role and requests every Platform URL.
// A user with no permissions must get 403 everywhere except My account. Prints a role × URL matrix
// (200 = opened, 403 = refused, → = redirected). Needs a server with DINEIN_BROWSER_LOGIN=true.
// Afterwards reset the demo users' two-factor (the test sign-in turns it on).
// Usage: node tools/permission-check.mjs [port]
import puppeteer from 'puppeteer-core';

const port = process.argv[2] || '8001';
const base = `http://dinein.localhost:${port}`;
const users = { none: 'noaccess@example.com', finance: 'finance@example.com', support: 'support@example.com', content: 'content@example.com', auditor: 'auditor@example.com', super: 'admin@example.com' };
const urls = ['/admin', '/admin/tenants', '/admin/plans', '/admin/plan-features', '/admin/subscriptions', '/admin/payments', '/admin/coupons', '/admin/gateways',
    '/admin/landing', '/admin/faqs', '/admin/testimonials', '/admin/posts', '/admin/pages', '/admin/announcements', '/admin/settings', '/admin/audit',
    '/admin/health', '/admin/reports', '/admin/users', '/admin/users/create', '/admin/roles', '/admin/roles/create', '/admin/permissions', '/admin/my-account'];

const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const result = {};
for (const [role, email] of Object.entries(users)) {
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    await p.goto(`${base}/_browser/login?email=${encodeURIComponent(email)}&to=/admin/my-account`, { waitUntil: 'domcontentloaded', timeout: 90000 });
    result[role] = {};
    for (const u of urls) {
        const res = await p.goto(base + u, { waitUntil: 'domcontentloaded', timeout: 90000 });
        const final = new URL(p.url()).pathname;
        const error = await p.evaluate(() => document.title.includes('Server Error') || !!document.querySelector('.exception-message'));
        result[role][u] = error ? 'ERR' : (final !== u ? '→' + final.replace('/admin', '') : String(res.status()));
    }
    await ctx.close();
}
await b.close();
const roles = Object.keys(users);
console.log('URL'.padEnd(24) + roles.map((r) => r.padEnd(14)).join(''));
for (const u of urls) console.log(u.padEnd(24) + roles.map((r) => result[r][u].padEnd(14)).join(''));
