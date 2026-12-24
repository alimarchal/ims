/**
 * Shared helpers for the browser QA journeys (Playwright, headless Chromium, offline).
 *   BASE_URL=http://127.0.0.1:8742 node tests/e2e/crawl.mjs        (server: php artisan serve on a migrated + seeded demo DB)
 *   CHROME_PATH=/path/to/chrome overrides the browser binary.
 */
import { chromium } from 'playwright';
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

export const root = new URL('../..', import.meta.url).pathname;
export const base = process.env.BASE_URL ?? 'http://127.0.0.1:8742';
export const origin = new URL(base).origin;
export const shots = join(root, 'docs/screenshots/qa');
mkdirSync(shots, { recursive: true });

const candidates = [process.env.CHROME_PATH, '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome', '/usr/bin/google-chrome'].filter(Boolean);
export const executablePath = candidates.find((p) => existsSync(p));

export const VIEWPORTS = {
    desktop: { viewport: { width: 1440, height: 900 } },
    laptop: { viewport: { width: 1024, height: 768 }, hasTouch: true, isMobile: false },
    tablet: { viewport: { width: 768, height: 1024 }, hasTouch: true, isMobile: true },
    phone: { viewport: { width: 360, height: 740 }, hasTouch: true, isMobile: true, deviceScaleFactor: 1 },
};

export async function launch() {
    return chromium.launch({ headless: true, executablePath });
}

/** A context that records console errors, failed / external requests and HTTP >= 500 for the report. */
export async function context(browser, kind = 'desktop', extra = {}) {
    const ctx = await browser.newContext({ deviceScaleFactor: 1, locale: 'en-US', ...VIEWPORTS[kind], ...extra });
    ctx.issues = [];
    const add = (sev, what, where) => ctx.issues.push({ sev, what: String(what).slice(0, 300), where });
    ctx.on('page', (p) => watch(p, add));
    ctx.on('request', (r) => {
        const u = r.url();
        if (!u.startsWith(origin) && !u.startsWith('data:') && !u.startsWith('blob:')) add('high', `external request ${u}`, 'network');
    });
    ctx.on('requestfailed', (r) => {
        const f = r.failure()?.errorText ?? '';
        if (!/ERR_ABORTED|NS_BINDING_ABORTED/.test(f)) add('medium', `request failed ${r.method()} ${r.url()} ${f}`, 'network');
    });
    ctx.on('response', (r) => {
        if (r.status() >= 500) add('high', `HTTP ${r.status()} ${r.request().method()} ${r.url()}`, 'network');
    });
    return ctx;
}

function watch(page, add) {
    page.on('console', (m) => {
        const text = m.text();
        const hydration = /hydrat|did not match|server rendered HTML/i.test(text);
        if (m.type() === 'error') add(/Content Security Policy/i.test(text) || hydration ? 'high' : 'medium', `console: ${text}`, page.url());
        else if (m.type() === 'warning' || hydration) add(hydration ? 'high' : 'medium', `console warning: ${text}`, page.url());
    });
    page.on('pageerror', (e) => add('high', `page error: ${e.message}`, page.url()));
}

/**
 * Choose in a dropdown by `{ value }`, `{ label }` or `{ index }`. The kit's Select is a button (role=combobox, `data-value`)
 * that opens a searchable listbox in <body>; plain <select> elements (public pages) still work.
 */
export async function pick(field, choice) {
    if ((await field.evaluate((e) => e.tagName)) === 'SELECT') return field.selectOption(choice);
    const page = field.page();
    await field.click();
    const list = page.locator(`[id="${await field.getAttribute('aria-controls')}"]`);
    const option = choice.value !== undefined
        ? list.locator(`[role=option][data-value="${choice.value}"]`)
        : choice.label !== undefined
            ? list.getByRole('option', { name: choice.label, exact: true })
            : list.getByRole('option').nth(choice.index);
    await option.click();
}

/** The non-empty values a dropdown offers (kit Select or native). */
export async function optionValues(field) {
    if ((await field.evaluate((e) => e.tagName)) === 'SELECT') return field.locator('option').evaluateAll((o) => o.map((x) => x.value).filter(Boolean));
    const page = field.page();
    await field.click();
    const list = page.locator(`[id="${await field.getAttribute('aria-controls')}"]`);
    const values = await list.locator('[role=option]').evaluateAll((o) => o.map((x) => x.getAttribute('data-value')).filter(Boolean));
    await page.keyboard.press('Escape');
    return values;
}

