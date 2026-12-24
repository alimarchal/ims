// Renders one HTML file to an A4 PDF with Chromium (used by build_guide.py).
//   node scripts/guide/pdf-en.mjs in.html out.pdf [--bare]
// Without --bare: the page's own @page margins, a PDF outline from the headings, tagged PDF.
// With --bare: zero margins (used for the running header/footer overlay).
// Fails on any console error or failed request (a missing image must never reach the printed guide).
import { chromium } from 'playwright';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const [input, output, flag] = process.argv.slice(2);
const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome' });
const page = await browser.newPage();
const errors = [];
page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
page.on('requestfailed', (r) => errors.push(`failed: ${r.url()}`));
page.on('response', (r) => r.status() >= 400 && errors.push(`HTTP ${r.status()}: ${r.url()}`));
await page.goto(pathToFileURL(resolve(input)).href, { waitUntil: 'load' });
await page.evaluate(() => document.fonts.ready);
const broken = await page.evaluate(() => [...document.images].filter((i) => !i.complete || !i.naturalWidth).map((i) => i.src));
errors.push(...broken.map((s) => `broken image: ${s}`));
await page.pdf({ path: output, format: 'A4', printBackground: true, preferCSSPageSize: true, outline: flag !== '--bare', tagged: flag !== '--bare' });
await browser.close();
if (errors.length) {
    console.error(errors.join('\n'));
    process.exit(1);
}
console.log(`wrote ${output}`);
