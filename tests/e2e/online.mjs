/**
 * Browser QA for the public campaign pages and the staff screens of the online module (real Chromium, offline).
 *   BASE_URL=http://127.0.0.1:8761 LINKS='{"MAIN.register":"…","MAIN.book":"…","MAIN.courses":"…","campaign":"…"}' node tests/e2e/online.mjs
 * Fails (exit 1) on any console error/warning, page error, hydration warning, failed or external request, HTTP >= 500 or horizontal overflow.
 * Screenshots: docs/screenshots/public/.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { audit, base, context, inertia, launch, login, root } from './lib.mjs';

const links = JSON.parse(process.env.LINKS ?? '{}');
const dir = join(root, 'docs/screenshots/public');
mkdirSync(dir, { recursive: true });
const problems = [];
const rand = () => String(Math.floor(1000000 + Math.random() * 8999999));

async function snap(page, name, full = true, top = true) {
    await page.waitForLoadState('networkidle');
    if (top) await page.evaluate(() => window.scrollTo(0, 0));
    await page.waitForTimeout(300);
    for (const a of await audit(page)) if (a.sev !== 'low') problems.push(`${name}: ${a.what}`);
    await page.screenshot({ path: join(dir, `${name}.png`), fullPage: full });
}

/** Answers the small sum when the form asks for it (after a few forms from the same connection). */
async function answerSum(page) {
    const label = page.getByLabel(/What is \d \+ \d|\d \+ \d/);
    if (await label.count()) {
        const text = (await page.locator('label', { hasText: /\d \+ \d/ }).first().textContent()) ?? '';
        const [a, b] = (text.match(/(\d) \+ (\d)/) ?? []).slice(1).map(Number);
        await label.first().fill(String(a + b));
    }
}

/** Submits and waits for the next page; on a validation error the form asks for the sum again (rate-limit challenge): answer and retry once. */
async function submit(page, button, url) {
    for (let attempt = 0; attempt < 2; attempt++) {
        await button.click();
        const ok = await page.waitForURL(url, { timeout: 8000 }).then(() => true, () => false);
        if (ok) return;
        await answerSum(page);
        await page.waitForTimeout(500);
    }
    const alerts = await page.locator('[role=alert], .text-danger').allTextContents();
    throw new Error(`submit did not go through: ${alerts.join(' | ')}`);
}

