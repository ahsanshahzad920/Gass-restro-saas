// node tools/theme-shots.mjs <name> <url> [more name url…] → docs/design/shots/<name>-390.png and -1440.png (full page).
import puppeteer from 'puppeteer-core';
const args = process.argv.slice(2);
const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
for (let i = 0; i < args.length; i += 2) {
  const [name, url] = [args[i], args[i + 1]];
  for (const [w, vp] of [['1440', { width: 1440, height: 900 }], ['390', { width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 1 }]]) {
    const p = await b.newPage(); await p.setViewport(vp);
    await p.goto(url, { waitUntil: 'networkidle0', timeout: 90000 });
    await p.evaluate(() => { try { localStorage.setItem('ws-cookies', 'essential'); } catch {} document.querySelector('.ws-cookie')?.remove(); document.querySelectorAll('.ws-reveal').forEach(e => e.classList.add('is-in')); });
    await new Promise(r => setTimeout(r, 1000));
    await p.screenshot({ path: `docs/design/shots/${name}-${w}.png`, fullPage: true });
    console.log(name, w, await p.evaluate(() => document.documentElement.scrollWidth + '/' + document.documentElement.clientWidth));
    await p.close();
  }
}
await b.close();
