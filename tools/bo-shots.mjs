// node tools/bo-shots.mjs <email> <path> <name> [js to run before the shot] → docs/design/shots/<name>-1440.png and -390.png. Needs the 8001 server with DINEIN_BROWSER_LOGIN=true.
import puppeteer from 'puppeteer-core';
const [email, path, name, js] = process.argv.slice(2);
const base = 'http://dinein.localhost:8001';
const b = await puppeteer.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: 'new', protocolTimeout: 300000, args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
const p = await b.newPage();
await p.goto(`${base}/_browser/login?email=${encodeURIComponent(email)}&to=${path}`, { waitUntil: 'networkidle2', timeout: 120000 });
for (const w of [1440, 390]) {
  await p.setViewport({ width: w, height: 900 });
  await p.goto(base + path, { waitUntil: 'networkidle2', timeout: 120000 });
  if (js) { await p.evaluate(js); await new Promise(r => setTimeout(r, 2500)); }
  await p.screenshot({ path: `docs/design/shots/${name}-${w}.png`, fullPage: true });
  console.log(name, w, await p.evaluate(() => document.documentElement.scrollWidth));
}
await b.close();
