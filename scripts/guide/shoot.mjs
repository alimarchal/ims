/**
 * Annotated screenshots for the user guides, the pitch and the README.
 *
 *   BASE_URL=http://127.0.0.1:8000 node scripts/guide/shoot.mjs                 # Urdu guide set -> docs/screenshots/guide/*.png
 *   BASE_URL=... GUIDE=en node scripts/guide/shoot.mjs                          # English guide set -> docs/screenshots/guide-en/*.png
 *                                                                               #   plus clean copies -> docs/screenshots/clean/*.png
 *                                                                               #   plus the legend of every picture -> guide-en/legends.json
 *   BASE_URL=... ONLY=01,02 node scripts/guide/shoot.mjs                        # some shots (id prefixes)
 *
 * Needs a server on a database filled by `php artisan ims:demo`, `php artisan ims:accounting:backfill --demo-users` and
 * `php scripts/guide/seed_extras.php`.
 * Fails (exit 1) on any browser console error, page error or HTTP 5xx, so the guide never shows a broken page.
 */
import { chromium } from 'playwright';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { drawMarks, clearMarks } from './annotate.mjs';

const EN = process.env.GUIDE === 'en';
const { SHOTS } = await import(EN ? './shots-en.mjs' : './shots.mjs');
const root = new URL('../..', import.meta.url).pathname;
const base = process.env.BASE_URL ?? 'http://127.0.0.1:8000';
const out = join(root, EN ? 'docs/screenshots/guide-en' : 'docs/screenshots/guide');
const cleanOut = EN ? join(root, 'docs/screenshots/clean') : null;
const scale = Number(process.env.SCALE ?? (EN ? 2 : 1));
const style = EN ? 'print' : 'classic';
for (const d of [out, cleanOut].filter(Boolean)) mkdirSync(d, { recursive: true });
const legendFile = join(out, 'legends.json');
const legends = EN && existsSync(legendFile) ? JSON.parse(readFileSync(legendFile, 'utf8')) : {};
const only = (process.env.ONLY ?? '').split(',').filter(Boolean);
const executablePath = [process.env.CHROME_PATH, '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome'].find((p) => p && existsSync(p));

const browser = await chromium.launch({ headless: true, executablePath, args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', `--use-file-for-fake-video-capture=${join(root, 'scripts/guide/fixtures/sample-face.mjpeg')}`] });
const shared = {};
const states = new Map();
const issues = [];

async function contextFor(user, shot) {
    const vp = shot.mobile ? { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } : { viewport: { width: shot.width ?? 1440, height: shot.height ?? 900 } };
    const opts = { deviceScaleFactor: shot.mobile ? Math.max(2, scale) : scale, locale: 'en-US', timezoneId: 'Asia/Karachi', ...vp, permissions: ['camera'] };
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

/** A mark is a locator fn / CSS selector, or [target, at], or { t, at, see, label } (English set). */
function parseMark(m) {
    if (Array.isArray(m)) return { t: m[0], at: m[1] };
    if (typeof m === 'object' && m && 't' in m) return m;
    return { t: m };
}

async function setLocale(page, locale) {
    await page.evaluate(async (locale) => {
        const token = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '');
        await fetch('/locale', { method: 'POST', headers: { 'X-XSRF-TOKEN': token, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ locale }) });
    }, locale);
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
            await setLocale(page, 'ur');
            await page.reload({ waitUntil: 'networkidle' });
        }
        if (shot.act) await shot.act(page, shared);
        await page.waitForTimeout(shot.wait ?? 500);
        const marks = [];
        const legend = [];
        let n = 0;
        for (const [i, raw] of (shot.marks ?? []).entries()) {
            const m = parseMark(raw);
            try {
                const loc = (typeof m.t === 'string' ? page.locator(m.t) : await m.t(page)).first();
                await loc.waitFor({ state: 'visible', timeout: 4000 });
                const box = await loc.boundingBox();
                if (!box) throw new Error('no box');
                n = EN ? n + 1 : i + 1; // the Urdu text refers to the list position
                marks.push({ box, n, at: m.at, see: !!m.see });
                legend.push({ n, see: !!m.see, label: m.label ?? '' });
            } catch {
                console.log(`   ! ${shot.id}: mark "${m.label ?? '?'}" not found`);
                issues.push(`${shot.id}: mark "${m.label ?? '?'}" not found`);
            }
        }
        if (cleanOut) await page.screenshot({ path: join(cleanOut, `${shot.id}.png`), fullPage: !!shot.full });
        await drawMarks(page, marks, style);
        await page.screenshot({ path: join(out, `${shot.id}.png`), fullPage: !!shot.full });
        await clearMarks(page);
        if (EN) legends[shot.id] = { title: shot.title ?? '', marks: legend, mobile: !!shot.mobile };
        console.log(`ok ${shot.id} (${legend.length} marks)`);
    } catch (e) {
        console.log(`FAIL ${shot.id}: ${e.message.split('\n')[0]}`);
        issues.push(`${shot.id}: ${e.message.split('\n')[0]}`);
    }
    if (shot.locale === 'ur') await setLocale(page, 'en');
    await ctx.close();
}

await browser.close();
if (EN) writeFileSync(legendFile, JSON.stringify(Object.fromEntries(Object.entries(legends).sort()), null, 1) + '\n');
if (issues.length) {
    console.log(`\n${issues.length} issue(s):\n  ${issues.join('\n  ')}`);
    process.exitCode = 1;
} else {
    console.log('\nall shots taken, browser console clean');
}
