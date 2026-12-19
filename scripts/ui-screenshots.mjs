#!/usr/bin/env node
/**
 * Visual QA of the UI kit: screenshots of /ui-kit at 360 / 768 / 1024 / 1440 px in light, dark and Urdu (RTL), plus overlays
 * (dialog, bottom sheet, filters, command palette, confirm, error pages) into docs/screenshots/ui/.
 *
 *   npm run build && npm run ui:screenshots                  # self-contained: serves public/build with a static Inertia harness
 *   BASE_URL=http://127.0.0.1:8000 npm run ui:screenshots    # against `php artisan serve` (APP_ENV=local, app installed)
 *
 * Also asserts: no request leaves the origin (offline first), no console errors, no horizontal overflow at any width.
 */
import { createServer } from 'node:http';
import { readFileSync, existsSync, mkdirSync } from 'node:fs';
import { extname, join } from 'node:path';
import { chromium } from 'playwright';

const root = new URL('..', import.meta.url).pathname;
const out = join(root, 'docs/screenshots/ui');
mkdirSync(out, { recursive: true });

const MIME = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.woff': 'font/woff', '.json': 'application/json', '.svg': 'image/svg+xml', '.png': 'image/png' };

function harness(component, props, url) {
    const manifest = JSON.parse(readFileSync(join(root, 'public/build/manifest.json'), 'utf8'));
    const entry = manifest['resources/js/app.tsx'];
    const css = [...(manifest['resources/css/app.css'] ? [manifest['resources/css/app.css'].file] : []), ...(entry.css ?? [])];
    const page = JSON.stringify({ component, props: { errors: {}, ...props }, url, version: '', clearHistory: false, encryptHistory: false });
    return `<!DOCTYPE html><html lang="en" dir="ltr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>IMS</title>
<script>(function(){try{var d=document.documentElement,t=localStorage.getItem('ims.theme')||'system';var dark=t==='dark'||(t==='system'&&matchMedia('(prefers-color-scheme: dark)').matches);if(dark)d.classList.add('dark');var l=localStorage.getItem('ims.locale');if(l==='ur'||l==='en'){d.lang=l;d.dir=l==='ur'?'rtl':'ltr';}}catch(e){}})();</script>
${css.map((c) => `<link rel="stylesheet" href="/build/${c}">`).join('')}
<script type="module" src="/build/${entry.file}"></script></head>
<body><script data-page="app" type="application/json">${page.replace(/</g, '\\u003c')}</script><div id="app"></div></body></html>`;
}

function serve() {
    return new Promise((resolve) => {
        const server = createServer((req, res) => {
            const path = decodeURIComponent((req.url ?? '/').split('?')[0]);
            if (path.startsWith('/build/')) {
                const file = join(root, 'public', path);
                if (existsSync(file)) {
                    res.writeHead(200, { 'Content-Type': MIME[extname(file)] ?? 'application/octet-stream' });
                    return res.end(readFileSync(file));
                }
                res.writeHead(404);
                return res.end();
            }
            const m = /^\/errors\/(\d+)$/.exec(path);
            const html = m ? harness('Errors/Error', { status: Number(m[1]) }, path) : harness('UiKit/Index', {}, path);
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
            res.end(html);
        });
        server.listen(0, '127.0.0.1', () => resolve(server));
    });
}

const server = process.env.BASE_URL ? null : await serve();
const base = process.env.BASE_URL ?? `http://127.0.0.1:${server.address().port}`;
const origin = new URL(base).origin;
// CHROME_PATH, else Playwright's full Chromium (the headless shell is not always installed), else /usr/bin/google-chrome
const exe = [process.env.CHROME_PATH, chromium.executablePath(), '/usr/bin/google-chrome'].find((p) => p && existsSync(p));
const browser = await chromium.launch({ executablePath: exe });
const problems = [];

