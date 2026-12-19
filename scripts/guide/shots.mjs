/**
 * The annotated shots. Each mark is a locator function (or a CSS selector); its number in the picture is its position
 * in the list (1, 2, 3 ...), and the Urdu guide explains each number. Optional second element of a mark: where the
 * circle goes ('left', 'right', 'top', 'bottom', 'tl', 'tr', 'bl', 'br').
 * Shot options: user (login e-mail or null), path (string or fn(shared)), act(page, shared), width, height, mobile,
 * full (whole page), locale ('ur').
 * Some shots save data on purpose (a public registration, a visit, reminders, an enrolment, certificates), so the
 * screens after them are not empty: run the script on a throw-away demo database only.
 */
const OWNER = 'owner@demo.test';
const RECEPTION = 'reception.main@demo.test';
const ACCOUNTANT = 'accountant.main@demo.test';
const TEACHER = 'teacher1@demo.test';

const CLICKABLE = 'button:visible, [role=tab]:visible, [role=radio]:visible, [role=switch]:visible, label:visible';
/** A button by its text in the page body (or an open dialog), else by its accessible name anywhere (top-bar icons). */
const B = (name) => async (p) => {
    const inBody = p.locator('main, [role=dialog]').locator(CLICKABLE).filter({ hasText: name });
    return (await inBody.count()) ? inBody : p.getByRole('button', { name });
};
/** A link inside the page body (not the sidebar). */
const L = (name) => (p) => p.locator('main a:visible').filter({ hasText: name });
const NAVL = (name) => (p) => p.locator('aside a:visible, nav a:visible').filter({ hasText: name });
const T = (text, exact = false) => (p) => p.locator('main, [role=dialog]').getByText(text, { exact });
const F = (label) => (p) => p.getByLabel(label, { exact: false });
const PH = (re) => (p) => p.getByPlaceholder(re);

const openRow = (text) => async (p) => {
    const row = text ? p.locator('main').getByText(text).first() : p.locator('main tbody tr').first().locator('td').nth(1);
    await row.click();
    await p.waitForLoadState('networkidle');
    await p.waitForTimeout(600);
};

async function pickStudent(p, query = 'a', nth = 0) {
    const box = p.getByPlaceholder(/Name, admission no/i).first();
    await box.click();
    await box.pressSequentially(query, { delay: 60 });
    await p.waitForTimeout(1300);
    await p.getByRole('option').nth(nth).click();
    await p.waitForTimeout(800);
}

async function next(p) {
    await p.getByRole('button', { name: /^(Continue|Next)/ }).last().click();
    await p.waitForTimeout(1300);
}

/** Enrolment wizard up to the given step (1..5). */
async function enrolTo(p, step) {
    await pickStudent(p, 'Saad N');
    await p.getByText('Certificate in Information Technology').first().click();
    if (step === 1) return;
    await next(p);
    await p.getByRole('button', { name: /Computer Lab 1 10:00/ }).click();
    await p.waitForTimeout(700);
    if (step === 2) return;
    await next(p);
    if (step === 3) return;
    await next(p);
    await p.waitForTimeout(800);
    if (step === 4) return;
    await next(p);
}

async function mobile(p) {
    const m = p.getByPlaceholder('0300-1234567').first();
    await m.click();
    await m.pressSequentially('03001234567', { delay: 20 });
    await p.waitForTimeout(400);
}

async function admissionPerson(p) {
    await p.getByLabel('First name').fill('Ayesha');
    await p.getByLabel('Last name').fill('Rehman');
    await p.locator('main button:visible').filter({ hasText: /^Female$/ }).first().click();
    const cnic = p.getByLabel(/CNIC/).first();
    await cnic.click();
    await cnic.pressSequentially('8210112345671', { delay: 20 });
}

async function type(p, label, value) {
    const f = p.getByLabel(label).first();
    await f.click();
    await f.pressSequentially(value, { delay: 15 });
}

async function remindDialog(p) {
    await p.getByText('Select all on this page').click();
    await p.waitForTimeout(400);
    await p.getByRole('button', { name: /Remind selected|Remind \d/ }).first().click();
    await p.waitForTimeout(1000);
    await p.getByRole('dialog').getByText(/^WhatsApp/).first().click();
    await p.waitForTimeout(400);
}

