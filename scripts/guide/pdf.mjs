// Prints the built Urdu HTML docs to A4 PDF with real Chromium (fonts embedded, page numbers in the footer).
//   node scripts/guide/pdf.mjs [file.html ...]
// Default: the user guide and both proposals. CHROME_PATH overrides the browser.
import { chromium } from 'playwright';
import { existsSync } from 'node:fs';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const files = process.argv.slice(2).length
    ? process.argv.slice(2)
    : ['docs/guides/urdu/user-guide.html', 'docs/pitch/proposal-short.html', 'docs/pitch/proposal-long.html'];

const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome' });
const page = await browser.newPage();
const errors = [];
page.on('console', (m) => m.type() === 'error' && errors.push(m.text()));
page.on('requestfailed', (r) => errors.push(`failed: ${r.url()}`));

for (const f of files) {
    if (!existsSync(f)) {
        console.log(`skip ${f} (missing)`);
        continue;
    }
    await page.goto(pathToFileURL(resolve(f)).href, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    const out = f.replace(/\.html$/, '.pdf');
    await page.pdf({
        path: out,
        format: 'A4',
        printBackground: true,
        preferCSSPageSize: true,
        displayHeaderFooter: true,
        headerTemplate: '<span></span>',
        footerTemplate: '<div style="font-size:8px;color:#64748b;width:100%;text-align:center;font-family:sans-serif"><span class="pageNumber"></span> / <span class="totalPages"></span></div>',
    });
    console.log(`wrote ${out}`);
}
await browser.close();
if (errors.length) {
    console.error(errors.join('\n'));
    process.exit(1);
}