export async function login(page, email, password = 'password') {
    await page.goto(`${base}/login`, { waitUntil: 'networkidle' });
    await page.fill('input[type=email]', email);
    await page.fill('input[type=password]', password);
    await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login'), { timeout: 20000 }), page.click('button[type=submit]')]);
    await page.waitForLoadState('networkidle');
}

export async function logout(page) {
    await page.evaluate(async () => {
        const token = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) ?? [])[1] ?? '');
        await fetch('/logout', { method: 'POST', headers: { 'X-XSRF-TOKEN': token, Accept: 'text/html' } });
    });
    await page.context().clearCookies();
}

/** Inertia page object of the current document. */
export async function inertia(page) {
    return page.evaluate(() => {
        if (window.history.state?.page) return window.history.state.page;
        const el = document.querySelector('script[data-page]') ?? document.getElementById('app');
        const raw = el?.tagName === 'SCRIPT' ? el.textContent : el?.dataset?.page;
        try {
            return JSON.parse(raw ?? 'null');
        } catch {
            return null;
        }
    });
}

/** Layout + accessibility quick check on the current page (no axe-core installed: roles, names, labels, overflow). */
export async function audit(page) {
    return page.evaluate(() => {
        const out = [];
        const doc = document.documentElement;
        if (doc.scrollWidth > window.innerWidth + 1) out.push({ sev: 'medium', what: `horizontal overflow ${doc.scrollWidth}px > ${window.innerWidth}px` });
        if (!doc.lang) out.push({ sev: 'low', what: 'html without lang' });
        if (!document.querySelector('main, [role=main]')) out.push({ sev: 'low', what: 'no <main> landmark' });
        const visible = (el) => !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length) && getComputedStyle(el).visibility !== 'hidden';
        const nameOf = (el) => (el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') && document.getElementById(el.getAttribute('aria-labelledby'))?.textContent || el.textContent || el.getAttribute('title') || '').trim();
        const unnamedButtons = [...document.querySelectorAll('button, [role=button], a[href]')].filter((b) => visible(b) && !nameOf(b) && !b.querySelector('img[alt]:not([alt=""])'));
        if (unnamedButtons.length) out.push({ sev: 'medium', what: `${unnamedButtons.length} button/link(s) without accessible name: ${unnamedButtons.slice(0, 3).map((b) => b.outerHTML.slice(0, 90)).join(' | ')}` });
        const fields = [...document.querySelectorAll('input:not([type=hidden]):not([type=submit]), select, textarea')].filter(visible);
        const unlabelled = fields.filter((f) => f.getAttribute('aria-hidden') !== 'true' && !(f.id && document.querySelector(`label[for="${CSS.escape(f.id)}"]`)) && !f.closest('label') && !f.getAttribute('aria-label') && !f.getAttribute('aria-labelledby') && !f.getAttribute('title'));
        if (unlabelled.length) out.push({ sev: 'medium', what: `${unlabelled.length} form field(s) without label: ${unlabelled.slice(0, 3).map((f) => f.outerHTML.slice(0, 90)).join(' | ')}` });
        const imgs = [...document.querySelectorAll('img')].filter((i) => visible(i) && !i.hasAttribute('alt'));
        if (imgs.length) out.push({ sev: 'low', what: `${imgs.length} image(s) without alt` });
        const small = [...document.querySelectorAll('button, a[href]:not(.sr-only), input, select')].filter((e) => visible(e) && !(e.tagName === 'A' && getComputedStyle(e).display !== 'flex' && e.closest('p, li, td, span')) && e.getBoundingClientRect().height > 0 && e.getBoundingClientRect().height < 24 && window.matchMedia('(pointer: coarse)').matches);
        if (small.length > 3) out.push({ sev: 'low', what: `${small.length} touch targets smaller than 24px` });
        return out;
    });
}

export async function shot(page, name, opts = {}) {
    await page.waitForTimeout(250);
    await page.screenshot({ path: join(shots, `${name}.png`), fullPage: false, ...opts });
}

export function save(name, data) {
    writeFileSync(join(root, 'storage/app', name), JSON.stringify(data, null, 2));
}

/** The gate: any recorded console error/warning, failed or external request, or HTTP 5xx fails the run (exit code 1). */
export function gate(issues, label) {
    if (!issues.length) {
        console.log(`${label}: browser console and network clean`);
        return;
    }
    console.log(`${label}: ${issues.length} console/network issue(s):`);
    for (const i of issues.slice(0, 40)) console.log(`   [${i.sev}] ${i.what} @ ${i.where}`);
    process.exitCode = 1;
}
