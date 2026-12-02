// Dev check for Platform permissions: signs in as each demo platform role and requests every Platform URL
// (plus one restaurant detail page). A user with no permissions must get 403 everywhere except My account.
// Prints a role × URL matrix (200 = opened, 403 = refused, → = redirected). Needs a server with DINEIN_BROWSER_LOGIN=true.
// The no-permission user/role are throw-away fixtures (is_test) created here and always deleted at the end.
// Usage: node tools/permission-check.mjs [port]
import puppeteer from 'puppeteer-core';
import { execSync } from 'node:child_process';

const port = process.argv[2] || '8001';
const base = `http://dinein.localhost:${port}`;
const fixtures = (a) => execSync(`bash -c ". .local/env.sh && php artisan platform:test-fixtures ${a}"`, { stdio: 'inherit' });
const users = { none: 'test-noaccess@example.test', finance: 'finance@example.com', support: 'support@example.com', content: 'content@example.com', auditor: 'auditor@example.com', super: 'admin@example.com' };
const urls = ['/admin', '/admin/tenants', '/admin/plans', '/admin/plan-features', '/admin/subscriptions', '/admin/payments', '/admin/coupons', '/admin/gateways',
    '/admin/webhooks', '/admin/landing', '/admin/faqs', '/admin/testimonials', '/admin/posts', '/admin/pages', '/admin/announcements', '/admin/contact-requests',
    '/admin/email-templates', '/admin/sent-emails', '/admin/settings', '/admin/audit', '/admin/health', '/admin/reports', '/admin/users', '/admin/users/create',
    '/admin/roles', '/admin/roles/create', '/admin/permissions', '/admin/my-account'];

fixtures('create');
const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const result = {};
const login = async (email, to) => {
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    await p.goto(`${base}/_browser/login?email=${encodeURIComponent(email)}&to=${to}`, { waitUntil: 'networkidle2', timeout: 90000 });
    return { ctx, p };
};
try {
    // One restaurant detail page: whoever can list restaurants must be able to open one.
    const s = await login(users.super, '/admin/tenants');
    const t = await s.p.evaluate(() => (document.documentElement.innerHTML.match(/\/admin\/tenants\/[0-9a-z]{20,}/) || [null])[0]);
    if (t) urls.push(t);
    await s.ctx.close();

    for (const [role, email] of Object.entries(users)) {
        const { ctx, p } = await login(email, '/admin/my-account');
        result[role] = {};
        for (const u of urls) {
            const res = await p.goto(base + u, { waitUntil: 'domcontentloaded', timeout: 90000 });
            const final = new URL(p.url()).pathname;
            const error = await p.evaluate(() => document.title.includes('Server Error') || !!document.querySelector('.exception-message'));
            result[role][u] = error ? 'ERR' : (final !== u ? '→' + final.replace('/admin', '') : String(res.status()));
        }
        await ctx.close();
    }
} finally {
    await b.close();
    fixtures('delete');
}
const roles = Object.keys(users);
console.log('URL'.padEnd(28) + roles.map((r) => r.padEnd(12)).join(''));
for (const u of urls) console.log((u.length > 27 ? '/admin/tenants/{id}' : u).padEnd(28) + roles.map((r) => (result[r]?.[u] ?? '-').padEnd(12)).join(''));
