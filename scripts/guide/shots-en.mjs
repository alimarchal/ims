/**
 * Shot list of both user guides (docs/guides/user-guide-en.md and urdu/user-guide.md).
 *
 * Same pages and actions as the Urdu set (shots.mjs), but every picture carries numbered call-outs WITH a legend text, and
 * each call-out is either an action ("do": click, type, choose) or something to read ("see": a total, a status, a result).
 * shoot.mjs numbers only the call-outs it actually finds and writes the legends to guide-en/legends.json, which
 * build_guide.py prints under each figure, so a picture and its legend can never disagree.
 */
import { SHOTS as BASE, dialogText, B, L, NAVL, T, F, PH, OWNER, RECEPTION, ACCOUNTANT, TEACHER, STU_REJOIN, listOf, rejoin } from './shots.mjs';
import { pick } from '../../tests/e2e/lib.mjs';

const MANAGER = 'manager.main@example.com';
const byId = Object.fromEntries(BASE.map((s) => [s.id, s]));
const see = (t, label, at) => ({ t, label, at, see: true });
const act = (t, label, at) => ({ t, label, at });

/**
 * Re-use a shot of the Urdu set, giving each of its marks a legend (same order). An entry may be a string (action),
 * { label, see, at } (overrides), or null (drop that mark). `extra` marks go after them.
 */
function reuse(id, labels, opts = {}) {
    const s = byId[id];
    const marks = [];
    (s.marks ?? []).forEach((raw, i) => {
        const l = labels[i];
        if (l === null || l === undefined) return;
        const [t, at] = Array.isArray(raw) ? raw : [raw];
        const o = typeof l === 'string' ? { label: l } : l;
        marks.push({ t, at: o.at ?? at, label: o.label, see: !!o.see });
    });
    return { ...s, ...opts, marks: [...marks, ...(opts.extra ?? [])] };
}

const card = (text) => (p) => p.locator('main').getByText(text, { exact: true }).first();
const row = (text) => (p) => p.locator('main tr, main li, main a').filter({ hasText: text }).first();
const tabBtn = (text) => (p) => p.locator('main button:visible, main [role=tab]:visible').filter({ hasText: text }).first();

// Demo students of the lifecycle chapter, by admission number (MAIN): one active with marks, one that is frozen and comes back.
const STU_ACTIVE = process.env.STU_ACTIVE ?? 'MAIN-26-00072';
/** Opens a student from the list by admission number, then does the rest. */
const student = (no, then) => async (p, shared) => {
    await p.locator('main tbody').getByText(no, { exact: true }).first().click();
    await p.waitForURL(/\/students\/[0-9a-f-]{36}/);
    await p.waitForLoadState('networkidle');
    await p.waitForTimeout(700);
    await then?.(p, shared);
};
const tabAny = (text) => (p) => p.locator('main a:visible, main button:visible, main [role=tab]:visible').filter({ hasText: new RegExp(`^\\s*${text}\\s*\\d*\\s*$`) }).first();
const tab = (text) => async (p) => { await tabAny(text)(p).click(); await p.waitForLoadState('networkidle'); await p.waitForTimeout(900); };
const dlgDate = (i) => (p) => p.locator('[role=dialog] input[type=date]').nth(i);
const lifeAction = (action, reason) => async (p) => {
    await tab('Marks & fees')(p);
    await p.locator('main [data-testid=lifecycle-menu]').first().click();
    await p.getByRole('menuitem', { name: action }).click();
    await p.locator('[role=dialog] textarea').fill(reason);
    await p.waitForLoadState('networkidle');
    await p.waitForTimeout(1200);
};

/** A text anywhere on the page (menus lie outside the page body), and a menu entry. */
const T0 = (text) => (p) => p.getByText(text, { exact: true }).last().locator('xpath=ancestor-or-self::*[self::a or self::button][1]');
const MI = (name) => (p) => p.getByRole('menuitem').filter({ hasText: name }).first();
const certTab = (name) => async (p) => { await p.getByRole('tab', { name }).click(); await p.waitForLoadState('networkidle'); await p.waitForTimeout(3000); };