async function certWizard(p, step) {
    const boxes = p.locator('main tbody input[type=checkbox]');
    for (const i of [0, 1, 2]) await boxes.nth(i).check();
    await p.getByRole('button', { name: 'Issue certificates' }).click();
    await p.waitForLoadState('networkidle');
    await p.waitForTimeout(1200);
    for (let s = 1; s < step; s++) await next(p);
    await p.waitForTimeout(1500);
}

// first visit slot that still has room (earlier runs fill 11:00 on the same Monday)
const FREE_SLOT = /^\d+:\d\d [AP]M\s*\d+ left/;

async function bookVisit(p) {
    await p.locator('main button:visible').filter({ hasText: /^Counselling/ }).click();
    await p.locator('main button:visible').filter({ hasText: /^Mon\d+/ }).first().click();
    await p.waitForTimeout(900);
    await p.locator('main button:visible').filter({ hasText: FREE_SLOT }).first().click();
    await type(p, /Full name/, 'Sana Iqbal');
    // a new number each run: one number may hold only one upcoming visit
    await type(p, /Mobile number/, `0321${String(Math.floor(Math.random() * 1e7)).padStart(7, '0')}`);
}

/** Submits a public form; after a few forms from one connection the page asks a small sum (anti-spam), so answer it (each reload brings a new sum and token). */
async function sendPublicForm(p) {
    const send = () => p.locator('main button[type=submit]').click();
    await p.waitForTimeout(3500); // the form refuses answers faster than 3 seconds
    await send();
    await p.waitForLoadState('networkidle');
    await p.waitForTimeout(1500);
    const q = p.getByText(/quick check: what is \d+ \+ \d+/i);
    for (let i = 0; i < 3 && (await q.count()); i++) {
        const [, a, b] = (await q.first().innerText()).match(/(\d+) \+ (\d+)/);
        await p.getByLabel(/quick check/i).fill(String(Number(a) + Number(b)));
        await p.waitForTimeout(3500);
        await send();
        await p.waitForLoadState('networkidle');
        await p.waitForTimeout(1500);
    }
}

async function register(p) {
    await type(p, /Full name/, 'Hamza Ali');
    await p.locator('main button:visible').filter({ hasText: /^Male$/ }).click();
    await type(p, /Mobile number/, '03451234567');
    await p.getByLabel(/Send me updates/).check();
}

/** Helpers for other shot lists (the English guide reuses the same pages and actions). */
export { B, L, NAVL, T, F, PH, OWNER, RECEPTION, ACCOUNTANT, TEACHER };

