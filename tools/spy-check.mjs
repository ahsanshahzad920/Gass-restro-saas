// Dev check for the fast-food scroll-spy: click every category tab, wait for the scroll, log the active tab.
import puppeteer from 'puppeteer-core';

const edge = process.env.EDGE_PATH || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const browser = await puppeteer.launch({ executablePath: edge, headless: 'new', args: ['--host-resolver-rules=MAP *.localhost 127.0.0.1, MAP dinein.localhost 127.0.0.1'] });
let ok = true;
for (const viewport of [{ width: 1440, height: 900 }, { width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 }]) {
    const page = await browser.newPage();
    await page.setViewport(viewport);
    await page.goto('http://stackd-burgers.dinein.localhost:8000/', { waitUntil: 'networkidle0', timeout: 60000 });
    const names = await page.$$eval('[data-spy] a', (as) => as.map((a) => a.textContent.trim()));
    for (let i = 0; i < names.length; i++) {
        await page.evaluate((n) => document.querySelectorAll('[data-spy] a')[n].click(), i);
        await new Promise((r) => setTimeout(r, 1600));
        const result = await page.evaluate(() => {
            const tabs = document.querySelector('[data-spy]').getBoundingClientRect();
            const active = document.querySelector('[data-spy] a.is-active')?.textContent.trim();
            const heading = document.querySelector(location.hash + ' h3')?.getBoundingClientRect().top;
            return { active, gapBelowTabs: Math.round(heading - tabs.bottom) };
        });
        const match = result.active === names[i];
        ok &&= match;
        console.log(JSON.stringify({ viewport: viewport.width, clicked: names[i], ...result, match }));
    }
    // Scrolled to the very bottom: the last section must be active.
    await page.evaluate(() => scrollTo(0, document.documentElement.scrollHeight));
    await new Promise((r) => setTimeout(r, 800));
    const bottom = await page.evaluate(() => document.querySelector('[data-spy] a.is-active')?.textContent.trim());
    ok &&= bottom === names[names.length - 1];
    console.log(JSON.stringify({ viewport: viewport.width, atBottom: bottom, match: bottom === names[names.length - 1] }));
    await page.close();
}
await browser.close();
console.log(ok ? 'ALL MATCH' : 'MISMATCH');
