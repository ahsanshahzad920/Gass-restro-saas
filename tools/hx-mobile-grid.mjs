// Dev helper: screenshot the featured grid at 390 px (mobile list cards).
import puppeteer from 'puppeteer-core';
const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const p = await b.newPage();
await p.setViewport({ width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 });
await p.goto('http://saffron-house.dinein.localhost:8000/#featured', { waitUntil: 'networkidle0', timeout: 60000 });
await p.evaluate(() => { document.querySelector('.ws-cookie')?.remove(); document.querySelectorAll('.ws-reveal').forEach((e) => e.classList.add('is-in')); document.querySelector('#featured .hx-grid').scrollIntoView(); scrollBy(0, -80); });
await new Promise((r) => setTimeout(r, 1500));
await p.screenshot({ path: 'storage/app/screens/hx-m-grid.png' });
console.log(await p.evaluate(() => document.documentElement.scrollWidth));
await b.close();
