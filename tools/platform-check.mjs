// Dev check: opens every Platform panel page (and the restaurant Billing page) as a demo user and reports
// HTTP errors, Laravel error pages and console errors. Also opens the view and edit page of up to 3 records per
// resource (oldest, middle, newest), the view page of EVERY restaurant, and clicks every tab on each.
// Needs a server started with DINEIN_BROWSER_LOGIN=true. Usage: node tools/platform-check.mjs [port]
import puppeteer from 'puppeteer-core';
import { execFileSync } from 'node:child_process';

const port = process.argv[2] || '8001';
const base = `http://dinein.localhost:${port}`;

// Record URLs come from the app itself (unscoped queries, so tenant-owned models work in central context).
const php = `$out = [];
foreach (Filament\\Facades\\Filament::getPanel('platform')->getResources() as $r) {
    $pages = array_values(array_intersect(['view', 'edit'], array_keys($r::getPages())));
    if ($pages === []) continue;
    $m = $r::getModel(); $q = fn () => $r::getEloquentQuery()->withoutGlobalScope(App\\Models\\Scopes\\TenantScope::class)->when(is_a($m, Spatie\\Permission\\Contracts\\Role::class, true), fn ($x) => $x->where('name', '!=', 'super-admin')); $key = (new $m)->getQualifiedKeyName();
    $n = $q()->count(); if ($n === 0) continue;
    $recs = collect([$q()->orderBy($key)->first(), $q()->orderBy($key)->skip(intdiv($n, 2))->first(), $q()->orderByDesc($key)->first()])->filter()->unique(fn ($x) => $x->getKey());
    foreach ($recs as $rec) foreach ($pages as $p) $out[] = parse_url($r::getUrl($p, ['record' => $rec], panel: 'platform'), PHP_URL_PATH);
}
foreach (App\\Models\\Tenant::withTrashed()->orderBy('created_at')->get() as $t) $out[] = '/admin/tenants/'.$t->getRouteKey().'#'.$t->name;
echo 'URLS='.json_encode(array_values(array_unique($out)));`;
const raw = execFileSync('bash', ['-c', '. .local/env.sh && php artisan tinker --execute "$CODE"'], { env: { ...process.env, CODE: php } }).toString();
const records = JSON.parse(raw.slice(raw.indexOf('URLS=') + 5).trim());

const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', protocolTimeout: 300000, args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });

async function visit(email, paths, tabs = false) {
    const ctx = await b.createBrowserContext();
    const p = await ctx.newPage();
    await p.setViewport({ width: 1366, height: 900 });
    const errors = [];
    p.on('pageerror', (e) => errors.push('js: ' + e.message.slice(0, 120)));
    p.on('response', (r) => { if (r.status() >= 500) errors.push(`${r.status()} ${new URL(r.url()).pathname}`); });
    p.on('dialog', (d) => d.accept());
    await p.goto(`${base}/_browser/login?email=${encodeURIComponent(email)}&to=/admin`, { waitUntil: 'networkidle0', timeout: 60000 });
    const out = [];
    for (const entry of paths) {
        const [path, label] = entry.split('#');
        errors.length = 0;
        const res = await p.goto(base + path, { waitUntil: 'networkidle0', timeout: 90000 }).catch(() => null);
        let tabCount = 0;
        const failedTabs = [];
        if (tabs && res && res.status() < 400) {
            const n = await p.$$eval('[role="tab"], .fi-tabs-item', (els) => els.length);
            for (let i = 0; i < n; i++) {
                const before = errors.length;
                const name = await p.evaluate((i) => { const el = document.querySelectorAll('[role="tab"], .fi-tabs-item')[i]; el?.click(); return (el?.innerText || '').trim(); }, i);
                await new Promise((r) => setTimeout(r, 700));
                const broken = await p.evaluate(() => !!document.querySelector('#livewire-error, .exception-message'));
                if (broken || errors.length > before) failedTabs.push(name);
                tabCount++;
            }
        }
        const bad = await p.evaluate(() => !!document.querySelector('.exception-message, #sf-resetcontent, #livewire-error') || document.body.innerText.includes('Internal Server Error')).catch(() => true);
        const msg = bad ? await p.evaluate(() => (document.querySelector('.exception-message, h1')?.innerText || document.title).slice(0, 200)).catch(() => '') : '';
        const status = res ? res.status() : 0;
        out.push({ path: label ? `${path} (${label})` : path, status, ok: status > 0 && status < 400 && !bad && errors.length === 0 && failedTabs.length === 0, msg, js: [...new Set(errors)].slice(0, 2), tabs: tabCount, failedTabs });
    }
    await ctx.close();
    return out;
}

const admin = ['/admin', '/admin/tenants', '/admin/tenants/create', '/admin/plans', '/admin/plan-features', '/admin/subscriptions', '/admin/payments', '/admin/coupons', '/admin/gateways',
    '/admin/landing', '/admin/faqs', '/admin/testimonials', '/admin/posts', '/admin/pages', '/admin/announcements', '/admin/settings', '/admin/users', '/admin/roles', '/admin/permissions', '/admin/my-account',
    '/admin/audit', '/admin/health', '/admin/reports', '/admin/webhooks', '/admin/email-templates', '/admin/sent-emails', '/admin/contact-requests'];
const results = {
    admin: await visit('admin@example.com', admin),
    records: await visit('admin@example.com', records, true),
    finance: await visit('finance@example.com', ['/admin', '/admin/payments']),
    owner: await visit('ember-and-oak@example.com', ['/manage/ember-and-oak/billing']),
};
let failed = 0;
for (const [who, rows] of Object.entries(results)) {
    for (const r of rows) {
        if (!r.ok) failed++;
        console.log(`${r.ok ? 'OK  ' : 'FAIL'} ${who.padEnd(8)} ${String(r.status).padEnd(4)} ${r.path.padEnd(48)} ${r.tabs ? 'tabs:' + r.tabs + ' ' : ''}${r.failedTabs.length ? 'bad tabs: ' + r.failedTabs.join(', ') + ' ' : ''}${r.msg} ${r.js.join(' | ')}`);
    }
}
console.log(failed ? `${failed} failed` : 'All pages OK');
await b.close();
