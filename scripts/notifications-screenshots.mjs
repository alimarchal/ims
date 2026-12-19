#!/usr/bin/env node
/**
 * Visual + behavioural QA of notifications and feedback (docs/screenshots/notifications/). Self-contained, no database:
 * serves public/build with a static Inertia harness and a MOCK notifications API (feed, Server-Sent Events, preferences).
 *
 *   npm run build && npm run notifications:screenshots
 *
 * Asserts: every level plays its own earcon (a fake AudioContext records the oscillators), live SSE items raise a toast of the
 * right type, no remote requests, no console errors, no horizontal overflow.
 */
import { createServer } from 'node:http';
import { readFileSync, existsSync, mkdirSync } from 'node:fs';
import { extname, join } from 'node:path';
import { chromium } from 'playwright';

const root = new URL('..', import.meta.url).pathname;
const out = join(root, 'docs/screenshots/notifications');
mkdirSync(out, { recursive: true });
const MIME = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.woff': 'font/woff', '.json': 'application/json', '.svg': 'image/svg+xml' };

const ago = (min) => new Date(Date.now() - min * 60_000).toISOString();
const mk = (i, level, min, en, ur, body, bodyUr, icon, read = false) => ({ id: `00000000-0000-4000-8000-${String(i).padStart(12, '0')}`, level, title: { en, ur }, body: { en: body, ur: bodyUr }, url: '/students', icon, branch_id: null, read_at: read ? ago(min) : null, created_at: ago(min) });
let items = [
    mk(1, 'urgent', 4, 'Payment received', 'ادائیگی موصول ہوئی', 'Rs 12,500 from Ayesha Khan (receipt R-27-0042)', 'عائشہ خان سے Rs 12,500 (رسید R-27-0042)', 'payments'),
    mk(2, 'success', 38, 'New admission', 'نیا داخلہ', 'Bilal Ahmed was admitted to Web Development.', 'بلال احمد کا ویب ڈویلپمنٹ میں داخلہ ہو گیا۔', 'students'),
    mk(3, 'warning', 120, 'Overdue fees', 'واجب الادا فیس', '14 invoices are overdue, Rs 182,000 outstanding.', '۱۴ انوائس کی مدت گزر چکی ہے، Rs 182,000 باقی ہیں۔', 'invoices'),
    mk(4, 'error', 60 * 20, 'Messages failed to send', 'پیغامات نہیں بھیجے جا سکے', '3 messages failed in the last 24 hours. Open the outbox to retry.', 'پچھلے ۲۴ گھنٹوں میں ۳ پیغامات ناکام ہوئے۔', 'messages'),
    mk(5, 'info', 60 * 22, 'Fee revision applied', 'فیس میں ترمیم لاگو ہو گئی', '"January 2027 rates" is now in effect.', '"جنوری ۲۰۲۷ ریٹس" اب نافذ ہے۔', 'fees', true),
    mk(6, 'success', 60 * 30, 'Certificate issued', 'سرٹیفکیٹ جاری ہو گیا', 'A certificate was issued and is ready to print.', 'سرٹیفکیٹ جاری ہوا اور پرنٹ کے لیے تیار ہے۔', 'certificates', true),
];
const unread = () => items.filter((i) => !i.read_at).length;
const prefs = { sound_enabled: true, volume: 70, quiet_mode: false, reduced_motion: false, muted_levels: [] };
const streams = new Set();

