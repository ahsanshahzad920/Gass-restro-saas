// Dev helper: hero screenshots of the three theme demos (desktop 1440 and a real 390 px mobile
// emulation) plus a horizontal-overflow report. Usage: node tools/screens.mjs <label>
import puppeteer from 'puppeteer-core';

const label = process.argv[2] || 'shot';
const edge = process.env.EDGE_PATH || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const sites = { heritage: 'saffron-house', dessert: 'sweet-swirl', fastfood: 'stackd-burgers' };
const browser = await puppeteer.launch({ executablePath: edge, headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });

for (const [theme, slug] of Object.entries(sites)) {
    for (const [name, viewport] of [['desktop', { width: 1440, height: 900 }], ['mobile', { width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 3 }]]) {
        const page = await browser.newPage();
        await page.setViewport(viewport);
        if (name === 'mobile') await page.setUserAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1');
        await page.goto(`http://${slug}.dinein.localhost:8000/`, { waitUntil: 'networkidle0', timeout: 60000 });
        await new Promise((r) => setTimeout(r, 1500));
        await page.screenshot({ path: `storage/app/screens/${label}-${theme}-${name}.png` });
        if (name === 'mobile') {
            const report = await page.evaluate(() => {
                const w = document.documentElement.clientWidth;
                const wide = [...document.querySelectorAll('body *')].filter((el) => {
                    const r = el.getBoundingClientRect();
                    return r.width > 0 && (r.right > w + 1 || r.left < -1) && getComputedStyle(el).position !== 'fixed';
                }).slice(0, 6).map((el) => `${el.tagName.toLowerCase()}.${[...el.classList].slice(0, 3).join('.')} right=${Math.round(el.getBoundingClientRect().right)}`);
                return { scrollWidth: document.documentElement.scrollWidth, width: w, wide };
            });
            console.log(theme, JSON.stringify(report));
            await page.screenshot({ path: `storage/app/screens/${label}-${theme}-mobile-full.png`, fullPage: true });
        }
        await page.close();
    }
}
await browser.close();
