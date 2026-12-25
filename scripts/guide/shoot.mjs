/**
 * Annotated screenshots of the user guides: every shot once with the app in English and once in Urdu, from the same data.
 *
 *   BASE_URL=http://127.0.0.1:8000 node scripts/guide/shoot.mjs      # docs/screenshots/guide-en/*.png and guide-ur/*.png,
 *                                                                    #   the legend of every picture -> guide-en/legends.json,
 *                                                                    #   the covers without marks -> cover.png
 *   BASE_URL=... ONLY=01,02 node scripts/guide/shoot.mjs             # some shots (id prefixes)
 *   OUT=/some/folder ...                                             # trial run: write everything there, leave docs/ alone
 *   WORKERS=3                                                        # browser tabs at the same time
 *
 * Needs a server on a database filled by `php artisan ims:demo`, `php artisan ims:accounting:backfill --demo-users`,
 * `php scripts/guide/seed_extras.php` and `php scripts/guide/neutral_demo.php`, and the Vite dev server (`npm run dev`).
 * The actions and marks are written for the English screen. For the Urdu picture the marked elements are tagged, the app is
 * switched to Urdu on the same screen, and the tagged elements are marked again.
 * Fails (exit 1) on any browser console error, page error or HTTP 5xx, so the guide never shows a broken page.
 */
import { chromium } from 'playwright';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { drawMarks, clearMarks } from './annotate.mjs';
import { SHOTS } from './shots-en.mjs';

const root = new URL('../..', import.meta.url).pathname;
const base = process.env.BASE_URL ?? 'http://127.0.0.1:8000';
const out = process.env.OUT ?? join(root, 'docs/screenshots');
const dirs = { en: join(out, 'guide-en'), ur: join(out, 'guide-ur') };
for (const d of [dirs.en, dirs.ur]) mkdirSync(d, { recursive: true });
const legendFile = join(dirs.en, 'legends.json');
const legends = existsSync(legendFile) ? JSON.parse(readFileSync(legendFile, 'utf8')) : {};
const only = (process.env.ONLY ?? '').split(',').filter(Boolean);
const executablePath = [process.env.CHROME_PATH, '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome'].find((p) => p && existsSync(p));

const browser = await chromium.launch({ headless: true, executablePath, args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream', `--use-file-for-fake-video-capture=${join(root, 'scripts/guide/fixtures/sample-face.mjpeg')}`] });
const shared = {};
const signIns = new Map();
const issues = [];

/** One sign-in per user; the shots reuse its cookies. */
function signIn(user, opts) {
    if (!signIns.has(user)) {
        signIns.set(user, (async () => {
            const ctx = await browser.newContext(opts);
            const page = await ctx.newPage();
            await page.goto(`${base}/login`, { waitUntil: 'networkidle', timeout: 120000 });
            await page.fill('input[type=email]', user);
            await page.fill('input[type=password]', 'password');
            await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 60000 }), page.click('button[type=submit]')]);
            const state = await ctx.storageState();
            await ctx.close();
            return state;
        })());
    }
    return signIns.get(user);
}

async function contextFor(shot) {
    const vp = shot.mobile ? { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true } : { viewport: { width: shot.width ?? 1440, height: shot.height ?? 900 } };
    const opts = { deviceScaleFactor: shot.dpr ?? 2, locale: 'en-US', timezoneId: 'Asia/Karachi', ...vp, permissions: ['camera'], ignoreHTTPSErrors: true };
    const ctx = await browser.newContext(shot.user ? { ...opts, storageState: await signIn(shot.user, opts) } : opts);
    await ctx.addInitScript(() => performance.setResourceTimingBufferSize(5000));
    await ctx.addInitScript(() => window === top && (localStorage.getItem('ims.locale') ?? localStorage.setItem('ims.locale', 'en')));
    await ctx.route((u) => u.pathname === '/locale' && !u.search, (r) => r.fulfill({ status: 204 })); // the language of a shot is not saved on the user
    if (process.env.LARAVEL_STORAGE_PATH) await ctx.route('**/storage/**', (r) => r.fulfill({ path: join(process.env.LARAVEL_STORAGE_PATH, 'app/public', new URL(r.request().url()).pathname.replace('/storage/', '')) }));
    return ctx;
}

/** Switches the open page to Urdu through the app's own language store: dialogs, menus and typed text stay. */
const toUrdu = (page) => page.evaluate(async () => {
    if (window.imsSetLocale) return window.imsSetLocale('ur'); // a built copy of the app that exposes it
    const url = performance.getEntriesByType('resource').map((r) => r.name).find((n) => n.includes('/lib/i18n/index.ts')); // the very copy the page runs
    (await import(url)).setLocale('ur');
});

