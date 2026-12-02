// Dev check for DINEIN_DISABLE_2FA=true (APP_ENV=local): signs in through the real /login form with 12345678 as a
// Super admin, Finance and a restaurant owner (all with two-factor turned on first) and expects each to land on
// its dashboard with no "Two-factor code" screen. Usage: node tools/login-bypass-check.mjs [port]
import puppeteer from 'puppeteer-core';

const port = process.argv[2] || '8001';
const base = `http://dinein.localhost:${port}`;
const users = ['admin@example.com', 'finance@example.com', 'owner@example.com'];
const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
// The dev-only /_browser/login helper turns two-factor on for the account; use it once per user, in a throw-away context.
for (const email of users) {
    const ctx = await b.createBrowserContext();
    await (await ctx.newPage()).goto(`${base}/_browser/login?email=${encodeURIComponent(email)}&to=/`, { waitUntil: 'domcontentloaded', timeout: 90000 });
    await ctx.close();
}
let bad = 0;
for (const email of users) {
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    await p.goto(`${base}/login`, { waitUntil: 'networkidle2', timeout: 90000 });
    await p.type('input[name=email]', email);
    await p.type('input[name=password]', '12345678');
    await Promise.all([p.waitForNavigation({ waitUntil: 'networkidle2', timeout: 90000 }).catch(() => null), p.click('form button[type=submit]')]);
    const challenge = await p.evaluate(() => location.pathname.includes('two-factor') || document.body.innerText.includes('Two-factor code'));
    const url = p.url();
    const ok = !challenge && !/\/login/.test(new URL(url).pathname);
    if (!ok) bad++;
    console.log(`${ok ? 'OK  ' : 'FAIL'} ${email.padEnd(22)} → ${url}${challenge ? '  (2FA screen)' : ''}`);
    await ctx.close();
}
await b.close();
process.exit(bad ? 1 : 0);
