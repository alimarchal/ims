/**
 * Scripted role journeys in a real browser (the CTO/CEO sign-off walk). Each step is recorded as pass/fail with a screenshot;
 * a failing step is a defect, the journey goes on where it can. Writes storage/app/qa-journeys.json.
 *   BASE_URL=http://127.0.0.1:8742 node tests/e2e/journeys.mjs [reception accountant manager owner teacher certificates tablet]
 */
import { join } from 'node:path';
import { audit, base, context, gate, inertia, launch, login, root, save, shot } from './lib.mjs';

const only = process.argv.slice(2);
const photo = join(root, 'tests/e2e/fixtures/photo.jpg');
const browser = await launch();
const report = [];
const state = {};

async function journey(name, kind, email, fn) {
    if (only.length && !only.includes(name)) return;
    const ctx = await context(browser, kind, kind === 'desktop' ? {} : { permissions: [] });
    const page = await ctx.newPage();
    page.setDefaultTimeout(15000);
    const steps = [];
    const step = async (label, f, { screenshot } = {}) => {
        const t0 = Date.now();
        try {
            const note = await f();
            steps.push({ label, ok: true, ms: Date.now() - t0, note: note ?? null });
            if (screenshot) await shot(page, screenshot);
        } catch (e) {
            steps.push({ label, ok: false, ms: Date.now() - t0, error: e.message.split('\n')[0].slice(0, 300) });
            await shot(page, `fail-${name}-${steps.length}`).catch(() => {});
        }
    };
    try {
        await login(page, email);
        await fn(page, step);
    } catch (e) {
        steps.push({ label: 'journey', ok: false, error: e.message.split('\n')[0] });
    }
    // a refusal the journey asserts (403/404 by URL) also logs the document's status in the console: expected, not a defect
    if (state.expectRefusals) ctx.issues = ctx.issues.filter((i) => !/status of 40[34] \(/.test(i.what));
    state.expectRefusals = false;
    report.push({ name, kind, email, steps, issues: ctx.issues, audit: await audit(page).catch(() => []) });
    console.log(`${name} [${kind}]: ${steps.filter((s) => s.ok).length}/${steps.length} steps ok, ${ctx.issues.length} issues`);
    for (const s of steps.filter((x) => !x.ok)) console.log('   FAIL', s.label, '-', s.error);
    await ctx.close();
}

const go = async (page, path) => {
    const res = await page.goto(base + path, { waitUntil: 'networkidle' });
    if (!res || res.status() >= 400) throw new Error(`${path} -> HTTP ${res?.status()}`);
    return res;
};
const component = async (page) => (await inertia(page))?.component;
const next = (page) => page.getByRole('button', { name: /^(Continue|Next)$/ }).last().click();
const modalText = async (page) => (await page.locator('[role=dialog], [role=alertdialog]').allInnerTexts()).join(' | ').slice(0, 200);

// ---------------------------------------------------------------- reception: admission -> enrolment -> fee -> receipt
await journey('reception', 'desktop', 'reception.main@demo.test', async (page, step) => {
    const stamp = Date.now().toString().slice(-6);
    state.studentName = `Qa${stamp}`;

    await step('dashboard opens', async () => component(page), { screenshot: '01-reception-dashboard' });
    await step('admission wizard opens', async () => {
        await go(page, '/students/create');
        await page.getByLabel('First name').fill(state.studentName);
        await page.getByLabel('Last name').fill('Tester');
        const gender = page.getByLabel('Gender');
        if (await gender.count()) {
            const tag = await gender.first().evaluate((e) => e.tagName);
            if (tag === 'SELECT') await gender.first().selectOption({ index: 1 });
            else await page.getByRole('radio').first().check({ force: true }).catch(() => page.getByText(/^Male$/).first().click());
        }
    }, { screenshot: '02-admission-person' });
    await step('step 1 -> contacts', async () => {
        await next(page);
        await page.getByLabel('Mobile number').first().fill('0300' + stamp + '1');
    }, { screenshot: '03-admission-contacts' });
    await step('contacts -> guardians -> photo', async () => {
        await next(page);
        await next(page);
        await page.getByRole('button', { name: 'Take photo' }).first().waitFor();
    });
    await step('camera unavailable: upload fallback', async () => {
        await page.getByRole('button', { name: 'Take photo' }).first().click();
        const chooser = page.waitForEvent('filechooser', { timeout: 5000 }).catch(() => null);
        await page.getByRole('button', { name: 'Upload instead' }).click();
        const fc = await chooser;
        if (fc) await fc.setFiles(photo);
        else await page.locator('input[type=file][accept="image/*"]').first().setInputFiles(photo);
        const use = page.getByRole('button', { name: 'Use photo' });
        if (await use.count()) await use.click();
        await page.locator('img[alt]').first().waitFor();
    }, { screenshot: '04-admission-photo-upload' });
    await step('review and save', async () => {
        await next(page);
        await page.getByRole('button', { name: 'Save & enrol' }).click();
        await page.waitForURL(/enrollments\/create/, { timeout: 20000 });
        await page.waitForLoadState('networkidle');
        state.afterAdmission = page.url();
        return page.url();
    }, { screenshot: '05-enrolment-start' });
    await step('enrolment wizard: programme, seat check, preview', async () => {
        if (!/enrollments\/create/.test(page.url())) throw new Error('admission did not continue to the enrolment wizard');
        await page.getByRole('radio').first().check({ force: true });
        await next(page);
        await page.waitForTimeout(800);
        const free = page.locator('button[aria-pressed]:not([disabled])');
        const n = await free.count();
        if (n) await free.first().click();
        else await page.getByLabel(/later|without a seat/i).check({ force: true }).catch(() => {});
        await page.waitForTimeout(600);
        return `${n} bookable seat buttons`;
    }, { screenshot: '06-enrolment-seats' });
    await step('enrolment: discounts -> preview -> payment -> finish', async () => {
        for (let i = 0; i < 3; i++) {
            const btn = page.getByRole('button', { name: /^(Continue|Next)$/ });
            if (!(await btn.count())) break;
            await btn.last().click();
            await page.waitForTimeout(600);
        }
        await shot(page, '07-enrolment-payment');
        const finish = page.getByRole('button', { name: /enrol|finish|save|confirm/i }).last();
        await finish.click();
        await page.waitForURL(/enrollments\/[0-9a-f-]{36}|payments\/|students\//, { timeout: 20000 });
        return page.url();
    }, { screenshot: '08-enrolment-done' });
    await step('collect fee screen', async () => {
        await go(page, '/payments/collect');
        return component(page);
    }, { screenshot: '09-collect' });
    await step('receipt PDF opens', async () => {
        await go(page, '/payments');
        const rows = (await inertia(page))?.props?.payments?.data ?? [];
        const mine = rows.find((r) => r.student?.name?.startsWith(state.studentName)) ?? rows[0];
        if (!mine) throw new Error('no payment rows on /payments');
        const r = await page.request.get(`${base}/payments/${mine.id}/pdf`);
        if (r.status() !== 200 || !(r.headers()['content-type'] ?? '').includes('pdf')) throw new Error(`receipt pdf ${r.status()} ${r.headers()['content-type']}`);
        state.paymentId = mine.id;
        state.studentId = mine.student?.id;
        return `${mine.number} ${mine.amount} -> ${(await r.body()).length} bytes`;
    });
});

/** POST/PUT with the browser session (cookies + XSRF), for steps where the UI only confirms what the API did. */
const api = async (page, method, path, data) => {
    const token = decodeURIComponent((await page.context().cookies()).find((c) => c.name === 'XSRF-TOKEN')?.value ?? '');
    return page.request.fetch(base + path, { method, data, headers: { 'X-XSRF-TOKEN': token, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
};

// ---------------------------------------------------------------- accountant: money out + reports
await journey('accountant', 'desktop', 'accountant.main@demo.test', async (page, step) => {
    await step('money out: rent voucher', async () => {
        await go(page, '/accounting/money-out/create');
        await page.getByRole('radio', { name: 'Rent' }).click();
        await page.getByLabel(/^Amount/).fill('12500');
        await page.getByLabel(/^Description/).fill('QA rent December');
        await shot(page, '10-accountant-money-out');
        await page.getByRole('button', { name: 'Save voucher' }).click();
        await page.waitForURL((u) => !u.pathname.endsWith('/create'), { timeout: 20000 });
        await page.waitForLoadState('networkidle');
        return `${page.url()} ${await component(page)}`;
    }, { screenshot: '11-accountant-voucher' });
    for (const report of ['trial-balance', 'income-statement', 'cash-book']) {
        await step(`report ${report}`, async () => {
            await go(page, `/accounting/reports/${report}`);
            const text = await page.locator('main').innerText();
            if (/server error|exception/i.test(text)) throw new Error('error text on report');
            if (report === 'income-statement' && !/Rent Expense\s+Rs [\d,]+/.test(text)) throw new Error('rent expense not on the income statement');
            return component(page);
        }, { screenshot: report === 'income-statement' ? '12-accountant-income-statement' : undefined });
    }
    await step('dashboard report export (csv)', async () => {
        const r = await page.request.get(`${base}/accounting/reports/trial-balance/export.csv`);
        if (r.status() !== 200) throw new Error(`export ${r.status()}`);
        return r.headers()['content-type'];
    });
});

// ---------------------------------------------------------------- branch manager: isolation by URL
await journey('manager', 'desktop', 'manager.gd@demo.test', async (page, step) => {
    const helper = await browser.newContext();
    const hp = await helper.newPage();
    await login(hp, 'manager.main@demo.test');
    await hp.goto(`${base}/students`, { waitUntil: 'networkidle' });
    const props = (await inertia(hp))?.props ?? {};
    const mainStudent = state.studentId ?? (props.students?.data ?? [])[0]?.uuid;
    await hp.goto(`${base}/payments`, { waitUntil: 'networkidle' });
    const mainPayment = state.paymentId ?? ((await inertia(hp))?.props?.payments?.data ?? [])[0]?.id;
    await helper.close();

    state.expectRefusals = true;
    await step('own branch dashboard', async () => component(page), { screenshot: '13-manager-gd-dashboard' });
    await step('branch switcher offers only own branch', async () => {
        const b = (await inertia(page))?.props?.branch;
        if (b?.accessible?.length !== 1 || b.can_view_all) throw new Error(`accessible ${JSON.stringify(b?.accessible?.map((x) => x.code))}`);
        return b.current.code;
    });
    if (!mainStudent) throw new Error('could not find a MAIN student id');
    for (const [label, path] of [
        ['MAIN student profile', `/students/${mainStudent}`],
        ['MAIN student edit', `/students/${mainStudent}/edit`],
        ['MAIN student admission form PDF', `/students/${mainStudent}/admission-form`],
        ['MAIN receipt', mainPayment ? `/payments/${mainPayment}` : null],
        ['MAIN receipt PDF', mainPayment ? `/payments/${mainPayment}/pdf` : null],
    ]) {
        if (!path) continue;
        await step(`refused: ${label}`, async () => {
            const res = await page.goto(base + path, { waitUntil: 'networkidle' }).catch((e) => ({ status: () => `nav ${e.message.slice(0, 40)}` }));
            const st = res.status();
            if (![403, 404].includes(st)) throw new Error(`${path} -> ${st} (expected 403/404)`);
            return String(st);
        }, { screenshot: label === 'MAIN student profile' ? '14-manager-isolation-404' : undefined });
    }
});

// ---------------------------------------------------------------- owner: fee revision wizard + roles matrix
await journey('owner', 'desktop', 'owner@demo.test', async (page, step) => {
    await step('fee revision: what changes (2500 -> 3000)', async () => {
        await go(page, '/fees/revisions/new');
        await page.getByLabel(/^All fees/).check({ force: true });
        await page.getByLabel(/^New amount/).fill('3000');
        await page.getByLabel(/^Only fees currently at/).fill('2500');
        await shot(page, '15-owner-fee-revision-what');
        await next(page);
        await page.waitForTimeout(500);
    });
    await step('fee revision: who is affected', async () => {
        const radios = page.getByRole('radio');
        const labels = await radios.evaluateAll((rs) => rs.map((r) => r.closest('label')?.innerText.split('\n')[0] ?? r.value));
        await page.getByText('Also invoices not yet issued').click();
        await shot(page, '16-owner-fee-revision-who');
        await next(page);
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(800);
        return labels.join(' / ').slice(0, 200);
    });
    await step('fee revision: preview lists changes', async () => {
        await page.getByText(/3,000|Rs\s*3000/).first().waitFor({ timeout: 30000 }).catch(() => {});
        const text = await page.locator('main').innerText();
        await shot(page, '17-owner-fee-revision-preview');
        if (!/3,000|3000/.test(text)) throw new Error('preview does not show the new amount');
        await next(page);
    });
    await step('fee revision: apply with reason', async () => {
        const reason = page.getByLabel(/reason/i).first();
        await reason.fill('QA: management decision 2500 -> 3000');
        await page.getByRole('button', { name: /apply|confirm|save/i }).last().click();
        const confirm = page.locator('[role=dialog], [role=alertdialog]').getByRole('button', { name: /apply|confirm|yes|continue/i });
        if (await confirm.count().catch(() => 0)) await confirm.first().click();
        await page.waitForURL(/fees\/revisions\/[0-9a-f-]{36}/, { timeout: 30000 });
        await page.waitForLoadState('networkidle');
        state.revision = page.url();
        return page.url();
    }, { screenshot: '18-owner-fee-revision-applied' });
    await step('fee revision: undo', async () => {
        if (!state.revision) throw new Error('no revision to undo');
        await page.getByRole('button', { name: /undo/i }).first().click();
        const dlg = page.locator('[role=dialog], [role=alertdialog]');
        await dlg.first().waitFor();
        await shot(page, '19-owner-fee-revision-undo-confirm');
        const reason = dlg.getByRole('textbox');
        if (await reason.count()) await reason.first().fill('QA undo');
        await dlg.getByRole('button', { name: /undo|confirm|yes/i }).last().click();
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(1000);
        const text = await page.locator('main').innerText();
        if (!/undone|reverted|undo/i.test(text)) throw new Error('no undone state on revision page');
        return (await modalText(page)) || 'undone';
    }, { screenshot: '20-owner-fee-revision-undone' });
    await step('roles matrix', async () => {
        await go(page, '/admin/roles');
        await page.getByRole('link', { name: /Receptionist/ }).or(page.getByRole('button', { name: /Receptionist/ })).first().click();
        await page.waitForURL(/admin\/roles\/receptionist/, { timeout: 20000 });
        await page.waitForLoadState('networkidle');
        await page.waitForTimeout(500);
        const boxes = await page.locator('input[type=checkbox], [role=switch], [role=checkbox]').count();
        if (boxes < 10) throw new Error(`only ${boxes} permission toggles`);
        return `${boxes} permission toggles`;
    }, { screenshot: '21-owner-roles-matrix' });
});

// ---------------------------------------------------------------- teacher: marks + attendance
await journey('teacher', 'desktop', 'teacher1@demo.test', async (page, step) => {
    await step('marks list', async () => {
        await go(page, '/marks');
        const items = (await inertia(page))?.props?.items?.data ?? [];
        state.markItem = items.find((i) => !i.locked) ?? items[0];
        if (!state.markItem) throw new Error('no course items for the teacher');
        return `${items.length} rows`;
    }, { screenshot: '22-teacher-marks' });
    await step('marks sheet: enter and save', async () => {
        await page.getByText(state.markItem.student, { exact: true }).first().click();
        const dlg = page.locator('[role=dialog]');
        await dlg.first().waitFor();
        await page.waitForTimeout(800);
        const inputs = dlg.locator('input[inputmode], input[type=number], input[type=text]');
        const n = await inputs.count();
        if (!n) throw new Error('no mark inputs');
        await inputs.first().fill('35');
        await shot(page, '23-teacher-marks-sheet');
        await dlg.getByRole('button', { name: /save/i }).click();
        await page.waitForTimeout(1500);
        return `${n} inputs; ${(await page.locator('[role=status], [data-sonner-toast], [role=alert]').allInnerTexts()).join(' ').slice(0, 120)}`;
    });
    await step('attendance: pick room/slot and mark', async () => {
        await go(page, '/attendance');
        const room = page.getByLabel('Room');
        const opts = await room.locator('option').evaluateAll((o) => o.map((x) => x.value).filter(Boolean));
        if (!opts.length) return 'teacher has no rooms today';
        await room.selectOption(opts[0]);
        await page.waitForLoadState('networkidle');
        const slot = page.getByLabel('Time slot');
        const sl = await slot.locator('option').evaluateAll((o) => o.map((x) => x.value).filter(Boolean));
        if (sl.length) { await slot.selectOption(sl[0]); await page.waitForLoadState('networkidle'); }
        const groups = page.locator('[role=group][aria-label]');
        const g = await groups.count();
        if (g) await groups.first().getByRole('button').first().click();
        await page.waitForTimeout(800);
        return `${g} students listed`;
    }, { screenshot: '24-teacher-attendance' });
});

// ---------------------------------------------------------------- certificate officer: issue + public verify
await journey('certificates', 'desktop', 'cert@demo.test', async (page, step) => {
    await step('eligible list -> issue wizard', async () => {
        await go(page, '/certificates/eligible');
        const rows = (await inertia(page))?.props?.rows?.data ?? [];
        const ready = rows.find((r) => r.ready);
        if (!ready) throw new Error('no ready enrolment');
        state.certStudent = ready.student;
        await go(page, `/certificates/issue?enrollments[]=${ready.id}`);
        return ready.student;
    }, { screenshot: '25-cert-wizard' });
    await step('wizard -> issue', async () => {
        for (let i = 0; i < 3; i++) { await next(page); await page.waitForTimeout(700); }
        await shot(page, '26-cert-preview');
        await page.getByRole('button', { name: /^Issue/ }).last().click();
        await page.getByText(/certificate\(s\) issued/).waitFor({ timeout: 30000 });
        return modalText(page);
    }, { screenshot: '27-cert-issued' });
    await step('register shows the code', async () => {
        await go(page, '/certificates');
        const rows = (await inertia(page))?.props?.issues?.data ?? [];
        const c = rows.find((r) => r.holder === state.certStudent && !r.revoked_at) ?? rows[0];
        state.certCode = c?.code;
        if (!state.certCode) throw new Error('no code in register props');
        return state.certCode;
    });
    await step('public verify page (guest, phone)', async () => {
        const guest = await context(browser, 'phone');
        const gp = await guest.newPage();
        const res = await gp.goto(`${base}/c/${state.certCode}`, { waitUntil: 'networkidle' });
        const text = await gp.locator('body').innerText();
        await shot(gp, '28-public-verify-phone');
        const ext = guest.issues.filter((i) => /external/.test(i.what));
        await guest.close();
        if (res.status() !== 200) throw new Error(`verify ${res.status()}`);
        if (!text.includes(state.certStudent.split(' ')[0])) throw new Error('student name not on verify page');
        if (ext.length) throw new Error(ext[0].what);
        return 'valid';
    });
    await step('public verify: unknown code', async () => {
        const r = await page.request.get(`${base}/c/ZZZZ-NOPE-0000`);
        return String(r.status());
    });
});

// ---------------------------------------------------------------- tablet / phone: key screens with touch
for (const kind of ['tablet', 'laptop', 'phone']) {
    await journey(`viewport-${kind}`, kind, 'reception.main@demo.test', async (page, step) => {
        for (const [label, path] of [['dashboard', '/'], ['students', '/students'], ['admission', '/students/create'], ['collect', '/payments/collect'], ['invoices', '/invoices']]) {
            await step(`${label} fits`, async () => {
                await go(page, path);
                const issues = await audit(page);
                const overflow = issues.find((i) => /overflow/.test(i.what));
                if (overflow) throw new Error(overflow.what);
                return issues.map((i) => i.what.slice(0, 60)).join('; ') || 'clean';
            }, { screenshot: ['dashboard', 'admission', 'collect'].includes(label) ? `3${['tablet', 'laptop', 'phone'].indexOf(kind)}-${kind}-${label}` : undefined });
        }
        await step('navigation menu opens by touch', async () => {
            await go(page, '/');
            if (!(await page.getByRole('link', { name: 'Dashboard' }).first().isVisible())) {
                const toggle = page.getByRole('button', { name: /menu|sidebar|navigation/i }).first();
                await toggle.tap().catch(() => toggle.click());
            }
            await page.waitForTimeout(500);
            const link = page.getByRole('link', { name: 'Dashboard' }).first();
            if (!(await link.isVisible())) throw new Error('navigation not visible after opening the menu');
            const group = page.getByRole('button', { name: /^Students$/i }).first();
            if (await group.count()) await group.tap().catch(() => group.click());
            await page.waitForTimeout(300);
            if (!(await page.getByRole('link', { name: 'New admission' }).first().isVisible())) throw new Error('Students group does not expand by touch');
            return 'ok';
        }, { screenshot: kind === 'phone' ? '39-phone-menu' : undefined });
    });
}

await browser.close();
save('qa-journeys.json', report);
const failed = report.flatMap((j) => j.steps.filter((x) => !x.ok).map((x) => ({ sev: 'high', what: `step failed: ${j.name} / ${x.label}: ${x.error}`, where: j.kind })));
gate([...failed, ...report.flatMap((j) => j.issues)], 'journeys');