const calm = async (page, id) => {
    // a slow server: the next page or a sending button is still on its way
    await page.waitForFunction(() => !document.querySelector('#nprogress .bar, button .animate-spin'), null, { timeout: 30000 }).catch(() => issues.push(`${id}: still loading`));
    await page.mouse.move(1, 1); // no tooltip or hover colour
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(400);
    // the manual shows an example address, not the one of the test server
    await page.evaluate((host) => {
        const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        for (let n = walk.nextNode(); n; n = walk.nextNode()) if (n.nodeValue.includes(host)) n.nodeValue = n.nodeValue.replaceAll(`http://${host}`, 'https://ims.example.com').replaceAll(host, 'ims.example.com');
        for (const el of document.querySelectorAll('input, textarea')) if (el.placeholder.includes(host)) el.placeholder = el.placeholder.replace(`http://${host}`, 'https://ims.example.com');
    }, new URL(base).host);
};

/** Tags the element of every mark; returns the marks that were found, numbered. */
async function tagMarks(page, shot) {
    const marks = [];
    for (const m of shot.marks) {
        if (await tag(page, m, marks.length + 1)) marks.push({ n: marks.length + 1, at: m.at, see: !!m.see, label: m.label ?? '', t: m.t });
        else issues.push(`${shot.id}: mark "${m.label ?? '?'}" not found`);
    }
    return marks;
}

async function tag(page, m, n) {
    try {
        const loc = (typeof m.t === 'string' ? page.locator(m.t) : await m.t(page)).first();
        await loc.waitFor({ state: 'visible', timeout: 20000 });
        await loc.evaluate((el, n) => {
            // the title of a choice card: frame the whole card
            const c = el.closest('label, [role=radio]');
            const target = c && c !== el && c.querySelector('input, [role=radio]') && c.getBoundingClientRect().width < 700 ? c : el;
            target.setAttribute('data-guide-mark', `${target.getAttribute('data-guide-mark') ?? ''} ${n} `);
        }, n);
        return true;
    } catch {
        return false;
    }
}

const measure = (page, marks) => page.evaluate((marks) => marks.map((m) => {
    const el = document.querySelector(`[data-guide-mark~="${m.n}"]`);
    if (!el) return null;
    // a heading or label fills its row: frame its words, not the empty rest of the row
    const own = !el.children.length && el.textContent.trim() && el.closest('button, a, [role=tab]') !== el;
    const range = document.createRange();
    range.selectNodeContents(el);
    const words = own ? range.getBoundingClientRect() : null;
    const r = words && words.width > 4 ? words : el.getBoundingClientRect();
    const seen = document.elementFromPoint(Math.min(innerWidth - 1, Math.max(0, r.x + r.width / 2)), r.y + r.height / 2);
    // tall Urdu letters stand out of a low row: the frame goes around them
    const text = range.getBoundingClientRect();
    const low = r !== words && text.bottom > r.bottom && text.bottom < r.bottom + 14 ? text.bottom - r.bottom : 0;
    return { x: r.x, y: r.y, width: r.width, height: r.height + low, words: r === words, hidden: !seen || !(el.contains(seen) || seen.contains(el)) };
}), marks.map(({ n }) => ({ n })));

const MIRROR = { left: 'right', right: 'left', tl: 'tr', tr: 'tl', bl: 'br', br: 'bl' };

async function picture(page, shot, marks, lang) {
    let boxes = await measure(page, marks);
    // a part that is drawn anew in the other language loses its tags: find it again (such marks use a test id or a selector)
    for (const [i, b] of boxes.entries()) if (!b) await tag(page, marks[i], marks[i].n);
    if (boxes.includes(null)) boxes = await measure(page, marks);
    if (lang === 'ur') { // Urdu lines are taller: make room, or scroll, until every mark is on the picture
        const low = Math.max(0, ...boxes.filter(Boolean).map((b) => b.y + b.height + 130));
        const vp = page.viewportSize();
        if (low > vp.height && !shot.mobile) await page.setViewportSize({ width: vp.width, height: Math.min(2200, Math.ceil(low)) });
        if (boxes.some((b) => b?.hidden)) {
            await page.waitForTimeout(400);
            boxes = await measure(page, marks);
            for (const [i, b] of boxes.entries()) if (b?.hidden) await page.evaluate((n) => document.querySelector(`[data-guide-mark~="${n}"]`).scrollIntoView({ block: 'center', inline: 'nearest' }), marks[i].n);
        }
        await page.waitForTimeout(500);
        boxes = await measure(page, marks);
    }
    const found = [];
    boxes.forEach((b, i) => {
        if (!b) issues.push(`${shot.id} (${lang}): mark ${marks[i].n} "${marks[i].label}" is gone`);
        else {
            if (b.hidden) issues.push(`${shot.id} (${lang}): mark ${marks[i].n} "${marks[i].label}" is hidden`);
            const { n, at, see } = marks[i];
            if (b.words && lang === 'ur') { b.y += 2; b.height -= 3; } // Nastaliq lines are tall: the frame would touch the next line
            found.push({ n, see, at: lang === 'ur' ? (MIRROR[at] ?? at) : at, box: b, words: b.words });
        }
    });
    if (shot.cover) await page.screenshot({ path: join(dirs[lang], 'cover.png') });
    for (const w of await drawMarks(page, found)) console.log(`   ~ ${shot.id} (${lang}) mark ${w}`);
    await page.screenshot({ path: join(dirs[lang], `${shot.id}.png`) });
    await clearMarks(page);
}

