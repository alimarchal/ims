/**
 * Annotated screenshots for the Urdu user guide, the pitch and the README (docs/screenshots/guide/*.png).
 *
 *   BASE_URL=http://127.0.0.1:8000 node scripts/guide/shoot.mjs            # every shot
 *   BASE_URL=... ONLY=01,02 node scripts/guide/shoot.mjs                   # some shots (id prefixes)
 *
 * Needs a server on a database filled by `php artisan ims:demo` and `php artisan ims:accounting:backfill --demo-users`.
 * Fails (exit 1) on any browser console error, page error or HTTP 5xx, so the guide never shows a broken page.
 */
import { chromium } from 'playwright';
import { existsSync, mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { drawMarks, clearMarks } from './annotate.mjs';
import { SHOTS } from './shots.mjs';

const root = new URL('../..', import.meta.url).pathname;
const base = process.env.BASE_URL ?? 'http://127.0.0.1:8000';
const out = join(root, 'docs/screenshots/guide');
mkdirSync(out, { recursive: true });
const only = (process.env.ONLY ?? '').split(',').filter(Boolean);
const executablePath = [process.env.CHROME_PATH, '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome'].find((p) => p && existsSync(p));

const browser = await chromium.launch({ headless: true, executablePath, args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', `--use-file-for-fake-video-capture=${join(root, 'scripts/guide/fixtures/sample-face.mjpeg')}`] });
const shared = {};
const states = new Map();
const issues = [];

async function contextFor(user, shot) {
    const vp = shot.mobile ? { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } : { viewport: { width: shot.width ?? 1440, height: shot.height ?? 900 } };
    const opts = { deviceScaleFactor: shot.mobile ? 2 : 1, locale: 'en-US', timezoneId: 'Asia/Karachi', ...vp, permissions: ['camera'] };
    if (!user) return browser.newContext(opts);
    if (!states.has(user)) {
        const ctx = await browser.newContext(opts);
        const page = await ctx.newPage();
        await page.goto(`${base}/login`, { waitUntil: 'networkidle' });
        await page.fill('input[type=email]', user);
        await page.fill('input[type=password]', 'password');
        await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 30000 }), page.click('button[type=submit]')]);
        states.set(user, await ctx.storageState());
        await ctx.close();
    }
    return browser.newContext({ ...opts, storageState: states.get(user) });
}

for (const shot of SHOTS) {
    if (only.length && !only.some((o) => shot.id.startsWith(o))) continue;
    const ctx = await contextFor(shot.user, shot);
    const page = await ctx.newPage();
    page.on('console', (m) => {
        if (m.type() === 'error') issues.push(`${shot.id}: console ${m.text().slice(0, 200)}`);
    });
    page.on('pageerror', (e) => issues.push(`${shot.id}: page error ${e.message}`));
    page.on('response', (r) => {
        if (r.status() >= 500) issues.push(`${shot.id}: HTTP ${r.status()} ${r.url()}`);
    });
    try {
        await page.goto(base + (typeof shot.path === 'function' ? shot.path(shared) : shot.path), { waitUntil: 'networkidle', timeout: 45000 });
        if (shot.locale === 'ur') {
            await page.evaluate(async () => {
                const token = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '');
                await fetch('/locale', { method: 'POST', headers: { 'X-XSRF-TOKEN': token, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ locale: 'ur' }) });
            });
            await page.reload({ waitUntil: 'networkidle' });
        }
        if (shot.act) await shot.act(page, shared);
        await page.waitForTimeout(shot.wait ?? 500);
        const marks = [];
        for (const [i, m] of (shot.marks ?? []).entries()) {
            const [target, at] = Array.isArray(m) ? m : [m];
            try {
                const loc = (typeof target === 'string' ? page.locator(target) : await target(page)).first();
                await loc.waitFor({ state: 'visible', timeout: 4000 });
                const box = await loc.boundingBox();
                if (box) marks.push({ box, n: i + 1, at });
            } catch {
                console.log(`   ! ${shot.id}: mark ${i + 1} not found`);
                marks.push(null);
            }
        }
        await drawMarks(page, marks.filter(Boolean));
        await page.screenshot({ path: join(out, `${shot.id}.png`), fullPage: !!shot.full });
        await clearMarks(page);
        console.log(`ok ${shot.id}${marks.includes(null) ? ' (some marks missing)' : ''}`);
    } catch (e) {
        console.log(`FAIL ${shot.id}: ${e.message.split('\n')[0]}`);
        issues.push(`${shot.id}: ${e.message.split('\n')[0]}`);
    }
    if (shot.locale === 'ur') {
        await page.evaluate(async () => {
            const token = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '');
            await fetch('/locale', { method: 'POST', headers: { 'X-XSRF-TOKEN': token, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ locale: 'en' }) });
        });
    }
    await ctx.close();
}

await browser.close();
if (issues.length) {
    console.log(`\n${issues.length} issue(s):\n  ${issues.join('\n  ')}`);
    process.exitCode = 1;
} else {
    console.log('\nall shots taken, browser console clean');
}