export const SHOTS = [
    // ---- 1 getting started
    reuse('01-login', ['Type your e-mail address', 'Type your password', 'Sign in', 'Switch the language (English / Urdu)']),
    reuse('02-dashboard-owner', ['Switch branch, or All branches (head office)', 'Search screens and actions (Ctrl K)', 'Language: English / اردو', { label: 'Notifications (red dot = unread)', see: true }, { label: 'Find a student, invoice, receipt or certificate', at: 'right' }, { label: 'Menu: shows only what your role may use', see: true }], { cover: true }),
    {
        ...byId['03-dashboard-reception'],
        marks: [see(card('Admissions today'), "Today's admissions", 'bottom'), see(card('Collected today'), 'Cash collected today (yours below)', 'bottom'), see(card('Overdue'), 'Overdue fees and invoices', 'bottom'), see(T('Dues to follow up'), 'Students to call, oldest due first', 'right'), see(T('Classes starting today'), 'Classes that start today', 'bottom')],
    },
    {
        ...byId['04-dashboard-teacher'],
        marks: [see(card('Classes today'), 'Your classes today', 'bottom'), see(card('Students today'), 'Students you teach today', 'bottom'), see(T("Today's classes"), 'Time, course, room and students of each class', 'right')],
    },
    { ...byId['05-dashboard-urdu'], marks: [act((p) => p.locator('header button').filter({ hasText: /^\s*EN\s*$/ }), 'Language switch: the whole app turns right-to-left', 'bottom')] },
    { ...byId['06-phone-dashboard'], marks: [act((p) => p.locator('nav a, nav button').filter({ hasText: 'Collect fee' }).last(), 'Bottom bar: the main tasks one tap away', 'top'), act((p) => p.locator('[data-testid=bottom-tabs] button').last(), 'More: the full menu', 'top')] },

    // ---- 2 administration
    reuse('16-company', ['Full name of the institute (printed on receipts and certificates)', 'Short name (certificate serial numbers start with it)', 'Phone number']),
    reuse('10-branches', ['New branch', 'Open a branch to edit address, phone, bank', { label: 'Branches page in the menu', see: true }]),
    reuse('11-users-new', ['Name, e-mail and phone', 'Language of this user', { label: 'Role(s) and branches', at: 'left' }, 'Create (blank password = one-time temporary password)']),
    reuse('12-roles', ['New role', 'Open a role to see its permissions']),
    reuse('13-role-matrix', [{ label: 'Search permissions', at: 'tl' }, 'Only granted: hide the rest', 'Select all in a group', 'Make a copy of this role']),
    reuse('14-settings', ['Applies to: whole institute or one branch', 'Weekly off days', 'First month of the financial year', 'Save', 'Discounts typed at the desk: on or off'], { height: 1400, extra: [act((p) => p.locator('main').getByRole('switch', { name: /^(Move fee dates|چھٹی شامل ہونے)/ }), 'A holiday moves the unpaid fees'), act((p) => p.locator('main').getByRole('switch', { name: /^(Bring them back|چھٹی ختم ہونے)/ }), 'Without the holiday they come back')] }),
    reuse('15-setup-checklist', [{ label: 'Branches', see: true }, { label: 'Courses', see: true }, { label: 'Fee rates', see: true }, { label: 'Calendar', see: true }]),
    reuse('17-audit', [{ label: 'Counts of today: actions, people, sign-ins, sensitive actions', see: true }, 'Search a person, record or reason', 'Filters: who, what, branch, dates', 'Click a row for the full details', 'Export (CSV)']),
    reuse('18-settings-hub', ['Search: discount, document, logo ...', 'Open a settings page', 'Straight to one part of a page']),
    reuse('19-form-lists', ['Choose a list', 'Add a value', 'Move up or down (order in the forms)', 'Edit, or switch off', 'Show the values that are switched off']),

    // ---- 3 academics
    reuse('20-courses', ['New course', 'Filters, columns, saved views, export and print']),
    reuse('21-program', ['How the courses run (one at a time by default)']),
    { ...byId['27-pace-plans'], marks: [act(B('New pace plan'), 'New pace plan', 'left'), see(card('Regular (1 hour/day)'), 'Hours per day; sets the length of each course', 'bottom')] },
    reuse('22-rooms', ['New room (name, type, seats)', 'Room rules: which course in which room', 'Time slots of the day']),
    reuse('28-deactivate', [{ label: 'Who still uses it; nothing they have is changed', see: true }, 'Deactivate (Activate brings it back)']),
    // these dialogs are never confirmed: no holiday is saved
    reuse('23-calendar', ['Load the national holidays', 'Add a holiday', { label: 'Weekly off days', at: 'bottom' }], { extra: [act('[data-testid=toggle-today]', 'Close today, or open again', 'left')] }),
    { id: '2c-closed-today', redo: true, user: OWNER, path: '/calendar', act: async (p) => { await p.locator('[data-testid=toggle-today]').click(); await p.getByRole('dialog').or(p.getByRole('alertdialog')).waitFor(); await p.waitForTimeout(500); },
        marks: [see(dialogText, 'How many students, and how many days', 'left'), act((p) => p.locator('[role=dialog] button, [role=alertdialog] button').last(), 'Close today', 'right')] },
    { id: '2d-holiday-form', redo: true, user: OWNER, path: '/calendar', height: 1000, act: async (p) => { await p.locator('[data-testid=new-holiday]').click(); await p.getByLabel(/^(Holiday name|چھٹی کا نام)/).fill('Sports day'); await p.locator('[data-testid=holiday-effect]').filter({ hasText: /\w/ }).waitFor(); },
        marks: [act((p) => p.getByRole('dialog').locator('input').first(), 'Date of the holiday', 'left'), act((p) => p.getByRole('dialog').getByLabel(/^(Applies to|کس پر لاگو)/), 'All branches or one', 'left'), act((p) => p.getByRole('dialog').getByRole('switch'), 'Closed, or a day with classes', 'left'), see('[data-testid=holiday-effect]', 'What it changes for the students', 'left'), act((p) => p.getByRole('dialog').locator('button[type=submit]'), 'Save', 'right')] },

    // ---- 4 fees
    reuse('24-fee-rates', ['Revise fees (many at once)', 'New rate', 'Change one price from a date']),
    reuse('25-fee-revision', [{ label: 'Four steps: what, who, preview, confirm', see: true }, 'New amount', 'Or a percent change', 'Continue']),
    reuse('26-discounts', ['New discount or scholarship', { label: 'Coupon code typed on the form', see: true }]),
    reuse('57-promotions', ['New offer', 'Send the offer by WhatsApp / SMS / e-mail', 'Performance report'], { extra: [see(T(/NEWYEAR20|New Year/), 'An offer with its shared coupon code', 'bottom')] }),

    // ---- 5 admission and enrolment
    reuse('30-students', ['New admission', 'Search: name, mobile, admission no., CNIC', 'Filters', 'Export (CSV)', 'Print']),
    reuse('31-admission-person', [{ label: 'Step 1 of 5: the student', see: true }, 'First and last name', 'Gender', 'CNIC / B-form (format checked)', { label: 'Continue', at: 'left' }]),
    reuse('32-admission-contacts', [{ label: 'Step 2: contacts', see: true }, 'Mobile (format and network detected)', 'WhatsApp / SMS consent', 'Add another mobile', 'Continue']),
    reuse('33-admission-photo', [{ label: 'Keep the face inside the frame', see: true }, 'Capture', 'Or upload a file', 'Switch camera']),
    reuse('34-student-profile', ['More: profile PDF, ID card, status, transfer', 'Enrolments & fees', 'Documents', 'Enrol in a programme', 'Change status: freeze, inactive, re-join ...']),
    reuse('36-student-edit', [{ label: 'The same five steps as an admission; click any step', at: 'bottom' }, 'Applied for: search and add programmes', 'Save changes from any step', 'Or go on to the next step']),
    reuse('40-enrol-program', [{ label: 'The student', see: true }, 'Choose the programme', { label: 'Continue', at: 'left' }]),
    reuse('41-enrol-seat', ['Pace: regular, fast track, crash', 'Joining date', { label: 'Click a free hour (number = free seats)', at: 'right' }, 'Or assign the seat later', { label: 'Counter: hours chosen of the hours needed', see: true }]),
    reuse('47-enrol-hours-apart', [{ label: 'Click a ticked hour again to untick it', at: 'right' }, { label: 'Click another hour, not next to the first', at: 'right' }, { label: 'The number of hours is right', see: true }]),
    reuse('42-enrol-discounts', ['Tick a discount that applies', 'Type a coupon code and check it', 'Price lock for the whole programme', 'Extra fees (board, exam)']),
    reuse('48-enrol-manual-discount', [{ label: 'Manual discount: percent or amount', see: true }, 'Switch to an amount in rupees', { label: 'Or press a ready percent', at: 'bottom' }, 'Reason (or write a note)', { label: 'New total at once', see: true }]),
    reuse('43-enrol-schedule', [{ label: 'Course schedule: dates of each course', see: true }, { label: 'Fee schedule: date and amount of each instalment', see: true }]),
    reuse('44-enrol-payment', ['First fee now', 'Or another amount', 'Payment method', 'Confirm enrolment']),
    reuse('45-enrol-done', ['Receipt for an 80 mm thermal printer', 'Receipt on A4', 'Print the schedule for the student']),
    reuse('46-enrolment-show', ['Print schedule', 'Statement of this enrolment']),

    // ---- 6 collections
    reuse('50-collect', [{ label: 'Find the student', at: 'top' }, { label: 'What is due', see: true }, 'Oldest first, or choose amounts', 'Amount received', { label: 'Payment method', at: 'tl' }, 'Receive payment', 'Photo of the slip or cheque (optional)']),
    reuse('51-today-desk', ['Group by teacher, class, time or programme', 'Overdue only', 'Call', 'WhatsApp with a ready message', 'Remind', 'Will pay on (promise date)', 'Collect', 'Collection sheet (A4)']),
    reuse('58-remind-dialog', ['Channel (count = students who agreed)', 'Send']),
    { ...byId['59-remind-sent'], marks: [see(T(/Last reminder/), 'Last reminder shown on each student', 'right')] },
    reuse('52-fee-day', ['Previous / next day', 'Due or paid', 'One hour or all hours', 'Print all', 'Send to students']),
    reuse('5a-fee-day-print', ['Tick the students', 'Print the ticked ones', { label: 'What to print: both, invoices, receipts, or the day list', see: true }]),
    { ...byId['53-invoices'], marks: [act(B('Filters'), 'Filters: status, dates, branch', 'top'), act(PH(/Invoice no/), 'Search an invoice or student', 'top'), see(B(/^Scheduled$/), 'Scheduled: issued on its date automatically', 'bottom')] },
    reuse('54-receipt', ['Print', 'Send by WhatsApp / e-mail', 'Void (reason required)']),
    reuse('55-daybook', ['Close the day (count the cash drawer)']),
    // corrections: the records come from seed_corrections.php (DEMO_REFUND, DEMO_FINE, DEMO_DAY)
    {
        id: '5r-refund-cancel', user: MANAGER, path: '/payments', act: async (p) => {
            await p.goto(new URL('/payments/' + process.env.DEMO_REFUND, p.url()).href, { waitUntil: 'networkidle' });
            await (await B('Cancel refund')(p)).first().scrollIntoViewIfNeeded();
        }, marks: [act(B('Cancel refund'), 'Cancel a refund entered by mistake (reason required)', 'left')],
    },
    {
        id: '5s-invoice-more', user: MANAGER, path: '/invoices', act: async (p) => {
            await p.goto(new URL('/invoices/' + process.env.DEMO_FINE, p.url()).href, { waitUntil: 'networkidle' });
            await (await B('More')(p)).first().click();
        }, marks: [act((p) => p.getByRole('menuitem').nth(0), 'Another due date', 'left'), act((p) => p.getByRole('menuitem').nth(1), 'Waive the late fee, all or a part', 'left')],
    },
    {
        id: '5t-day-reopen', user: MANAGER, path: '/cashbook', act: async (p) => {
            await p.goto(new URL('/cashbook?date=' + process.env.DEMO_DAY, p.url()).href, { waitUntil: 'networkidle' });
        }, marks: [act(B('Open the day again'), 'Open the closed day again (reason required)', 'bottom')],
    },
    reuse('56-defaulters', ['Filters: days late, branch, programme', 'More actions per student', 'Export']),

    // ---- 7 reports
    reuse('60-matrix-teachers', ['Report: teachers, capacity, classes & labs, courses', 'Previous / next day', 'Filters', 'Print (A4)', 'CSV']),
    {
        ...byId['61-matrix-capacity'],
        marks: [see((p) => p.locator('main td').filter({ hasText: /^\s*\d+\s*\d+\/\d+\s*$/ }).first(), 'Big = free places, small = used / total', 'bottom'), see(T('Free in total'), 'Free places per hour', 'left'), act(T(/per teacher \/ hour/), 'Places per teacher per hour', 'bottom')],
    },
    { ...byId['62-matrix-rooms'], marks: [see(T('Computer Lab 1'), 'Each class / lab with its seats', 'right'), see((p) => p.locator('main').getByText('Almost full', { exact: true }).first(), 'Colour key: free, almost full, full', 'bottom')] },
    { ...byId['63-reports'], marks: [act(card('Fee collection'), 'Fee collection', 'bottom'), act(card('Defaulters and overdue ageing'), 'Defaulters and ageing', 'bottom'), act(card('Course profitability'), 'Course profitability', 'top')] },
    reuse('64-business', [{ label: 'This month', at: 'top' }, { label: 'Your own dates', at: 'right' }, 'Print']),
    reuse('65-builder', ['What to report on', 'List of rows', 'Or summary with totals', 'Add a condition', 'Save and run']),
    reuse('66-reminders', ['Planned reminders', 'Rules', 'By student']),
    { ...byId['67-teacher-reports'], marks: [act(tabBtn('By teacher and slot'), 'Report type', 'bottom'), act(F(/^From/), 'Period', 'bottom'), act((p) => p.locator('main').getByText('Show names').first(), 'Show the student names', 'right'), act('main [data-testid=print-menu]', 'Print', 'bottom')] },

    // ---- 8 messages
    reuse('70-messages', ['New message', 'Waiting to be sent', 'Failed (with reason; resend)']),
    reuse('71-compose', ['Who: branch, programme, fee status, student status', 'Continue: write, preview, send']),
    { ...byId['72-templates'], marks: [act((p) => p.locator('main a').first(), 'Open a template to edit its wording', 'bottom'), see((p) => p.locator('main').getByText('اردو').nth(1), 'Each template in English and Urdu', 'right')] },
    reuse('73-rules', ['Add rule (e.g. 3 days before the due date)', 'Edit a rule; the switch turns it on / off']),
    reuse('74-providers', ['Send a test', 'Save settings (channels, quiet hours)']),

    // ---- 9 online registration and appointments
    { ...byId['80-online-settings'], marks: [...['Online registration', 'Appointment booking', 'Course list'].map((l, i) => act((p) => p.locator('main [role=switch]:visible').nth(i), l, 'left')), act(T('Registration form fields'), 'Fields on the registration form', 'top'), act(B('Save settings'), 'Save settings')] },
    reuse('81-online-links', ['New campaign link', { label: 'Copy the short link', at: 'bottom' }, 'Copy WhatsApp text', 'QR & poster', 'Pause']),
    { ...byId['82-public-register'], marks: [see((p) => p.getByRole('heading', { name: /Register online/ }), 'Public form opened from the campaign link', 'bottom')] },
    reuse('83-public-register-filled', ['Full name', 'Gender', 'Mobile number']),
    { ...byId['84-public-register-sent'], marks: [see((p) => p.getByText(/Under review/), 'Saved as pending (under review)', 'tl'), see((p) => p.getByText('Reference number').first().locator('..'), 'Reference number to check the status', 'bl')] },
    reuse('85-public-book', ['Day (holidays closed)', 'Time (places left shown)']),
    { ...byId['86-public-book-done'], marks: [see((p) => p.getByText('Booked').first(), 'Visit booked', 'top'), act((p) => p.getByText('Change time').first(), 'Visitor can change the time', 'top'), act((p) => p.getByText('Cancel visit').first(), 'or cancel', 'bottom')] },
    reuse('87-online-inbox', ['Registrations', 'Bookings', { label: 'Pending count', see: true }, 'Open a registration']),
    reuse('88-online-review', ['Approve & admit', 'Reject (with reason)', 'Edit']),
    reuse('89-crm-leads', ['New inquiry', 'Follow up today']),
    reuse('8a-crm-appointments', ['New appointment', 'Day view', 'Week view']),

    // ---- 10 teacher
    reuse('90-attendance', ['Present', 'Absent (or leave / late)', 'Mark the rest present']),
    { ...byId['91-marks'], marks: [act(PH(/Search student/), 'Search a student', 'bottom'), act(B('Filters'), 'Filters: course, status, period', 'bottom'), act((p) => p.locator('main tbody tr td').first(), 'Open a row to enter marks', 'left')] },

    // ---- 11 certificates and cards
    reuse('92-cert-eligible', ['Tick the students', 'Issue certificates']),
    reuse('93-cert-design', ['Choose a design', 'Bilingual Urdu-English design', { label: 'Continue', at: 'left' }]),
    reuse('94-cert-language', ['English', 'Bilingual', 'Continue']),
    { ...byId['95-cert-issued'], marks: [see((p) => p.getByText(/(DEMO|EIIT)-\d+-\d+/).first(), 'Serial number of each certificate', 'left'), act((p) => p.getByText('Print', { exact: true }).first(), 'Print', 'right'), act((p) => p.getByText(/Go to issued certificates/).first(), 'All issued certificates', 'bottom')] },
    reuse('96-certificates', ['Issue certificates', 'Special certificate (workshop, award)']),
    reuse('97-cert-verify', ['Type the serial number to verify']),
    reuse('35-id-cards', ['Sample card', 'Design', 'Orientation']),

    // ---- 12 payroll and accounts
    { ...byId['a0-payroll'], marks: [act(B('Make payroll'), 'Make payroll (month)'), act((p) => p.locator('main').getByRole('link', { name: /^Absences$/ }).locator('xpath=ancestor::*[self::nav or self::ul or self::div][1]'), 'The parts of payroll: people, advances, absences, reports', 'right'), act((p) => p.locator('main tbody tr').first().locator('td').first(), 'Click a month to open it', 'left')] },
    {
        id: 'a4-payroll-run', user: OWNER, path: '/payroll', height: 1000,
        act: async (p) => { await p.locator('main tbody tr').filter({ hasText: /November/ }).first().click(); await p.waitForLoadState('networkidle'); await p.waitForTimeout(900); },
        marks: [see((p) => p.locator('main').getByText('Net pay', { exact: true }).first().locator('xpath=ancestor::*[contains(@class,"rounded")][1]'), 'Net pay of the month', 'left'), see((p) => p.locator('main tbody').getByText(/\d\d-[A-Z][a-z]{2}-\d{4}/).first(), 'Paid on (blank = not paid yet)', 'right'), act(B(/Pay everyone|Pay all/), 'Pay everyone (cash or bank)', 'bottom'), act(B(/^Print/), 'Payslips, summary sheet, CSV', 'bottom')],
    },
    reuse('a5-payroll-person', ['How paid: choose one or more', 'Amount or percent of each choice', { label: 'Live example: what this person would get', see: true }, 'Starts on: older payrolls never change', 'Save']),
    reuse('a7-payroll-students', ['All my students, or only selected ones', 'Find and add a student', 'Own percent (empty = the percent above)', { label: 'Example with this student', see: true }]),
    reuse('a8-payroll-absence', ['One day, or from – to', 'First day', 'Last day', 'Not paid, half paid, paid or own amount', 'Cut the fee share too, if agreed', 'Save']),
    reuse('a9-pay-period', ['Pay period: calendar month or e.g. 5th to 4th', 'What the fee share is worked out on', 'Save']),
    reuse('aa-payslip-one', ['Write this payslip by hand', 'Approve only this person', 'Add a bonus or a cut']),
    reuse('ab-payslip-by-hand', ['Change an amount', 'Add a line', 'Reason (required)', 'Save']),
    reuse('a1-accounting', ['Money in (other income)', 'Money out (expense)', 'Cash ⇄ bank', 'Journal voucher']),
    reuse('a2-money-out', ['Expense type', 'Amount', 'Cash or bank', 'Save voucher']),
    reuse('a3-fin-reports', [{ label: 'Income statement', see: true }, { label: 'Trial balance', see: true }, { label: 'Receivables ageing', see: true }, 'Period of all reports', 'Open on the screen', 'Print (PDF) at once']),
    {
        id: 'a6-income-statement', user: ACCOUNTANT, path: '/accounting/reports', height: 1200,
        act: async (p) => { await p.locator('main a:visible').filter({ hasText: /^Open/ }).first().click(); await p.waitForURL(/income-statement/); await p.waitForLoadState('networkidle'); await p.waitForTimeout(1000); },
        marks: [act(B('Filters'), 'Filters: period, branch', 'bottom'), see((p) => p.locator('main tbody tr').first(), 'Income and expense by account', 'left'), see((p) => p.locator('main').getByText(/Net (profit|loss)/).first().locator('..'), 'Net profit (or loss) of the period', 'right'), act('main [data-testid=print-menu]', 'Print; CSV is next to it', 'bottom')],
    },

    // ---- 13 notifications and appearance
    reuse('b0-appearance', ['Light / dark / system', 'Language']),
    reuse('b1-notification-sounds', ['Play the success sound', 'Play the urgent sound', 'Mute these types']),
    { ...byId['b2-notifications'], marks: [see((p) => p.locator('main li[data-testid^=notification-]').first(), 'New booking, registration, payment ...', 'left'), act(B('Mark all as read'), 'Mark all as read', 'top'), act(L('Sound and alerts'), 'Sound and alerts', 'top'), act(B('Filters'), 'Filters', 'top')] },

    // ---- 16 student lifecycle and teacher portal
    { id: 'c1-marks-fees', user: OWNER, path: listOf(STU_ACTIVE), height: 1000, act: student(STU_ACTIVE, tab('Marks & fees')),
        marks: [act(tabAny('Marks & fees'), 'Marks & fees tab', 'bottom'), see((p) => p.locator('main [data-testid=enrolment-row]').first().getByText('Active', { exact: true }), 'Status of each enrolment', 'left'), act((p) => p.locator('main [data-testid=lifecycle-menu]').first(), 'Change status: freeze, inactive, re-join, drop, complete', 'bottom'), see((p) => p.locator('main').getByText('Theory', { exact: true }).first().locator('..'), 'Marks per course: who entered them and when', 'right'), see((p) => p.locator('main').getByText(/^\d+(\.\d+)?% · [A-F]/).first(), 'Result: percentage and grade', 'left')] },
    { id: 'c2-freeze', user: OWNER, path: listOf(STU_ACTIVE), height: 900, act: student(STU_ACTIVE, lifeAction('Freeze', 'Travelling abroad for six weeks, back in February')),
        marks: [act(dlgDate(0), 'Effective date', 'left'), act(dlgDate(1), 'Expected return (optional)', 'right'), act((p) => p.locator('[role=dialog] textarea'), 'Reason (required, kept in the history)', 'left'), see((p) => p.locator('[role=dialog]').getByText('Paused', { exact: true }).first(), 'Runs are paused, seats released', 'right'), see((p) => p.locator('[role=dialog]').getByText('Put on hold', { exact: true }).first(), 'Future fees go on hold', 'right'), act((p) => p.locator('[role=dialog] button').filter({ hasText: /^Freeze$/ }), 'Confirm', 'left')] },
    { id: 'c3-rejoin', user: OWNER, path: listOf(STU_REJOIN), height: 900, act: rejoin,
        marks: [act(dlgDate(0), 'Return date', 'right'), see((p) => p.locator('[role=dialog]').getByText(/^\d\d-[A-Z][a-z]{2}-\d{4} – \d\d-[A-Z][a-z]{2}-\d{4}$/).first().locator('..'), 'New dates of each course (held fees follow them)', 'top'), see((p) => p.locator('[role=dialog]').getByText(/^(Planned|Running)$/).first(), 'Paused becomes planned again; the seat is booked', 'bottom'), act((p) => p.locator('[role=dialog] button').filter({ hasText: /^Re-join$/ }), 'Confirm', 'top'), act((p) => p.locator('[data-testid=rejoin-seat-open]'), 'Choose another room or hour', 'right')] },
    reuse('ca-rejoin-seat', ['Hours that will be booked; click another free one', { label: 'Counter: hours chosen of the hours needed', see: true }, 'Back to the old seat', 'Confirm']),
    reuse('c9-status-many', ['What happened', 'From which date', 'Reason (required)', { label: 'Preview: how many students, seats and fees', see: true }, 'Confirm']),
    { id: 'c4-timeline', user: OWNER, path: listOf(STU_REJOIN), height: 1000, act: student(STU_REJOIN, async (p) => { await tab('Timeline')(p); await pick(p.locator('main [role=combobox]').first(), { label: 'Status changes' }); await p.waitForLoadState('networkidle'); await p.waitForTimeout(900); }),
        marks: [act(tabAny('Timeline'), 'Timeline tab', 'right'), act((p) => p.locator('main [role=combobox]').first(), 'Show: status changes, payments, marks ...', 'top'), act(B('Print history'), 'Print history', 'bottom'), see((p) => p.locator('main').getByText(/Exams at school/).first().locator('..'), 'Each change with reason, who and when', 'right')] },
    { id: 'c5-lifecycle-report', user: OWNER, path: '/lifecycle', height: 1000,
        marks: [see(card('Active'), 'Students by status: active, frozen, completed ...', 'top'), see(T('Enrolments by status', true), 'Enrolments by status', 'left'), see(T('Left or returned'), 'Who left or came back, with reason', 'right'), see(T('Follow up: frozen or inactive'), 'Follow-up list: days since, expected back', 'left')] },
    { id: 'c6-my-classes', user: TEACHER, path: '/teaching', height: 1000,
        marks: [see(card('Pending work'), 'Pending work count', 'top'), act((p) => p.locator('main a, main button').filter({ hasText: /^Attendance$/ }).first(), "Mark attendance for today's class", 'left'), see(T('Pending', true), 'Pending: attendance, marks, retakes, endings', 'left'), act(L('My payslips'), 'My payslips', 'bottom')] },
    { id: 'c7-class', user: TEACHER, path: '/teaching', height: 900, act: async (p) => { await p.locator('main a[href*="/teaching/classes/"]').first().click(); await p.waitForLoadState('networkidle'); await p.waitForTimeout(900); },
        marks: [see((p) => p.locator('main').getByText(/^(Present today|Absent today|Late today|On leave today|Not marked)$/).first(), "Today's attendance", 'left'), act((p) => p.locator('main a, main button').filter({ hasText: /^Marks$/ }).first(), 'Enter marks', 'left')] },
    { id: 'c8-teacher-permissions', user: OWNER, path: '/teaching/permissions', height: 800, act: async (p) => { await p.locator('main').getByPlaceholder('Search').fill('Sir'); await p.waitForTimeout(800); },
        marks: [see((p) => p.locator('main').getByText(/@example\.com$/).first().locator('..'), 'One card per teacher', 'left'), act((p) => p.locator('main [role=switch]').first(), 'Switch on or off (saved at once, logged)', 'right'), see((p) => p.locator('main').getByText(/^(Changed for this teacher|Role default)$/).nth(3), 'Role default, or changed for this teacher', 'right')] },

    // ---- parts that look the same everywhere: list tools, print, help, user menu
    { id: '07-list-tools', user: OWNER, path: '/students', act: async (p) => { await p.getByRole('button', { name: /^Columns/ }).first().click(); await p.waitForTimeout(500); },
        marks: [act(PH(/Name, mobile/i), 'Search', 'top'), act(B('Filters'), 'Filters', 'top'), act(B(/^Views/), 'Views: save this search and these filters', 'top'), act((p) => p.getByRole('dialog').or(p.locator('[role=menu]')).or(p.getByText('Reset columns').locator('..')).last(), 'Columns: tick what you want to see', 'left'), act('main button[aria-label="Export"]', 'Export (CSV)', 'bottom'), act('main [data-testid=print-menu]', 'Print this list', 'bottom')] },
    { id: '08-print-menu', user: OWNER, path: '/students', act: async (p) => { await p.locator('main [data-testid=print-menu]').first().click(); await p.waitForTimeout(400); },
        marks: [act('main [data-testid=print-menu]', 'Print button', 'tl'), act((p) => p.getByRole('menuitem', { name: 'A4', exact: true }), 'A4 page in colour', 'left'), act((p) => p.getByRole('menuitem', { name: /black/ }), 'A4 in black and white', 'left'), act((p) => p.getByRole('menuitem', { name: /80 mm/ }), '80 mm slip for a thermal printer', 'left')] },
    { id: '09-print-preview', user: OWNER, path: '/students', wait: 5000, height: 1000, dpr: 1, // the PDF viewer draws too small at 2
        act: async (p) => { await p.locator('main [data-testid=print-menu]').first().click(); await p.getByRole('menuitem', { name: 'A4', exact: true }).click(); await p.locator('[role=dialog] iframe').waitFor(); },
        marks: [act((p) => p.locator('[data-testid=print-options] [role=radiogroup], [data-testid=print-options] > *').first(), 'Paper: A4 or 80 mm', 'left'), act((p) => p.locator('[data-testid=print-options] > *').nth(1), 'Upright or sideways', 'top'), act('[data-testid=print-options] [role=switch]', 'Black and white', 'right'), act((p) => p.locator('[role=dialog] a').filter({ hasText: 'Download' }), 'Save as PDF', 'left'), act((p) => p.locator('[role=dialog] button').filter({ hasText: /^Print$/ }), 'Print', 'right')] },
    { id: '0a-help', user: OWNER, path: '/students', height: 1000, wait: 2500, act: async (p) => { await p.locator('[data-testid=help-button]').first().click(); await p.locator('[data-testid=help-topic]').waitFor(); },
        marks: [act('[data-testid=help-dialog] input[type=search]', 'Search all help', 'left'), act('[data-testid=help-dialog] nav [aria-current]', 'All topics; this page is chosen', 'left'), act('[data-testid=help-open-page]', 'Go to the page', 'top'), act('[data-testid=help-manual]', 'The full manual (PDF)', 'right')] },
    { id: '0b-user-menu', user: OWNER, path: '/crm/campaigns', act: async (p) => { await p.locator('aside, nav').getByText('Institute Owner').last().click(); await p.waitForTimeout(500); },
        marks: [act((p) => p.getByRole('radio', { name: 'Dark' }).or(p.getByText('Dark', { exact: true })).first().locator('xpath=ancestor::*[@role="radiogroup"][1]'), 'Light, dark or automatic', 'right'), act(T0('Profile'), 'Your name, e-mail and phone', 'right'), act(T0('Password & security'), 'Password and second code', 'right'), act(T0('Help and manual'), 'Help and manual', 'right'), act(T0('Sign out'), 'Sign out', 'right')] },

    // ---- pages without a picture before
    { id: '29-fee-types', user: OWNER, path: '/fees/types', marks: [act(B('New fee type'), 'New fee type', 'left'), act(tabBtn('Late fee rules'), 'Late fee rules', 'right'), act((p) => p.locator('main tbody tr').nth(1).locator('button').last(), 'Edit or switch off', 'left')] },
    { id: '2a-price-list', user: OWNER, path: '/fees/price-list', marks: [act(PH(/Course, programme or fee/), 'Search a course or fee', 'bottom'), act((p) => p.locator('main').getByText('Everything', { exact: true }).locator('xpath=ancestor::*[@role="radiogroup" or @role="tablist"][1]'), 'Everything, general fees, courses or programmes', 'top'), act('main input[type=date]', 'Fees of another day', 'bottom'), act('main [data-testid=print-menu]', 'Print for the counter', 'left')] },
    { id: '2b-import', user: OWNER, path: '/academics/import', marks: [act(T(/^Excel template$/), 'Empty file with samples', 'left'), act(T(/^Export current catalogue$/), 'Your present courses and fees', 'left'), act((p) => p.locator('main').getByText('Drop a file here or tap to choose').locator('xpath=ancestor::*[self::label or self::button or @role="button"][1]'), 'Upload the filled file', 'right'), act(B('Check file'), 'Check it; nothing is saved yet', 'right')] },
    { id: '37-student-more', user: OWNER, path: listOf(STU_ACTIVE), act: student(STU_ACTIVE, async (p) => { await p.locator('main button').filter({ hasText: /^More/ }).first().click(); await p.waitForTimeout(500); }),
        marks: [act((p) => p.locator('main button').filter({ hasText: /^More/ }).first(), 'More', 'top'), act(MI('Admission profile'), 'Admission form for the file (A4)', 'left'), act(MI('Student ID card'), 'ID card', 'left'), act(MI('Transfer to another branch'), 'Transfer to another branch', 'left'), act(MI('Archive'), 'Archive', 'left')] },
    { id: '38-student-documents', user: OWNER, path: listOf(STU_ACTIVE), act: student(STU_ACTIVE, async (p) => { await p.locator('main button:visible, main a:visible').filter({ hasText: /^\s*Documents/ }).first().click(); await p.waitForTimeout(900); }),
        marks: [act(tabAny('Documents'), 'Documents tab', 'bottom'), act(B('Add document'), 'Add a document or scan', 'left'), see(T('Student photo'), 'Click a document to open it', 'right')] },
    { id: '49-enrolments', user: OWNER, path: '/enrollments', marks: [act(B(/^Frozen$/), 'Quick filter by status', 'bottom'), act(PH(/Student name, admission/), 'Find a student', 'top'), act((p) => p.locator('main tbody tr').nth(1).locator('td').first(), 'Click a row to open the enrolment', 'left'), act('main [data-testid=print-menu]', 'Print', 'top')] },
    { id: '5b-statement', user: OWNER, path: '/enrollments', act: async (p) => { await p.locator('main tbody tr').nth(4).locator('td').first().click(); await p.waitForLoadState('networkidle'); await p.waitForTimeout(800); await L(/Statement/)(p).first().click(); await p.waitForURL(/statement/); await p.waitForLoadState('networkidle'); },
        marks: [see((p) => p.locator('main').getByText(/^(Balance|بقایا)$/).first().locator('..'), 'What the student owes now', 'bottom'), see((p) => p.locator('main tbody tr').first(), 'Each invoice and receipt, oldest first', 'left'), act('main [data-testid=print-menu]', 'Print the statement', 'top'), act(L('Collect fee'), 'Collect a fee', 'left')] },
    { id: '5c-upcoming', user: OWNER, path: '/collections/upcoming', marks: [act((p) => p.locator('main').getByText('14 days', { exact: true }).locator('xpath=ancestor::*[@role="radiogroup" or @role="tablist"][1]'), 'How many days ahead', 'left'), see((p) => p.locator('main').getByText(/^Heat strip/).locator('..'), 'Darker = more money due that day; click a day', 'right'), see((p) => p.locator('main').getByText(/^Tomorrow/).first(), 'Day, students and amount', 'left'), act(L(/^Collect$/), 'Collect early', 'bottom')] },
    { id: '8b-crm-today', user: RECEPTION, path: '/crm/today', marks: [see(T('Appointments today'), "Today's visits", 'right'), see(T('Inquiries to call'), 'Inquiries to call today', 'right'), see(T('New and unassigned'), 'New inquiries without a person', 'right'), see(T('Fee follow-ups'), 'Students to call about fees', 'right')] },
    { id: '75-contacts-import', user: OWNER, path: '/crm/contacts/import', marks: [act(T('Download sample file'), 'Sample file', 'right'), act(B('Choose file'), 'Choose your file', 'right'), see((p) => p.locator('main').getByText('Columns', { exact: true }).first().locator('xpath=ancestor::ol[1]'), 'Four steps: file, columns, check, permission', 'bottom'), act(B(/^Continue/), 'Continue', 'bottom')] },
    { id: '76-campaign-new', user: OWNER, path: '/crm/campaigns/create', marks: [act(card('Students'), 'Who: students, inquiries or contacts', 'bottom'), act(F(/^Course/), 'Narrow the group', 'left'), see((p) => p.locator('main').getByText('Review', { exact: true }).first().locator('xpath=ancestor::ol[1]'), 'Steps: who, message, review, send', 'bottom'), act(B(/^Continue/), 'Continue', 'bottom')] },

    // ---- certificate and ID card settings
    { id: '3a-card-contents', user: OWNER, path: '/students/cards/settings', height: 1400, act: async (p) => { await p.locator('main').getByText('What is printed', { exact: true }).evaluate((e) => e.scrollIntoView({ block: 'start' })); await p.mouse.move(700, 600); await p.waitForTimeout(500); },
        marks: [act(F(/^Father's/), 'Details on the front', 'left'), act(F(/^Blood group/), 'Details on the back', 'right'), act((p) => p.locator('main').getByRole('switch', { name: /back side/i }), 'Print the back side', 'right'), act(F(/^Grace days/), 'Days the card stays valid after the last course', 'left'), act(F(/^Signature on the back/), 'Whose signature', 'right'), act(F(/^Terms on the back/), 'Rules, one on each line', 'left'), act((p) => p.locator('main').getByRole('button', { name: 'Save', exact: true }), 'Save', 'top')] },
    { id: '3b-card-print', user: OWNER, path: listOf(STU_ACTIVE), height: 1000, wait: 5000, dpr: 1, act: student(STU_ACTIVE, async (p) => { await p.locator('main button').filter({ hasText: /^More/ }).first().click(); await MI('Student ID card')(p).click(); await p.locator('[role=dialog] iframe').waitFor(); }),
        marks: [act((p) => p.locator('[role=dialog]').getByLabel(/^Design/), 'Another design only for this card', 'left'), act((p) => p.locator('[role=dialog]').getByLabel(/^Colour/), 'Colour or black and white', 'top'), act((p) => p.locator('[role=dialog]').getByLabel(/^Orientation/), 'Landscape or portrait', 'right'), act((p) => p.locator('[role=dialog] button').filter({ hasText: /^Print$/ }), 'Print', 'right')] },
    { id: '98-cert-designs', user: OWNER, path: '/certificates/templates', height: 1050, wait: 2500, marks: [act(T('Modern Minimal'), 'Click a design to choose it', 'bottom'), see(T('Classic Gold Border', true), 'The tick shows the present default', 'right'), act(B('Make default'), 'Make the chosen design the default', 'left')] },
    { id: '99-cert-special', user: OWNER, path: '/certificates/special', act: async (p) => { await p.getByLabel(/^Full name/).fill('Ayesha Khan'); await p.getByLabel(/^Father name/).fill('Muhammad Aslam Khan'); }, marks: [act(F(/^Certificate type/), 'Training, workshop, award ...', 'left'), act((p) => p.locator('main').getByText('Paste a list', { exact: true }).locator('xpath=ancestor::*[@role="radiogroup" or @role="tablist"][1]'), 'One person, students, or a list', 'right'), act(F(/^Full name/), 'Name of the person', 'bottom'), act(B(/^Continue/), 'Continue', 'bottom')] },
    { id: '9a-cert-branding', user: OWNER, path: '/certificates/settings', height: 1350, wait: 3500, marks: [act((p) => p.locator('main').getByText('Drop a file here or tap to choose').first().locator('xpath=ancestor::*[self::label or self::button or @role="button"][1]'), 'Another logo only for certificates', 'left'), act(F(/^Registration line/), 'Registration line', 'left'), act(F(/^Signer 1 name/), 'Who signs: name and title', 'left'), act((p) => p.locator('main').getByText('Drop a file here or tap to choose').nth(1).locator('xpath=ancestor::*[self::label or self::button or @role="button"][1]'), 'Picture of the signature', 'left'), see((p) => p.locator('main').getByText('Live preview', { exact: true }), 'Live preview: every change shows here', 'right'), act((p) => p.locator('main').getByRole('button', { name: 'Save', exact: true }), 'Save', 'top')] },
    { id: '9b-cert-fields', user: OWNER, path: '/certificates/settings', height: 1500, act: certTab('Fields and print'), marks: [act(B('Add a text line'), 'Add a field or your own line', 'right'), act((p) => p.locator('main').getByRole('switch', { name: /photo by default/i }), 'Student photo on or off', 'right'), act((p) => p.locator('main').getByText('Overall grade', { exact: true }).locator('xpath=ancestor::*[@role="radiogroup" or @role="tablist"][1]'), 'How much of the result is printed', 'left'), act((p) => p.locator('main').getByRole('switch', { name: /Print the QR code/ }), 'QR code', 'right'), act(F(/^Watermark text/), 'Watermark text', 'left'), act((p) => p.locator('main').getByRole('switch', { name: /Black and white/ }), 'Look at the preview in black and white', 'right')] },
    { id: '9c-cert-rules', user: OWNER, path: '/certificates/settings', height: 1150, act: certTab('Rules and grades'), marks: [act((p) => p.locator('main').getByRole('switch', { name: /Fees must be cleared/ }), 'Only when all fees are paid', 'right'), act((p) => p.locator('main').getByRole('switch', { name: /Result must be a pass/ }), 'Only when the result is a pass', 'right'), act((p) => p.locator('main').getByRole('switch', { name: /Marks are compulsory/ }), 'Only when marks are entered', 'right'), act(F(/^Pass mark/), 'Pass mark in percent', 'right'), see(T(/^Grade bands/), 'Grades and from which percent', 'right')] },
    { id: '9d-cert-verify-settings', user: OWNER, path: '/certificates/settings', height: 1150, act: certTab('Verification and e-mail'), marks: [act((p) => p.locator('main').getByText('Partly hidden', { exact: true }).locator('xpath=ancestor::*[@role="radiogroup" or @role="tablist"][1]'), 'How the name shows to visitors', 'left'), act(F(/^E-mail addresses/), 'Who gets the daily list', 'left')] },
    { id: '9e-cert-grading', user: OWNER, path: '/certificates/settings', height: 1000, act: certTab('Marks and GPA'), marks: [act(F(/^Default grading mode/), 'How teachers enter marks', 'left'), act(F(/^Diploma in Information Technology/), 'Another way for one programme', 'left')] },

    // ---- payroll, accounts and own settings
    { id: 'ac-payroll-people', user: OWNER, path: '/payroll/staff', marks: [act(B('Add person'), 'Add a person', 'left'), see((p) => p.locator('main tbody tr').nth(3).locator('td').nth(2), 'How the person is paid', 'bottom'), act((p) => p.locator('main tbody tr').nth(1).locator('td').first(), 'Click to open the person', 'left')] },
    { id: 'ad-payroll-advances', user: OWNER, path: '/payroll/advances', act: async (p) => { await p.locator('main').getByPlaceholder(/Search name or voucher/).fill('Farah'); await p.waitForURL(/Farah/); await p.waitForTimeout(900); }, marks: [act(B('Give advance or loan'), 'Give an advance or loan', 'left'), see((p) => p.locator('main tbody').getByText('Rs 2,500').first(), 'Cut from each payroll', 'bottom'), see((p) => p.locator('main tbody').getByText('Rs 7,500').first(), 'Still to be paid back', 'bottom')] },
    { id: 'b3-transfer', user: ACCOUNTANT, path: '/accounting/transfers/create', act: async (p) => { await p.getByLabel(/^Amount/).fill('50000'); await p.waitForTimeout(500); }, marks: [act((p) => p.locator('main').getByText('Deposit cash in bank', { exact: true }).locator('xpath=ancestor::*[@role="radiogroup" or @role="tablist"][1]'), 'Into the bank, or out of it', 'right'), act(F(/^Amount/), 'Amount', 'left'), see(T('Voucher preview'), 'What will be written in the books', 'top'), act(B('Save voucher'), 'Save', 'bottom'), act((p) => p.locator('main a:visible, main [role=tab]:visible, main button:visible').filter({ hasText: /^Journal voucher$/ }), 'Journal voucher for everything else', 'right')] },
    { id: 'b4-vouchers', user: ACCOUNTANT, path: '/accounting/vouchers', act: async (p) => { await p.locator('main').getByPlaceholder(/Voucher no/).fill('bill'); await p.waitForURL(/bill/); await p.waitForTimeout(900); }, marks: [act(PH(/Voucher no/), 'Number, reference or words', 'top'), act(B('Filters'), 'Filters: date, type', 'top'), act((p) => p.locator('main tbody tr').nth(1).locator('td').first(), 'Click a voucher to open, print or reverse it', 'left')] },
    { id: 'b5-chart', user: OWNER, path: '/accounting/chart', marks: [act(PH(/Find an account/), 'Find an account', 'right'), act(T(/^Cash In Hand$/), 'Click an account to see its ledger', 'right'), act(T(/^Accounting months$/), 'Close or open a month', 'left')] },
    { id: 'b6-close-month', user: OWNER, path: '/accounting/periods', marks: [act((p) => p.locator('main button').filter({ hasText: 'Close month' }).nth(1), 'Close this month', 'bottom'), see(T('How month closing works'), 'Read this first', 'top'), act((p) => p.locator('main a, main button').filter({ hasText: /^Trial balance$/ }), 'Check before closing', 'bottom')] },
    { id: 'b7-password', user: OWNER, path: '/settings/password', marks: [act((p) => p.locator('main').getByText('Two-factor sign-in', { exact: true }), 'A second code when signing in', 'left'), act(F(/^Current password/), 'Your present password', 'right'), act(F(/^New password/), 'New password', 'right'), act(B('Change password'), 'Change it', 'right')] },
].map((s) => ({ ...s, marks: (s.marks ?? []).filter((m) => m.t) }));