function harness(component, props, url) {
    const manifest = JSON.parse(readFileSync(join(root, 'public/build/manifest.json'), 'utf8'));
    const entry = manifest['resources/js/app.tsx'];
    const css = [...(manifest['resources/css/app.css'] ? [manifest['resources/css/app.css'].file] : []), ...(entry.css ?? [])];
    const page = JSON.stringify({ component, props: { errors: {}, ...props }, url, version: '', clearHistory: false, encryptHistory: false });
    return `<!DOCTYPE html><html lang="en" dir="ltr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>IMS</title>
<script>(function(){try{var d=document.documentElement,t=localStorage.getItem('ims.theme')||'system';if(t==='dark')d.classList.add('dark');var l=localStorage.getItem('ims.locale');if(l==='ur'||l==='en'){d.lang=l;d.dir=l==='ur'?'rtl':'ltr';}}catch(e){}})();</script>
${css.map((c) => `<link rel="stylesheet" href="/build/${c}">`).join('')}<script type="module" src="/build/${entry.file}"></script></head>
<body><script data-page="app" type="application/json">${page.replace(/</g, '\\u003c')}</script><div id="app"></div></body></html>`;
}

const json = (res, body, status = 200) => {
    res.writeHead(status, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(body));
};

function serve() {
    return new Promise((resolve) => {
        const server = createServer((req, res) => {
            const url = new URL(req.url ?? '/', 'http://x');
            const path = decodeURIComponent(url.pathname);
            if (path.startsWith('/build/')) {
                const file = join(root, 'public', path);
                if (existsSync(file)) {
                    res.writeHead(200, { 'Content-Type': MIME[extname(file)] ?? 'application/octet-stream' });
                    return res.end(readFileSync(file));
                }
                res.writeHead(404);
                return res.end();
            }
            const wantsJson = (req.headers.accept ?? '').includes('application/json') && !req.headers['x-inertia'];
            if (path === '/notifications/stream') {
                res.writeHead(200, { 'Content-Type': 'text/event-stream', 'Cache-Control': 'no-cache' });
                res.write('retry: 3000\n\n');
                streams.add(res);
                req.on('close', () => streams.delete(res));
                return;
            }
            if (path === '/__push') {
                const level = url.searchParams.get('level');
                const n = mk(Math.floor(Math.random() * 1e6) + 100, level, 0, `Live ${level} alert`, 'براہِ راست الرٹ', `This ${level} notification arrived while the app was open.`, 'یہ اطلاع ایپ کھلی ہونے کے دوران آئی۔', level === 'urgent' ? 'payments' : null);
                items = [n, ...items];
                for (const s of streams) s.write(`event: notification\nid: ${n.created_at}\ndata: ${JSON.stringify(n)}\n\nevent: count\ndata: {"unread":${unread()}}\n\n`);
                return json(res, { ok: true });
            }
            if (path === '/notifications' && wantsJson) return json(res, { data: items, unread: unread(), meta: { current_page: 1, last_page: 1, per_page: 20, total: items.length, from: 1, to: items.length }, preferences: prefs });
            if (path === '/notifications/preferences' && req.method === 'PUT') {
                let b = '';
                req.on('data', (c) => (b += c));
                return req.on('end', () => { Object.assign(prefs, JSON.parse(b || '{}')); json(res, prefs); });
            }
            if (path === '/notifications/read-all') { items = items.map((i) => ({ ...i, read_at: i.read_at ?? ago(0) })); return json(res, { unread: 0 }); }
            const m = /^\/notifications\/([0-9a-f-]+)\/read$/.exec(path);
            if (m) { items = items.map((i) => (i.id === m[1] ? { ...i, read_at: i.read_at ?? ago(0) } : i)); return json(res, { unread: unread() }); }
            if (path === '/settings/notifications') return htmlOut(res, harness('Settings/Notifications', {}, path));
            if (path === '/notifications/settings') return htmlOut(res, harness('Notifications/Settings', { preferences: prefs }, path));
            const flash = url.searchParams.get('flash');
            const flashProps = flash === 'success' ? { success: 'Student admitted.' } : flash === 'error' ? { error: 'The receipt could not be saved. Please try again.' } : flash === 'rule' ? { rule: { reason: 'seat_unavailable', message: 'Room A is full in the 10:00 slot.' } } : flash === 'warning' ? { warning: 'Fees changed since this page was opened.' } : flash === 'info' ? { info: 'Draft restored from this morning.' } : {};
            return htmlOut(res, harness('Notifications/Index', { data: items, unread: unread(), meta: { current_page: 1, last_page: 1, per_page: 15, total: items.length, from: 1, to: items.length }, filters: { level: null, unread: false }, flash: { success: null, error: null, rule: null, warning: null, info: null, ...flashProps } }, '/notifications'));
        });
        server.listen(0, '127.0.0.1', () => resolve(server));
    });
}
function htmlOut(res, html) {
    res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
    res.end(html);
}

