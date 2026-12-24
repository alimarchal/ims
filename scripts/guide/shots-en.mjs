/**
 * Shot list of the English user guide (docs/guides/user-guide-en.md).
 *
 * Same pages and actions as the Urdu set (shots.mjs), but every picture carries numbered call-outs WITH a legend text, and
 * each call-out is either an action ("do": click, type, choose) or something to read ("see": a total, a status, a result).
 * shoot.mjs (GUIDE=en) numbers only the call-outs it actually finds and writes the legends to guide-en/legends.json, which
 * build_en.py prints under each figure, so a picture and its legend can never disagree.
 */
import { SHOTS as BASE, B, L, NAVL, T, F, PH, OWNER, ACCOUNTANT, TEACHER, STU_REJOIN, listOf, rejoin } from './shots.mjs';
import { pick } from '../../tests/e2e/lib.mjs';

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

export const SHOTS = [
    // ---- 1 getting started
    reuse('01-login', ['Type your e-mail address', 'Type your password', 'Sign in', 'Switch the language (English / Urdu)']),
    reuse('02-dashboard-owner', ['Switch branch, or All branches (head office)', 'Search screens and actions (Ctrl K)', 'Language: English / اردو', { label: 'Notifications (red dot = unread)', see: true }, 'Find a student, invoice, receipt or certificate', { label: 'Menu: shows only what your role may use', see: true }]),
    {
        ...byId['03-dashboard-reception'],
        marks: [see(card('Admissions today'), "Today's admissions", 'bottom'), see(card('Collected today'), 'Cash collected today (yours below)', 'bottom'), see(card('Overdue'), 'Overdue fees and invoices', 'bottom'), see(T('Dues to follow up'), 'Students to call, oldest due first', 'right'), see(T('Classes starting today'), 'Classes that start today', 'bottom')],
    },
    {
        ...byId['04-dashboard-teacher'],
        marks: [see(card('Classes today'), 'Your classes today', 'bottom'), see(card('Students today'), 'Students you teach today', 'bottom'), see(T("Today's classes"), 'Time, course, room and students of each class', 'right')],
    },
    { ...byId['05-dashboard-urdu'], marks: [act((p) => p.locator('header button').filter({ hasText: /^\s*EN\s*$/ }), 'Language switch: the whole app turns right-to-left', 'bottom')] },
    { ...byId['06-phone-dashboard'], marks: [act((p) => p.locator('nav a, nav button').filter({ hasText: 'Collect fee' }).last(), 'Bottom bar: the main tasks one tap away', 'top'), act((p) => p.getByRole('button', { name: /menu|navigation/i }).first(), 'Full menu', 'bottom')] },

    // ---- 2 administration
    reuse('16-company', ['Full name of the institute (printed on receipts and certificates)', 'Short name (certificate serial numbers start with it)', 'Phone number']),
    reuse('10-branches', ['New branch', 'Open a branch to edit address, phone, bank', { label: 'Branches page in the menu', see: true }]),
    reuse('11-users-new', ['Name, e-mail and phone', 'Language of this user', { label: 'Role(s) and branches', at: 'left' }, 'Create (blank password = one-time temporary password)']),
    reuse('12-roles', ['New role', 'Open a role to see its permissions']),
    reuse('13-role-matrix', [{ label: 'Search permissions', at: 'tl' }, 'Only granted: hide the rest', 'Select all in a group', 'Make a copy of this role']),
    reuse('14-settings', ['Applies to: whole institute or one branch', 'Weekly off days', 'First month of the financial year', 'Save', 'Discounts typed at the desk: on or off']),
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
    reuse('23-calendar', ['Load the national holidays', 'Add a holiday', 'Weekly off days']),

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
    reuse('48-enrol-manual-discount', [{ label: 'Manual discount: percent or amount', see: true }, 'Switch to an amount in rupees', { label: 'Or press a ready percent', at: 'top' }, 'Reason (or write a note)', { label: 'New total at once', see: true }]),
    reuse('43-enrol-schedule', [{ label: 'Course schedule: dates of each course', see: true }, { label: 'Fee schedule: date and amount of each instalment', see: true }]),
    reuse('44-enrol-payment', ['First fee now', 'Or another amount', 'Payment method', 'Confirm enrolment']),
    reuse('45-enrol-done', ['Receipt for an 80 mm thermal printer', 'Receipt on A4', 'Print the schedule for the student']),
    reuse('46-enrolment-show', ['Print schedule', 'Statement of this enrolment']),

    // ---- 6 collections
    reuse('50-collect', [{ label: 'Find the student', at: 'top' }, { label: 'What is due', see: true }, 'Oldest first, or choose amounts', 'Amount received', { label: 'Payment method', at: 'tl' }, 'Receive payment', 'Photo of the slip or cheque (optional)']),
    reuse('51-today-desk', ['Group by teacher, class, time or programme', 'Overdue only', 'Call', 'WhatsApp with a ready message', 'Remind', 'Will pay on (promise date)', 'Collect', 'Collection sheet (A4)']),
    reuse('58-remind-dialog', ['Channel (count = students who agreed)', 'Send']),
    { ...byId['59-remind-sent'], marks: [see(T(/Last reminder/), 'Last reminder shown on each student', 'bottom')] },
    reuse('52-fee-day', ['Previous / next day', 'Due or paid', 'One hour or all hours', 'Print all', 'Send to students']),
    reuse('5a-fee-day-print', ['Tick the students', 'Print the ticked ones', 'A4 pages', '80 mm thermal slips, one per document', 'One A4 list with tick boxes']),
    { ...byId['53-invoices'], marks: [act(B('Filters'), 'Filters: status, dates, branch', 'bottom'), act(PH(/Invoice no/), 'Search an invoice or student', 'bottom'), see((p) => p.locator('main tbody').getByText('Scheduled').first(), 'Scheduled: issued on its date automatically', 'left')] },
    reuse('54-receipt', ['Print', 'Send by WhatsApp / e-mail', 'Void (reason required)']),
    reuse('55-daybook', ['Close the day (count the cash drawer)']),
    reuse('56-defaulters', ['Filters: days late, branch, programme', 'More actions per student', 'Export']),

    // ---- 7 reports
    reuse('60-matrix-teachers', ['Report: teachers, capacity, classes & labs, courses', 'Previous / next day', 'Filters', 'Print (A4)', 'CSV']),
    {
        ...byId['61-matrix-capacity'],
        marks: [see((p) => p.locator('main td').filter({ hasText: /^\s*\d+\s*\d+\/\d+\s*$/ }).first(), 'Big = free places, small = used / total', 'bottom'), see(T('Free in total'), 'Free places per hour', 'left'), act(T(/per teacher \/ hour/), 'Places per teacher per hour', 'bottom')],
    },
    { ...byId['62-matrix-rooms'], marks: [see(T('Computer Lab 1'), 'Each class / lab with its seats', 'right'), see((p) => p.locator('main').getByText('Almost full', { exact: true }).first(), 'Colour key: free, almost full, full', 'bottom')] },
    { ...byId['63-reports'], marks: [act(card('Fee collection'), 'Fee collection', 'bottom'), act(card('Defaulters and overdue ageing'), 'Defaulters and ageing', 'bottom'), act(card('Course profitability'), 'Course profitability', 'top')] },
    reuse('64-business', ['This month', 'Financial year (or other period)', 'Print']),
    reuse('65-builder', ['What to report on', 'List of rows', 'Or summary with totals', 'Add a condition', 'Save and run']),
    reuse('66-reminders', ['Planned reminders', 'Rules', 'By student']),
    { ...byId['67-teacher-reports'], marks: [act(tabBtn('By teacher and slot'), 'Report type', 'bottom'), act(F(/^From/), 'Period', 'bottom'), act((p) => p.locator('main').getByText('Show names').first(), 'Show the student names', 'right'), act(L('Print'), 'Print / CSV', 'bottom')] },

    // ---- 8 messages
    reuse('70-messages', ['New message', 'Waiting to be sent', 'Failed (with reason; resend)']),
    reuse('71-compose', ['Who: branch, programme, fee status, student status', 'Continue: write, preview, send']),
    { ...byId['72-templates'], marks: [act((p) => p.locator('main a').first(), 'Open a template to edit its wording', 'bottom'), see((p) => p.locator('main').getByText('اردو').first(), 'Each template in English and Urdu', 'bottom')] },
    reuse('73-rules', ['Add rule (e.g. 3 days before the due date)', 'Edit a rule; the switch turns it on / off']),
    reuse('74-providers', ['Send a test', 'Save settings (channels, quiet hours)']),

    // ---- 9 online registration and appointments
    reuse('80-online-settings', ['Online registration', 'Appointment booking', 'Course list', 'Fields on the registration form', 'Save settings']),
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
    { ...byId['95-cert-issued'], marks: [see((p) => p.getByText(/DEMO-\d+-\d+/).first(), 'Serial number of each certificate', 'left'), act((p) => p.getByText('Print', { exact: true }).first(), 'Print', 'right'), act((p) => p.getByText(/Go to issued certificates/).first(), 'All issued certificates', 'bottom')] },
    reuse('96-certificates', ['Issue certificates', 'Special certificate (workshop, award)']),
    reuse('97-cert-verify', ['Type the serial number to verify']),
    reuse('35-id-cards', ['Sample card', 'Design', 'Orientation']),

    // ---- 12 payroll and accounts
    reuse('a0-payroll', ['Make payroll (month)', { label: 'People and how they are paid', at: 'bottom' }, 'Absences', 'Reports']),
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
        marks: [act(B('Filters'), 'Filters: period, branch', 'bottom'), see((p) => p.locator('main tbody tr').first(), 'Income and expense by account', 'left'), see((p) => p.locator('main').getByText(/Net (profit|loss)/).first().locator('..'), 'Net profit (or loss) of the period', 'right'), act((p) => p.locator('main button:visible, main a:visible').filter({ hasText: /^Print$/ }), 'Print (PDF); CSV is next to it', 'bottom')],
    },

    // ---- 13 notifications and appearance
    reuse('b0-appearance', ['Light / dark / system', 'Language']),
    reuse('b1-notification-sounds', ['Play the success sound', 'Play the urgent sound', 'Mute these types']),
    { ...byId['b2-notifications'], marks: [see(T('New online booking'), 'New booking, registration, payment ...', 'left'), act(B('Mark all as read'), 'Mark all as read', 'top'), act(L('Sound and alerts'), 'Sound and alerts', 'top'), act(B('Filters'), 'Filters', 'top')] },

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
        marks: [act(tabAny('Timeline'), 'Timeline tab', 'right'), act((p) => p.locator('main [role=combobox]').first(), 'Show: status changes, payments, marks ...', 'top'), act((p) => p.locator('main a').filter({ hasText: 'Print history' }), 'Print history (A4 PDF)', 'bottom'), see((p) => p.locator('main').getByText(/Exams at school/).first().locator('..'), 'Each change with reason, who and when', 'right')] },
    { id: 'c5-lifecycle-report', user: OWNER, path: '/lifecycle', height: 1000,
        marks: [see(card('Active'), 'Students by status: active, frozen, completed ...', 'top'), see(T('Enrolments by status', true), 'Enrolments by status', 'left'), see(T('Left or returned'), 'Who left or came back, with reason', 'right'), see(T('Follow up: frozen or inactive'), 'Follow-up list: days since, expected back', 'left')] },
    { id: 'c6-my-classes', user: TEACHER, path: '/teaching', height: 1000,
        marks: [see(card('Pending work'), 'Pending work count', 'top'), act((p) => p.locator('main a, main button').filter({ hasText: /^Attendance$/ }).first(), "Mark attendance for today's class", 'left'), see(T('Pending', true), 'Pending: attendance, marks, retakes, endings', 'left'), act(L('My payslips'), 'My payslips', 'bottom')] },
    { id: 'c7-class', user: TEACHER, path: '/teaching', height: 900, act: async (p) => { await p.locator('main a[href*="/teaching/classes/"]').first().click(); await p.waitForLoadState('networkidle'); await p.waitForTimeout(900); },
        marks: [see((p) => p.locator('main').getByText(/^(Present today|Absent today|Late today|On leave today|Not marked)$/).first(), "Today's attendance", 'left'), act((p) => p.locator('main a, main button').filter({ hasText: /^Marks$/ }).first(), 'Enter marks', 'left')] },
    { id: 'c8-teacher-permissions', user: OWNER, path: '/teaching/permissions', height: 800, act: async (p) => { await p.locator('main').getByPlaceholder('Search').fill('Sir'); await p.waitForTimeout(800); },
        marks: [see((p) => p.locator('main').getByText(/@demo\.test$/).first().locator('..'), 'One card per teacher', 'left'), act((p) => p.locator('main [role=switch]').first(), 'Switch on or off (saved at once, logged)', 'right'), see((p) => p.locator('main').getByText(/^(Changed for this teacher|Role default)$/).nth(3), 'Role default, or changed for this teacher', 'right')] },
].map((s) => ({ ...s, marks: (s.marks ?? []).filter((m) => m.t) }));
