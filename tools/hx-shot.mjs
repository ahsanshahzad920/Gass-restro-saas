import puppeteer from 'puppeteer-core';
const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
for (const [n, vp] of [['d', { width: 1440, height: 900 }], ['m', { width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 }]]) {
  const p = await b.newPage(); await p.setViewport(vp);
  await p.goto('http://saffron-house.dinein.localhost:8000/', { waitUntil: 'networkidle0', timeout: 60000 });
  await p.evaluate(() => { try { localStorage.setItem('ws-cookies', 'essential'); } catch {} document.querySelector('.ws-cookie')?.remove(); document.documentElement.classList.add('is-in'); document.querySelectorAll('.ws-reveal').forEach(e => e.classList.add('is-in')); });
  await new Promise(r => setTimeout(r, 1200));
  await p.screenshot({ path: `storage/app/screens/hx-${n}.png`, fullPage: n === 'd' });
  console.log(n, await p.evaluate(() => document.documentElement.scrollWidth + '/' + document.documentElement.clientWidth + ' h=' + document.documentElement.scrollHeight));
  await p.close();
}
await b.close();