/** Dialogs whose text comes from the server or was written when they opened: load the page again in Urdu and repeat the action. */
async function redoInUrdu(page, shot, marks) {
    const speak = (locale) => page.evaluate(async (locale) => {
        const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]);
        const r = await fetch('/locale?keep', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ locale }) });
        if (r.status >= 400) throw new Error(`locale ${r.status}`);
    }, locale);
    await speak('ur');
    await page.waitForTimeout(16000); // the server answers the same request again from memory for 15 seconds, still in English
    try {
        await page.goto(base + shot.path, { waitUntil: 'networkidle', timeout: 120000 });
        await toUrdu(page);
        await shot.act(page, shared);
        for (const m of marks) if (!(await tag(page, m, m.n))) issues.push(`${shot.id} (ur): mark "${m.label}" not found`);
    } finally {
        await speak('en');
        await page.waitForTimeout(16000); // and the next picture must not get the Urdu answer
    }
}

async function shoot(shot) {
    const ctx = await contextFor(shot);
    const page = await ctx.newPage();
    page.setDefaultTimeout(60000);
    page.on('console', (m) => m.type() === 'error' && issues.push(`${shot.id}: console ${m.text().slice(0, 200)}`));
    page.on('pageerror', (e) => issues.push(`${shot.id}: page error ${e.message}`));
    page.on('response', (r) => r.status() >= 500 && issues.push(`${shot.id}: HTTP ${r.status()} ${r.url()}`));
    try {
        await page.goto(base + (typeof shot.path === 'function' ? shot.path(shared) : shot.path), { waitUntil: 'networkidle', timeout: 120000 });
        if (shot.locale === 'ur') await toUrdu(page);
        if (shot.act) await shot.act(page, shared);
        await page.waitForTimeout(shot.wait ?? 500);
        await calm(page, shot.id);
        const marks = await tagMarks(page, shot);
        await picture(page, shot, marks, 'en');
        if (shot.redo) await redoInUrdu(page, shot, marks);
        else await toUrdu(page);
        await page.waitForTimeout(700);
        await calm(page, shot.id);
        if (shot.urdu) await shot.urdu(page);
        await picture(page, shot, marks, 'ur');
        legends[shot.id] = { title: shot.title ?? '', marks: marks.map(({ n, see, label }) => ({ n, see, label })), mobile: !!shot.mobile };
        console.log(`ok ${shot.id} (${marks.length} marks)`);
    } catch (e) {
        issues.push(`${shot.id}: ${e.message.split('\n')[0]}`);
        console.log(`FAIL ${shot.id}`);
        await page.screenshot({ path: join(out, `fail-${shot.id}.png`) }).catch(() => undefined);
    }
    await ctx.close();
}

// shots of one chapter build on each other (a link is made, then opened), so a chapter stays in one tab, in order
const wanted = SHOTS.filter((s) => !only.length || only.some((o) => s.id.startsWith(o)));
const chapters = Object.values(Object.groupBy(wanted.filter((s) => !s.redo), (s) => s.id[0])).sort((a, b) => b.length - a.length);
await Promise.all(Array.from({ length: Number(process.env.WORKERS ?? 3) }, async () => {
    for (let list = chapters.shift(); list; list = chapters.shift()) for (const s of list) await shoot(s);
}));
for (const s of wanted.filter((s) => s.redo)) await shoot(s); // alone: these change the language of the user for a moment

await browser.close();
const ids = new Set(SHOTS.map((s) => s.id));
writeFileSync(legendFile, JSON.stringify(Object.fromEntries(Object.entries(legends).filter(([id]) => ids.has(id)).sort()), null, 1) + '\n');
console.log(issues.length ? `\n${issues.length} issue(s):\n  ${issues.join('\n  ')}` : '\nall shots taken, browser console clean');
process.exitCode = issues.length ? 1 : 0;