const server = await serve();
const base = `http://127.0.0.1:${server.address().port}`;
const exe = [process.env.CHROME_PATH, chromium.executablePath(), '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome', '/usr/bin/google-chrome'].find((p) => p && existsSync(p));
const browser = await chromium.launch({ executablePath: exe });
const problems = [];
const checks = [];
const check = (ok, what) => { checks.push(`${ok ? 'ok  ' : 'FAIL'} ${what}`); if (!ok) problems.push(what); };
const shot = (page, name, opts = {}) => page.screenshot({ path: join(out, `${name}.png`), ...opts });

// fake Web Audio: records the oscillator frequencies of every earcon
const FAKE_AUDIO = () => {
    window.__beeps = [];
    class Param { constructor() { this.value = 0; } setValueAtTime() {} exponentialRampToValueAtTime() {} }
    window.AudioContext = class {
        constructor() { this.state = 'running'; this.currentTime = 0; this.destination = {}; }
        resume() { return Promise.resolve(); }
        createGain() { return { gain: new Param(), connect() {} }; }
        createOscillator() { const o = { type: '', frequency: { value: 0 }, connect() {}, start() { window.__beeps.push({ f: Math.round(o.frequency.value), w: o.type }); }, stop() {} }; return o; }
    };
};

async function open(path, { width = 1440, mode = 'light' } = {}) {
    const ctx = await browser.newContext({ viewport: { width, height: width < 768 ? 800 : 900 }, deviceScaleFactor: width < 768 ? 2 : 1, colorScheme: mode === 'dark' ? 'dark' : 'light' });
    await ctx.addInitScript(([m]) => { localStorage.setItem('ims.theme', m === 'dark' ? 'dark' : 'light'); localStorage.setItem('ims.locale', m === 'ur' ? 'ur' : 'en'); }, [mode]);
    await ctx.addInitScript(FAKE_AUDIO);
    const page = await ctx.newPage();
    page.on('request', (r) => { const u = r.url(); if (!u.startsWith(base) && !u.startsWith('data:') && !u.startsWith('blob:')) problems.push(`remote request ${u}`); });
    page.on('console', (msg) => msg.type() === 'error' && problems.push(`console ${width}/${mode}: ${msg.text()}`));
    page.on('pageerror', (e) => problems.push(`pageerror ${width}/${mode}: ${e.message}`));
    await page.goto(`${base}${path}`, { waitUntil: 'networkidle' });
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(400);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    if (overflow > 1) problems.push(`horizontal overflow ${overflow}px at ${width}/${mode} ${path}`);
    return { ctx, page };
}

const SIGNATURE = { success: [523, 784], error: [155, 155], warning: [392, 415], info: [880], urgent: [1047, 1319, 1568] };
const beeps = (page) => page.evaluate(() => window.__beeps.map((b) => b.f));
const clearBeeps = (page) => page.evaluate(() => { window.__beeps.length = 0; });

