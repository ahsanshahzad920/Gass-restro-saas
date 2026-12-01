// Dev check: every product card and category tile on the heritage demo homepage with its image file;
// flags duplicates and alcohol words in the photo's stored description. Usage: node tools/hx-images.mjs
import puppeteer from 'puppeteer-core';
import { existsSync, readFileSync } from 'node:fs';

const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const p = await b.newPage();
await p.setViewport({ width: 1440, height: 900 });
await p.goto('http://saffron-house.dinein.localhost:8000/', { waitUntil: 'networkidle0', timeout: 60000 });
const rows = await p.evaluate(() => [
    ...[...document.querySelectorAll('.hx-cat')].map((el) => ({ kind: 'category', name: el.querySelector('.hx-cat-name')?.textContent.trim(), src: el.querySelector('img')?.getAttribute('src') || 'svg-placeholder' })),
    ...[...document.querySelectorAll('.hc-card')].map((el) => ({ kind: 'card', name: el.querySelector('.hc-name')?.textContent.trim(), src: el.querySelector('img')?.getAttribute('src') || 'svg-placeholder' })),
]);
await b.close();

const banned = /\b(alcohol|wine|beer|whisky|whiskey|cocktail|bar|pub|pork|bacon|ham|liquor|vodka|champagne)\b/i;
const fileOf = (src) => decodeURIComponent(src.split('/').pop()).replace(/-card\.webp$/, '');
const byFileForName = new Map();
let problems = 0;
for (const r of rows) {
    const file = fileOf(r.src);
    const meta = `storage/app/demo-images/${file}.jpg.json`;
    const about = existsSync(meta) ? JSON.parse(readFileSync(meta, 'utf8')).about || '' : '';
    const owner = byFileForName.get(file);
    const dup = owner && owner !== r.name && !file.startsWith('placeholder') && file !== 'svg-placeholder';
    if (!owner) byFileForName.set(file, r.name);
    const alcohol = banned.test(about + ' ' + file);
    problems += (dup ? 1 : 0) + (alcohol ? 1 : 0);
    console.log([r.kind.padEnd(8), (r.name || '').padEnd(24), file.padEnd(36), dup ? 'DUPLICATE of ' + owner : '', alcohol ? 'ALCOHOL?' : ''].join(' | '));
}
console.log(problems === 0 ? 'OK: no image used twice by different dishes/categories, no alcohol' : `PROBLEMS: ${problems}`);