async function register(page, prefix, { coupon, ur } = {}) {
    await page.goto(`${base}/j/${coupon ? links.campaign : links['MAIN.register']}${ur ? '?lang=ur' : ''}`, { waitUntil: 'networkidle' });
    await snap(page, `${prefix}-register-empty`);
    const started = Date.now();
    if (coupon) await page.getByRole('radio').first().click(); // company-wide link: choose a branch
    await page.getByLabel(/Full name|پورا نام|نام/).first().fill('Ayesha Khan');
    await page.getByRole('radio', { name: /Female|خاتون|لڑکی/ }).first().click().catch(() => page.getByText(/^Female$/).click());
    await page.getByLabel(/Mobile number|موبائل/).first().pressSequentially(`0300${rand()}`);
    if (coupon) {
        await page.getByLabel(/Coupon code|کوپن/).fill('WELCOME2027');
        await page.getByRole('button', { name: /^Check$|چیک/ }).click();
        await page.waitForTimeout(800);
        await page.getByLabel(/Coupon code|کوپن/).evaluate((el) => el.scrollIntoView({ block: 'center' }));
        await snap(page, `${prefix}-register-coupon`, false, false);
    }
    await answerSum(page);
    await page.getByRole('checkbox').last().check();
    await page.waitForTimeout(Math.max(0, 3500 - (Date.now() - started)));
    await submit(page, page.getByRole('button', { name: /Send registration|بھیج/ }), /\/r\//);
    await snap(page, `${prefix}-status`);
    return page.url();
}

async function book(page, prefix) {
    await page.goto(`${base}/j/${links['MAIN.book']}`, { waitUntil: 'networkidle' });
    await snap(page, `${prefix}-book-empty`);
    const started = Date.now();
    await page.getByRole('radio', { name: /Counselling/i }).first().click();
    const day = page.locator('[data-date]:not([disabled])').nth(1);
    await day.click();
    await page.locator('[data-time]:not([disabled])').first().waitFor();
    await page.locator('[data-time]:not([disabled])').first().click();
    await page.getByLabel(/Full name|نام/).first().fill('Bilal Ahmed');
    await page.getByLabel(/Mobile number/).first().pressSequentially(`0311${rand()}`);
    await answerSum(page);
    await snap(page, `${prefix}-book-filled`);
    await page.waitForTimeout(Math.max(0, 3500 - (Date.now() - started)));
    await submit(page, page.getByRole('button', { name: /Book visit/ }), /\/a\//);
    await snap(page, `${prefix}-booking`);
    return page.url();
}

const browser = await launch();
try {
    // ---- phone: register, book, courses, status, booking, Urdu, unavailable
    const phone = await context(browser, 'phone');
    const p = await phone.newPage();
    const statusUrl = await register(p, 'phone');
    await book(p, 'phone');
    await p.goto(`${base}/j/${links['MAIN.courses']}`, { waitUntil: 'networkidle' });
    await snap(p, 'phone-courses');
    await p.goto(`${base}/j/${links['MAIN.register']}?lang=ur`, { waitUntil: 'networkidle' });
    await p.getByRole('button', { name: /اردو|Urdu/ }).first().click().catch(() => {});
    await snap(p, 'phone-register-urdu');
    await p.goto(`${base}/j/ZZZZZZZ`, { waitUntil: 'networkidle' }).catch(() => {});
    await snap(p, 'phone-unavailable', false);
    // the unavailable page is a deliberate 404: Chromium always logs that document status, nothing else may appear
    phone.issues = phone.issues.filter((i) => !(i.where.endsWith('/j/ZZZZZZZ') && /status of 404/.test(i.what)));

    // ---- tablet: campaign link (company-wide, coupon prefilled), status page
    const tablet = await context(browser, 'tablet');
    const t = await tablet.newPage();
    await register(t, 'tablet', { coupon: true });
    await t.goto(statusUrl, { waitUntil: 'networkidle' });
    await snap(t, 'tablet-status-other-device');

    // ---- staff: inbox, review, settings, links (laptop + phone)
    for (const kind of ['laptop', 'phone']) {
        const ctx = await context(browser, kind);
        const s = await ctx.newPage();
        await login(s, 'owner@demo.test');
        await s.goto(`${base}/online`, { waitUntil: 'networkidle' });
        await snap(s, `staff-${kind}-inbox`, false);
        await s.goto(`${base}/online?tab=bookings`, { waitUntil: 'networkidle' });
        await snap(s, `staff-${kind}-bookings`, false);
        await s.goto(`${base}/online`, { waitUntil: 'networkidle' });
        const first = s.getByText('Ayesha Khan', { exact: true }).first();
        if (await first.count()) {
            await first.click();
            await s.waitForURL(/\/online\/[0-9a-f-]{36}/);
            await snap(s, `staff-${kind}-review`);
        } else problems.push(`staff-${kind}: no registration row to open`);
        await s.goto(`${base}/online/settings`, { waitUntil: 'networkidle' });
        await snap(s, `staff-${kind}-settings`);
        await s.goto(`${base}/online/links`, { waitUntil: 'networkidle' });
        await snap(s, `staff-${kind}-links`, false);
        const page = await inertia(s);
        const id = page?.props?.links?.[0]?.id;
        for (const [path, type] of [[`/online/links/${id}/qr`, 'image/png'], [`/online/links/${id}/poster?format=pdf`, 'application/pdf'], [`/online/links/${id}/poster?format=png`, 'image/png']]) {
            const r = await s.request.get(`${base}${path}`);
            if (r.status() !== 200 || !(r.headers()['content-type'] ?? '').startsWith(type)) problems.push(`${path}: HTTP ${r.status()} ${r.headers()['content-type']}`);
            else if (kind === 'laptop' && path.endsWith('pdf')) writeFileSync(join(dir, 'poster-sample.pdf'), await r.body());
            else if (kind === 'laptop' && path.endsWith('png') && path.includes('poster')) writeFileSync(join(dir, 'poster-sample.png'), await r.body());
        }
        for (const i of ctx.issues) problems.push(`staff-${kind} [${i.sev}] ${i.what} @ ${i.where}`);
        await ctx.close();
    }

    for (const [name, ctx] of [['phone', phone], ['tablet', tablet]]) for (const i of ctx.issues) problems.push(`${name} [${i.sev}] ${i.what} @ ${i.where}`);
} finally {
    await browser.close();
}

if (problems.length) {
    console.log(`PROBLEMS (${problems.length}):\n- ${problems.join('\n- ')}`);
    process.exit(1);
}
console.log('online browser QA: clean (no console errors/warnings, failed requests or overflow)');