async function open(width, mode, path = '/ui-kit') {
    const height = width < 768 ? 780 : width < 1100 ? 1024 : 900;
    const ctx = await browser.newContext({ viewport: { width, height }, deviceScaleFactor: width < 768 ? 2 : 1, colorScheme: mode === 'dark' ? 'dark' : 'light', reducedMotion: 'reduce' });
    await ctx.addInitScript(([m]) => {
        localStorage.setItem('ims.theme', m === 'dark' ? 'dark' : 'light');
        localStorage.setItem('ims.locale', m === 'ur' ? 'ur' : 'en');
    }, [mode]);
    const page = await ctx.newPage();
    page.on('request', (r) => {
        const u = r.url();
        if (!u.startsWith(origin) && !u.startsWith('data:') && !u.startsWith('blob:')) problems.push(`remote request ${u}`);
    });
    page.on('console', (msg) => msg.type() === 'error' && problems.push(`console ${width}/${mode}: ${msg.text()}`));
    page.on('pageerror', (e) => problems.push(`pageerror ${width}/${mode}: ${e.message}`));
    await page.goto(`${base}${path}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(500);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    if (overflow > 1) problems.push(`horizontal overflow ${overflow}px at ${width}/${mode} ${path}`);
    return { ctx, page };
}

const shot = (page, name, full = false) => page.screenshot({ path: join(out, `${name}.png`), fullPage: full });

for (const mode of ['light', 'dark', 'ur']) {
    for (const width of [360, 768, 1024, 1440]) {
        const { ctx, page } = await open(width, mode);
        await shot(page, `uikit-${width}-${mode}`, true);
        await shot(page, `uikit-${width}-${mode}-top`);
        await ctx.close();
    }
}

// overlays
for (const [width, mode] of [[360, 'light'], [1440, 'light'], [1440, 'dark'], [360, 'ur']]) {
    const { ctx, page } = await open(width, mode);
    await page.getByTestId('open-modal').click();
    await page.waitForTimeout(400);
    await shot(page, `modal-${width}-${mode}`);
    await page.keyboard.press('Escape');

    await page.getByTestId('filters-toggle').click();
    await page.waitForTimeout(400);
    if (width < 768) await shot(page, `filters-${width}-${mode}`);
    else await page.getByTestId('filters-panel').screenshot({ path: join(out, `filters-${width}-${mode}.png`) });
    if (width < 768) await page.keyboard.press('Escape');
    else await page.getByTestId('filters-toggle').click();

    await page.getByTestId('open-confirm').click();
    await page.waitForTimeout(400);
    await shot(page, `confirm-${width}-${mode}`);
    await page.keyboard.press('Escape');

    await page.getByTestId('open-rule').click();
    await page.waitForTimeout(400);
    await shot(page, `rule-${width}-${mode}`);
    await page.keyboard.press('Escape');

    await page.getByTestId('global-search').first().click();
    await page.waitForTimeout(300);
    await page.keyboard.type(width < 768 ? 'fee' : 'st');
    await shot(page, `palette-${width}-${mode}`);
    await page.keyboard.press('Escape');

    if (width < 768) {
        await page.getByTestId('tab-more').click();
        await page.waitForTimeout(400);
        await shot(page, `drawer-${width}-${mode}`);
        await page.keyboard.press('Escape');
    }
    await page.getByTestId('open-toast').click();
    await page.waitForTimeout(300);
    await shot(page, `toast-${width}-${mode}`);
    await ctx.close();
}

for (const status of [403, 404, 500]) {
    const { ctx, page } = await open(1440, 'light', `/errors/${status}`);
    await shot(page, `error-${status}`);
    await ctx.close();
}
{
    const { ctx, page } = await open(360, 'ur', '/errors/404');
    await shot(page, 'error-404-360-ur');
    await ctx.close();
}

await browser.close();
server?.close();
if (problems.length) {
    console.error([...new Set(problems)].join('\n'));
    process.exit(1);
}
console.log(`screenshots written to docs/screenshots/ui (no remote requests, no console errors, no horizontal overflow)`);