// 1. desktop: bell, dropdown, filters, live toasts of every level with their sounds
{
    const { ctx, page } = await open('/notifications', { width: 1440 });
    await page.mouse.click(5, 5); // user gesture unlocks audio
    await shot(page, '01-page-1440');
    await shot(page, '02-bell-badge-1440', { clip: { x: 900, y: 0, width: 540, height: 70 } });
    await page.getByTestId('notification-bell').click();
    await page.waitForTimeout(300);
    await shot(page, '03-dropdown-1440');
    await page.getByRole('button', { name: /Filters/ }).first().click();
    await page.waitForTimeout(200);
    await shot(page, '04-dropdown-filters-1440');
    await page.keyboard.press('Escape');

    for (const level of ['success', 'error', 'warning', 'info', 'urgent']) {
        await page.waitForTimeout(500);
        await clearBeeps(page);
        await page.request.get(`${base}/__push?level=${level}`);
        await page.waitForSelector(`[data-testid="toast-${level === 'urgent' ? 'success' : level}"]`, { timeout: 5000 }).catch(() => problems.push(`no live toast for ${level}`));
        await page.waitForTimeout(300);
        const got = await beeps(page);
        check(JSON.stringify(got) === JSON.stringify(SIGNATURE[level]), `live ${level} plays its earcon ${JSON.stringify(SIGNATURE[level])} (got ${JSON.stringify(got)})`);
        await shot(page, `05-toast-${level}-1440`);
        await page.getByLabel('Dismiss').first().click().catch(() => undefined);
    }
    await ctx.close();
}

// 2. flash messages: success toast, error / rule modal, sounds
for (const kind of ['success', 'error', 'rule', 'warning', 'info']) {
    const { ctx, page } = await open(`/notifications?flash=${kind}`, { width: 1440 });
    await page.waitForTimeout(500);
    await shot(page, `06-flash-${kind}-1440`);
    await ctx.close();
}

// 3. phone and Urdu
for (const [width, mode] of [[390, 'light'], [390, 'ur'], [390, 'dark'], [768, 'light']]) {
    const { ctx, page } = await open('/notifications', { width, mode });
    await page.getByTestId('notification-bell').click();
    await page.waitForTimeout(300);
    await shot(page, `07-dropdown-${width}-${mode}`);
    await page.keyboard.press('Escape');
    await shot(page, `08-page-${width}-${mode}`);
    await ctx.close();
}

// 4. settings page with Test sound buttons; real clicks play each earcon
{
    const { ctx, page } = await open('/notifications/settings', { width: 1440 });
    await shot(page, '09-settings-1440');
    for (const level of ['success', 'error', 'warning', 'info', 'urgent']) {
        await clearBeeps(page);
        await page.getByTestId(`test-sound-${level}`).click();
        await page.waitForTimeout(200);
        const got = await beeps(page);
        check(JSON.stringify(got) === JSON.stringify(SIGNATURE[level]), `test button ${level} plays ${JSON.stringify(SIGNATURE[level])}`);
        await page.waitForTimeout(400);
    }
    // mute everything: live items stay silent, test buttons still play
    await page.getByRole('switch', { name: /Play sounds/ }).click();
    await page.waitForTimeout(300);
    await clearBeeps(page);
    await page.request.get(`${base}/__push?level=urgent`);
    await page.waitForTimeout(900);
    check((await beeps(page)).length === 0, 'muted: live urgent alert makes no sound');
    await page.getByTestId('test-sound-info').click();
    await page.waitForTimeout(200);
    check(JSON.stringify(await beeps(page)) === JSON.stringify(SIGNATURE.info), 'muted: Test sound still plays');
    check(prefs.sound_enabled === false, 'preference saved to the server');
    await shot(page, '10-settings-muted-1440');
    await ctx.close();
}
{
    prefs.sound_enabled = true;
    const { ctx, page } = await open('/settings/notifications', { width: 1440 });
    await shot(page, '12-my-settings-notifications-1440');
    await ctx.close();
}
for (const [width, mode] of [[390, 'light'], [390, 'ur']]) {
    prefs.sound_enabled = true;
    const { ctx, page } = await open('/notifications/settings', { width, mode });
    await shot(page, `11-settings-${width}-${mode}`, { fullPage: true });
    await ctx.close();
}

await browser.close();
server.close();
console.log(checks.join('\n'));
if (problems.length) {
    console.error(`\n${problems.length} problem(s):\n- ${problems.join('\n- ')}`);
    process.exit(1);
}
console.log(`\nOK. Screenshots in ${out}`);
process.exit(0);
