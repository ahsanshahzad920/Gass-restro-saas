// Dev check: opens every Platform edit page as Super Admin, switches every tab, opens every matrix module,
// then navigates away without changing anything. Any "Leave site?" (beforeunload) dialog is a false alarm.
// Also reports sideways page overflow. Needs a server with DINEIN_BROWSER_LOGIN=true.
// Usage: node tools/unsaved-dialog-check.mjs [port]
import puppeteer from 'puppeteer-core';

const port = process.argv[2] || '8001';
const base = `http://dinein.localhost:${port}`;
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const lists = ['/admin/users', '/admin/roles', '/admin/tenants', '/admin/plans', '/admin/coupons', '/admin/posts', '/admin/pages', '/admin/faqs', '/admin/announcements', '/admin/email-templates'];

const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const p = await b.newPage();
await p.setViewport({ width: 1366, height: 900 });
let dialogs = 0;
p.on('dialog', async (d) => { dialogs++; await d.accept(); });
await p.goto(`${base}/_browser/login?email=admin%40example.com&to=/admin`, { waitUntil: 'networkidle2', timeout: 90000 });

const edits = new Set(['/admin/roles/create', '/admin/users/create']);
for (const l of lists) {
    await p.goto(base + l, { waitUntil: 'networkidle2', timeout: 90000 }).catch(() => null);
    const found = await p.evaluate((l) => [...new Set([...document.querySelectorAll('a[href]')].map((a) => new URL(a.href).pathname).filter((h) => h.startsWith(l + '/') && h.endsWith('/edit')))].slice(0, 6), l);
    found.forEach((f) => edits.add(f));
}

let bad = 0;
for (const e of edits) {
    dialogs = 0;
    await p.goto(base + e, { waitUntil: 'networkidle2', timeout: 90000 }).catch(() => null);
    await wait(400);
    const tabs = await p.$$('[role="tab"], .fi-tabs-item');
    for (const t of tabs) { await t.click().catch(() => null); await wait(500); }
    await p.evaluate(() => [...document.querySelectorAll('button')].find((x) => x.textContent.trim() === 'Expand all')?.click());
    await wait(300);
    const overflow = await p.evaluate(() => document.documentElement.scrollWidth > innerWidth + 1);
    await p.goto(base + '/admin/my-account', { waitUntil: 'networkidle2', timeout: 90000 }).catch(() => null);
    const ok = dialogs === 0 && !overflow;
    if (!ok) bad++;
    console.log(`${ok ? 'OK  ' : 'FAIL'} ${e.padEnd(48)} tabs:${tabs.length} ${dialogs ? 'LEAVE-DIALOG ' : ''}${overflow ? 'overflow' : ''}`);
}
await b.close();
console.log(bad ? `${bad} page(s) failed` : 'No false "Leave site?" dialogs.');
