# Catalog, fees and calendar: user guide

Menu: **Academics** (setup checklist, courses, programmes, pace plans, rooms and slots, calendar) and **Fees** (fee rates, revisions, discounts, fee types, fee list).

## 1. Setup checklist
`/academics` lists the 11 steps a new institute needs (branches, courses, programmes, pace plans, rooms, time slots, fee types, fee rates, calendar, discounts, late fee). Each row opens the right screen.

![Setup](../screenshots/catalog/01-setup-d.png)

## 2. Courses, programmes, pace plans, rooms
- Add or edit in a small popup. Delete asks first; an item already in use is refused with a clear message.
- A programme is an ordered list of courses. Open it, drag rows or use the arrows, then **Save order**.

![Programme order](../screenshots/catalog/03-program-order-d.png)

## 3. Calendar
Year view with weekly off days (default Sunday), public, religious and custom holidays, for all branches or one. Tap a day to add or edit. **Load Pakistan holidays** adds the year; religious dates are marked *estimated, confirm after moon sighting* until you press **Confirm date**. Every change tells attendance and billing to re-check from that date.

![Calendar](../screenshots/catalog/06-calendar-d.png)

## 4. Fee rates
Each fee shows a timeline: past, current and scheduled prices. **Change price** starts a new price on a date and ends the old one the day before; two prices never overlap. A price already used on invoices can only be replaced by a new one, not edited.

![Rates](../screenshots/catalog/07-rates-d.png)

## 5. Fee revision (for example all courses 2500 to 3000)
Fees > Fee revisions > **Revise fees**.
1. **What changes**: all fees / fee type / programme / course; new amount or percent; optional "only fees currently at"; start date; branch.
2. **Who is affected**: new admissions only, also unissued invoices, also issued but unpaid invoices, or selected students; keep price-locked students unchanged.
3. **Preview**: every rate and invoice line, old, new, difference, totals. Nothing is written yet.
4. **Confirm** with a reason. Everything is applied in one transaction and audit-logged.

Open a revision and press **Undo this revision** to restore rates and amounts, as long as no affected invoice has been paid since.

![Preview](../screenshots/catalog/14-wizard-3-preview-d.png)

## 6. Discounts, late fees, fee list
- **Discounts**: percent or flat, valid dates, coupon code, usage limit, approval required.
- **Fee types** has a second tab for late-fee rules (effective-dated).
- **Fee list** is a read-only price list for a chosen date; Print gives A4 or black and white.

## Permissions
`catalog.view/manage`, `calendar.view/manage`, `fees.view`, `fees.rates.manage`, `fees.revise`, `fees.discounts.manage`. Owner and head office: all. Branch manager: view plus calendar manage. Accountant: fees view. Receptionist: view only.