export const SHOTS = [
    // ---- first steps
    { id: '01-login', user: null, path: '/login', marks: ['input[type=email]', 'input[type=password]', 'button[type=submit]', [B('Language'), 'bl']] },
    {
        id: '02-dashboard-owner', user: OWNER, path: '/dashboard',
        marks: [['aside button[aria-haspopup], aside header button', 'right'], [B('Search'), 'bottom'], [B('Language'), 'bottom'], [B('Notifications'), 'bl'], [PH(/Find a student/i), 'bottom'], ['aside nav', 'right']],
    },
    { id: '03-dashboard-reception', user: RECEPTION, path: '/dashboard', marks: [] },
    { id: '04-dashboard-teacher', user: TEACHER, path: '/dashboard', marks: [] },
    { id: '05-dashboard-urdu', user: OWNER, path: '/dashboard', locale: 'ur', marks: [] },
    { id: '06-phone-dashboard', user: RECEPTION, path: '/dashboard', mobile: true, marks: [] },

    // ---- administration (owner / head office)
    { id: '10-branches', user: OWNER, path: '/admin/branches', marks: [L('New branch'), L(/Main Campus/), NAVL(/^Branches$/)] },
    { id: '11-users-new', user: OWNER, path: '/admin/users/create', height: 1150, marks: [F(/^Name/), F(/^Language/), T(/^Roles$/), B('Create')] },
    { id: '12-roles', user: OWNER, path: '/admin/roles', marks: [B('New role'), L(/^Receptionist/)] },
    { id: '13-role-matrix', user: OWNER, path: '/admin/roles/receptionist', marks: [PH(/Search permissions/), T(/Only granted/), [T('Select all'), 'top'], B('Make a copy')] },
    { id: '14-settings', user: OWNER, path: '/admin/settings', marks: [F(/Applies to/), T(/Weekly off days/), F(/Fiscal year/), B('Save')] },
    { id: '15-setup-checklist', user: OWNER, path: '/academics', height: 1080, marks: [L(/Branches/), L(/Courses/), L(/Fee rates/), L(/Calendar/)] },
    { id: '16-company', user: OWNER, path: '/admin/company', marks: [F(/^Name/), F(/Short name/), F(/^Phone/)] },
    { id: '17-audit', user: OWNER, path: '/admin/audit', marks: [] },

    // ---- academics and fees
    { id: '20-courses', user: OWNER, path: '/academics/courses', marks: [B(/New course/), B('Filters')] },
    {
        id: '21-program', user: OWNER, path: '/academics/programs',
        act: async (p) => { await openRow('Certificate in Information Technology')(p); await p.getByRole('button', { name: /Edit programme/ }).click(); await p.waitForTimeout(900); },
        marks: [F(/How the courses run/)],
    },
    { id: '22-rooms', user: OWNER, path: '/academics/rooms', marks: [B('New room'), B('Room rules'), B(/Time slots/)] },
    { id: '23-calendar', user: OWNER, path: '/calendar', marks: [B(/Load Pakistan/), B('Add holiday'), B('Weekly off days')] },
    { id: '24-fee-rates', user: OWNER, path: '/fees/rates', marks: [B('Revise fees'), B('New rate'), B('Change price')] },
    { id: '25-fee-revision', user: OWNER, path: '/fees/revisions/new', marks: [B(/What changes/), B(/New amount/), B(/Percent change/), B(/^Continue/)] },
    { id: '26-discounts', user: OWNER, path: '/fees/discounts', marks: [B('New discount'), T(/WELCOME2027/)] },
    { id: '27-pace-plans', user: OWNER, path: '/academics/pace-plans', marks: [] },

    // ---- admission and enrolment (reception)
    { id: '30-students', user: RECEPTION, path: '/students', marks: [[L('New admission'), 'left'], [PH(/Name, mobile/i), 'bottom'], B('Filters'), [B('Export'), 'bottom'], [B('Print'), 'br']] },
    { id: '31-admission-person', user: RECEPTION, path: '/students/create', act: admissionPerson, marks: [B(/Name and background/), F('First name'), B(/^Female$/), F(/CNIC/), B(/^Continue/)] },
    {
        id: '32-admission-contacts', user: RECEPTION, path: '/students/create',
        act: async (p) => { await admissionPerson(p); await next(p); await mobile(p); },
        marks: [B(/Mobiles and e-mail/), PH('0300-1234567'), B(/^WhatsApp$/), B('Add mobile'), B(/^Continue/)],
    },
    {
        id: '33-admission-photo', user: RECEPTION, path: '/students/create',
        act: async (p) => {
            await admissionPerson(p);
            await next(p);
            await mobile(p);
            await next(p);
            await next(p);
            await p.getByRole('button', { name: 'Take photo' }).first().click();
            await p.waitForTimeout(2500);
        },
        marks: [['[role=dialog] video', 'left'], B('Capture'), B('Upload instead'), B('Switch camera')],
    },
    { id: '34-student-profile', user: RECEPTION, path: '/students', act: openRow(), marks: [B(/^More/), [B(/^Enrolments/), 'bottom'], [B(/^Documents/), 'bottom'], L(/^Enrol$/)] },
    { id: '35-id-cards', user: OWNER, path: '/students/cards/settings', marks: [L('Sample card'), F(/^Design/), F(/^Orientation/)] },

    { id: '40-enrol-program', user: RECEPTION, path: '/enrollments/create', act: (p) => enrolTo(p, 1), marks: [T(/MAIN-26-00151 ·/), T('Certificate in Information Technology'), B(/^Continue/)] },
    { id: '41-enrol-seat', user: RECEPTION, path: '/enrollments/create', act: (p) => enrolTo(p, 2), height: 1000, marks: [T(/Regular \(1 hour/), F(/Joining/), (p) => p.getByRole('button', { name: /Computer Lab 1 10:00/ }), T(/Assign seat later/i)] },
    { id: '42-enrol-discounts', user: RECEPTION, path: '/enrollments/create', act: (p) => enrolTo(p, 3), marks: [T(/Flat Rs 500/), PH(/XXXX/), T(/^Price lock$/), T(/Extra fees/)] },
    { id: '43-enrol-schedule', user: RECEPTION, path: '/enrollments/create', act: (p) => enrolTo(p, 4), height: 1000, marks: [[T('Course schedule'), 'left'], [T('Fee schedule'), 'left']] },
    { id: '44-enrol-payment', user: RECEPTION, path: '/enrollments/create', act: (p) => enrolTo(p, 5), marks: [T(/^First fee$/), T(/^Other amount$/), T(/^Method$/), B(/Confirm enrolment/)] },
    {
        id: '45-enrol-done', user: RECEPTION, path: '/enrollments/create', height: 1000,
        act: async (p) => {
            await pickStudent(p, 'Sa', Math.floor(Math.random() * 10));
            await p.getByText('Canva Design (1 month)').first().click();
            await next(p);
            await p.getByRole('button', { name: /Computer Lab 1 10:00/ }).click();
            await next(p);
            await next(p);
            await p.waitForTimeout(1000);
            await next(p);
            await p.getByRole('button', { name: /Confirm enrolment/ }).click();
            await p.waitForLoadState('networkidle');
            await p.waitForTimeout(2500);
        },
        marks: [[B(/Receipt 80 mm/), 'right'], [B(/Receipt A4/), 'right'], [(p) => p.getByRole('dialog').getByRole('button', { name: /Print schedule/ }), 'right']],
    },
    { id: '46-enrolment-show', user: RECEPTION, path: '/enrollments', act: openRow(), height: 1000, marks: [B(/Print schedule/), L(/Statement/)] },

    // ---- fees and cash
    {
        id: '50-collect', user: RECEPTION, path: '/collections',
        act: async (p) => {
            await p.goto(await p.locator('main a:visible').filter({ hasText: /^Collect$/ }).first().evaluate((a) => a.href), { waitUntil: 'networkidle' });
            await p.waitForTimeout(800);
            const amount = p.getByLabel(/^Amount/).first();
            await amount.click();
            await amount.pressSequentially('2000', { delay: 30 });
            await p.waitForTimeout(500);
        },
        marks: [['main input[role=combobox]', 'bottom'], [T(/What is due/), 'left'], [B('Oldest first'), 'top'], [F(/^Amount/), 'left'], [F(/^Method/), 'left'], [B('Receive payment'), 'bottom']],
    },
    { id: '51-today-desk', user: RECEPTION, path: '/collections', height: 1000, marks: [B(/^Teacher$/), B(/^Overdue$/), L(/^Call$/), L(/^WhatsApp$/), B(/^Remind$/), B('Will pay on'), L(/^Collect$/), B('Collection sheet')] },
    { id: '52-fee-day', user: OWNER, path: '/reporting/fee-day', marks: [B('Previous day'), B(/^Due$/), B(/All hours/), B('Print all'), B('Send to students')] },
    { id: '53-invoices', user: ACCOUNTANT, path: '/invoices', marks: [B('Filters')] },
    { id: '54-receipt', user: ACCOUNTANT, path: '/payments', act: openRow(), marks: [B(/Print/), B(/Send/), B(/Void/)] },
    { id: '55-daybook', user: ACCOUNTANT, path: '/cashbook', marks: [B(/Close the day/)] },
    { id: '56-defaulters', user: RECEPTION, path: '/billing/defaulters', marks: [B('Filters'), [B('More actions'), 'left'], B('Export')] },
    { id: '57-promotions', user: OWNER, path: '/promotions', marks: [L('New offer'), L('Send offer'), L('Performance report')] },
    { id: '58-remind-dialog', user: RECEPTION, path: '/collections', act: remindDialog, marks: [(p) => p.getByRole('dialog').getByText(/^WhatsApp/).first(), (p) => p.getByRole('dialog').getByRole('button', { name: /^Send to/ })] },
    {
        id: '59-remind-sent', user: RECEPTION, path: '/collections',
        act: async (p) => { await remindDialog(p); await p.getByRole('dialog').getByRole('button', { name: /^Send to/ }).click(); await p.waitForTimeout(1800); },
        marks: [],
    },

    // ---- reports
    { id: '60-matrix-teachers', user: OWNER, path: '/reporting/matrix', width: 1600, marks: [[(p) => p.locator('main button:visible').filter({ hasText: /^Teacher capacity$/ }).first().locator('..'), 'bottom'], [B('Previous day'), 'bottom'], [B('Filters'), 'bottom'], B('Print'), L('CSV')] },
    { id: '61-matrix-capacity', user: OWNER, path: '/reporting/matrix', width: 1600, act: async (p) => { await p.locator('main button:visible, main [role=tab]:visible').filter({ hasText: 'Teacher capacity' }).first().click(); await p.waitForTimeout(1200); }, marks: [] },
    { id: '62-matrix-rooms', user: OWNER, path: '/reporting/matrix', width: 1600, act: async (p) => { await p.locator('main button:visible, main [role=tab]:visible').filter({ hasText: 'Classes & labs' }).first().click(); await p.waitForTimeout(1200); }, marks: [] },
    { id: '63-reports', user: OWNER, path: '/reports', marks: [] },
    { id: '64-business', user: OWNER, path: '/reporting/business', marks: [B('This month'), B(/Financial year/), B('Print')] },
    { id: '65-builder', user: OWNER, path: '/reporting/builder/new', height: 1000, marks: [[T(/What to report on/), 'left'], [B('List of rows'), 'left'], [B('Summary (totals)'), 'right'], [B('Add condition'), 'left'], [B('Save and run'), 'left']] },
    { id: '66-reminders', user: OWNER, path: '/reporting/reminders', marks: [B(/^Planned$/), B(/^Rules$/), B(/^Students$/)] },
    { id: '67-teacher-reports', user: OWNER, path: '/teacher-reports', marks: [] },

    // ---- messages
    { id: '70-messages', user: RECEPTION, path: '/messages', marks: [L('New message'), B(/^Waiting/), B(/^Failed/)] },
    { id: '71-compose', user: OWNER, path: '/messages/compose', marks: [B(/Who/), B(/^Continue/)] },
    { id: '72-templates', user: OWNER, path: '/messages/templates', marks: [] },
    { id: '73-rules', user: OWNER, path: '/messages/rules', marks: [B('Add rule'), B('Edit rule')] },
    { id: '74-providers', user: OWNER, path: '/messages/settings', marks: [B('Send a test'), B('Save settings')] },

    // ---- online pages, inquiries, appointments
    {
        id: '80-online-settings', user: OWNER, path: '/online/settings',
        act: async (p) => {
            const sw = p.locator('main [role=switch]:visible');
            for (const i of [0, 1, 2]) if ((await sw.nth(i).getAttribute('aria-checked')) !== 'true') await sw.nth(i).click();
            await p.locator('main button:visible').filter({ hasText: 'Save settings' }).first().click();
            await p.waitForTimeout(1500);
        },
        marks: [T('Online registration', true), T('Appointment booking', true), T('Course list', true), T('Registration form fields'), B('Save settings')],
    },
    {
        id: '81-online-links', user: OWNER, path: '/online/links',
        act: async (p, shared) => {
            // codes by page type, read from each link's card (the list order follows usage, so it can change)
            const rows = await p.locator('main button:visible').filter({ hasText: /\/j\// }).evaluateAll((els) =>
                els.map((el) => { let c = el; while (c.parentElement && c.parentElement.innerText.split('/j/').length === 2) c = c.parentElement; return [el.innerText.split('/j/')[1].trim(), c.innerText]; }));
            const pick = (re) => rows.find(([, txt]) => re.test(txt))?.[0];
            shared.codes = [pick(/· Register/), pick(/· Book/), pick(/· Courses/)];
            console.log('   link codes', shared.codes.join(' '));
        },
        marks: [B('New link'), B(/\/j\//), B('Copy WhatsApp text'), B('QR & poster'), B('Pause')],
    },
    { id: '82-public-register', user: null, mobile: true, path: (s) => `/j/${s.codes?.[0] ?? 'missing'}`, marks: [] },
    {
        id: '83-public-register-filled', user: null, mobile: true, path: (s) => `/j/${s.codes?.[0] ?? 'missing'}`,
        act: async (p) => { await register(p); await p.getByLabel(/Full name/).scrollIntoViewIfNeeded(); },
        marks: [F(/Full name/), (p) => p.locator('main button:visible').filter({ hasText: /^Male$/ }), [F(/Mobile number/), 'top']],
    },
    {
        id: '84-public-register-sent', user: null, mobile: true, path: (s) => `/j/${s.codes?.[0] ?? 'missing'}`,
        act: async (p) => {
            await register(p);
            await p.getByLabel(/Course or programme/).selectOption({ label: 'Certificate in Information Technology' });
            await p.locator('main button:visible').filter({ hasText: /^10:00/ }).click();
            await p.getByLabel(/details above are correct/).check();
            await sendPublicForm(p);
        },
        marks: [],
    },
    {
        id: '85-public-book', user: null, mobile: true, path: (s) => `/j/${s.codes?.[1] ?? 'missing'}`,
        act: async (p) => { await bookVisit(p); await p.locator('main button:visible').filter({ hasText: /^Mon\d+/ }).first().scrollIntoViewIfNeeded(); },
        marks: [[(p) => p.locator('main button:visible').filter({ hasText: /^Mon\d+/ }).first(), 'top'], [(p) => p.locator('main button:visible').filter({ hasText: FREE_SLOT }).first(), 'bottom']],
    },
    {
        id: '86-public-book-done', user: null, mobile: true, path: (s) => `/j/${s.codes?.[1] ?? 'missing'}`,
        act: async (p) => {
            await bookVisit(p);
            await sendPublicForm(p);
        },
        marks: [],
    },
    { id: '87-online-inbox', user: RECEPTION, path: '/online', marks: [B('Registrations'), B('Bookings'), B(/^Pending/), [T('Hamza Ali'), 'bottom']] },
    { id: '88-online-review', user: RECEPTION, path: '/online', act: openRow('Hamza Ali'), marks: [B(/Approve/), B(/Reject/), B(/Edit/)] },
    { id: '89-crm-leads', user: RECEPTION, path: '/crm/leads', marks: [B('New inquiry'), L(/^Today$/)] },
    { id: '8a-crm-appointments', user: RECEPTION, path: '/crm/appointments', marks: [B('New appointment'), B(/^Day$/), B(/^Week$/)] },

    // ---- teacher: attendance and marks; certificates
    { id: '90-attendance', user: TEACHER, path: '/attendance', marks: [[B(/^Present$/), 'bl'], [B(/^Absent$/), 'bottom'], [B('Mark the rest present'), 'top']] },
    { id: '91-marks', user: TEACHER, path: '/marks', marks: [] },
    { id: '92-cert-eligible', user: OWNER, path: '/certificates/eligible', act: async (p) => { const b = p.locator('main tbody input[type=checkbox]'); for (const i of [0, 1, 2]) await b.nth(i).check(); await p.waitForTimeout(400); }, marks: [['main tbody input[type=checkbox] >> nth=0', 'left'], B('Issue certificates')] },
    { id: '93-cert-design', user: OWNER, path: '/certificates/eligible', act: (p) => certWizard(p, 2), height: 1000, marks: [[B(/Classic Gold Border/), 'left'], [B(/Bilingual Urdu-English/), 'left'], B(/^Continue/)] },
    { id: '94-cert-language', user: OWNER, path: '/certificates/eligible', act: (p) => certWizard(p, 3), marks: [B(/^English$/), B(/^Bilingual$/), B(/^Continue/)] },
    {
        id: '95-cert-issued', user: OWNER, path: '/certificates/eligible',
        act: async (p) => { await certWizard(p, 4); await p.getByRole('button', { name: /^Issue \d/ }).click(); await p.waitForLoadState('networkidle'); await p.waitForTimeout(2500); },
        marks: [],
    },
    { id: '96-certificates', user: OWNER, path: '/certificates', marks: [L('Issue certificates'), L(/Special certificate/)] },
    { id: '97-cert-verify', user: OWNER, path: '/certificates/verify', marks: ['main input'] },

    // ---- payroll and accounts
    { id: 'a0-payroll', user: OWNER, path: '/payroll', marks: [B('Make payroll'), L(/^People$/), L(/^Absences$/), L(/^Reports$/)] },
    { id: 'a1-accounting', user: ACCOUNTANT, path: '/accounting', marks: [[L(/^Money in$/), 'bottom'], [L(/^Money out$/), 'bottom'], [L(/Cash ⇄ bank/), 'bottom'], [L(/Journal voucher/), 'bottom']] },
    { id: 'a2-money-out', user: ACCOUNTANT, path: '/accounting/money-out/create', marks: [B(/^Electricity$/), F(/Amount/), B(/^Cash$/), B('Save voucher')] },
    { id: 'a3-fin-reports', user: ACCOUNTANT, path: '/accounting/reports', marks: [L(/Trial balance/), L(/Income statement/), L(/Receivables ageing/)] },

    // ---- personal settings
    { id: 'b0-appearance', user: RECEPTION, path: '/settings/appearance', marks: [B(/^Light$/), B('اردو')] },
    { id: 'b1-notification-sounds', user: OWNER, path: '/notifications/settings', marks: [B('Play Success'), B('Play Urgent'), T(/Mute these types/)] },
    { id: 'b2-notifications', user: OWNER, path: '/notifications', marks: [] },
];
