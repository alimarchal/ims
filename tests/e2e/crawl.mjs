/**
 * Every menu entry of every role, opened in the browser: console errors, CSP violations, external/failed requests, HTTP 5xx,
 * horizontal overflow and basic a11y. Writes storage/app/qa-crawl.json (read by docs/qa-report.md).
 */
import { audit, base, context, gate, inertia, launch, login, save } from './lib.mjs';

const ROLES = {
    owner: 'owner@demo.test', head_office_admin: 'hoadmin@demo.test', branch_manager: 'manager.main@demo.test',
    receptionist: 'reception.main@demo.test', accountant: 'accountant.main@demo.test', teacher: 'teacher1@demo.test',
    certificate_officer: 'cert@demo.test',
};
const kinds = (process.env.KINDS ?? 'desktop').split(',');
const browser = await launch();
const result = [];

for (const kind of kinds) {
    for (const [role, email] of Object.entries(ROLES)) {
        const ctx = await context(browser, kind);
        const page = await ctx.newPage();
        const pages = [];
        try {
            await login(page, email);
            const props = (await inertia(page))?.props ?? {};
            const hrefs = [...new Set((props.nav ?? []).flatMap((g) => g.items.map((i) => i.href)))];
            for (const href of hrefs) {
                const t0 = Date.now();
                const res = await page.goto(base + href, { waitUntil: 'networkidle' }).catch((e) => ({ status: () => `ERR ${e.message}` }));
                const status = res?.status?.() ?? '?';
                const comp = (await inertia(page))?.component ?? null;
                const findings = await audit(page);
                pages.push({ href, status, component: comp, ms: Date.now() - t0, findings });
            }
        } catch (e) {
            ctx.issues.push({ sev: 'high', what: `journey aborted: ${e.message}`, where: role });
        }
        result.push({ kind, role, pages, issues: ctx.issues });
        console.log(kind, role, pages.length, 'pages,', ctx.issues.length, 'issues,', pages.filter((p) => p.status !== 200).map((p) => `${p.href}=${p.status}`).join(' '));
        await ctx.close();
    }
}

save('qa-crawl.json', result);
const bad = result.flatMap((r) => r.pages.filter((p) => p.status !== 200).map((p) => ({ sev: 'high', what: `HTTP ${p.status}`, where: `${r.kind} ${r.role} ${p.href}` })));
gate([...bad, ...result.flatMap((r) => r.issues.map((i) => ({ ...i, where: `${r.kind} ${r.role} ${i.where}` })))], 'crawl');
await browser.close();
