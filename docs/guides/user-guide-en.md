# IMS User Guide

**Institute Management System: admissions, fees, classes, certificates, payroll and accounts in one place.**

This guide shows each role how to do its daily work, step by step, with annotated screenshots. Printable version:
[user-guide-en.pdf](user-guide-en.pdf) (A4). Urdu version: [urdu/user-guide.md](urdu/user-guide.md).

## How to read the pictures

Every screenshot carries numbered call-outs, explained in the **legend** printed under it. Two kinds of call-out:

| Mark | Meaning | How it looks (also in black and white) |
|---|---|---|
| **Do** | Click, type or choose here | Solid frame, solid arrow, **filled round** number badge |
| **See** | Read this: a total, a status, a result | Dashed frame, dashed arrow, **white square** number badge |

In the steps, `[2]` means call-out 2 of the picture above. Menu paths are written **Menu → Page**; button names are in **bold**.
Screens show the demo institute (`php artisan ims:demo`); your names and amounts will differ.

## Quick start: first day in ten steps

| # | Who | Do this | Where |
|---|---|---|---|
| 1 | IT / super admin | Install, run `php artisan ims:install`, start the scheduler and queue worker | [1.1](#install) |
| 2 | Owner | Sign in, check **Settings & Admin → Institute** (name, short name, logo) | [2.1](#institute) |
| 3 | Owner | Add branches, then staff users with their roles | [2.2](#branches), [2.3](#users) |
| 4 | Owner | Follow **Academics → Setup checklist**: courses, programmes, rooms, time slots | [2.6](#checklist), [3](#academics) |
| 5 | Owner | Fee rates; load the holidays in **Calendar** | [4.1](#fee-rates), [3.5](#calendar) |
| 6 | Receptionist | **Students → New admission** (photo from the camera) | [5.2](#admission) |
| 7 | Receptionist | **Enrol**: programme, pace, seat, discounts, schedule, first fee | [5.4](#enrol) |
| 8 | Receptionist | Print the receipt and the schedule | [5.4](#enrol) |
| 9 | Accountant | Evening: expenses in **Money out**, then **Day cash book → Close the day** | [12](#accounts) |
| 10 | Owner | Weekly: business report, capacity report, copy the backup off the server | [13](#reports), [15](#backups) |

## Roles and what they can do

IMS ships with these roles. Each user can hold several roles in one or more branches; the owner can copy a role and
change single permissions (**Settings & Admin → Roles & permissions**). Menus show only what a role is allowed to use.

| Area (permissions) | Owner | Head office admin | Branch manager | Receptionist | Accountant | Teacher | Certificate officer | Viewer |
|---|---|---|---|---|---|---|---|---|
| Branches, users, roles, settings | Full | Full (no institute profile) | Own branch users | — | — | — | — | — |
| Students, admission, enrolment | Full | Full | Full | All but delete / export | View | View own | View | View |
| Fee rates, discounts, revisions | Full | Full | View | View | View | — | — | View |
| Collect fees, receipts, day book | Full | Full | Full | Collect; view day book | Full | — | — | View |
| Invoices, defaulters, reminders | Full | Full | Full | Most | Most | — | — | View |
| Online pages, inquiries, appointments | Full | Full | Full | Review and book | — | — | — | — |
| Offers and coupons | Full | Full | Full | Send | — | — | — | — |
| Messages (WhatsApp, SMS, e-mail) | Full | Full | Full | Send | Fee messages | — | — | — |
| Attendance and marks | Full | Full | Full | Attendance, marks | — | Own classes | Full | — |
| Student status: freeze, re-join, drop, complete | Full | Full | Full | Full | View report | — | — | View report |
| Teacher portal (My classes) / teacher switches | Both | Switches | Switches | — | — | My classes | — | — |
| Certificates | Full | Full | Full | View, verify | — | — | Full | View |
| Payroll | Full | Full | View, approve | — | View, pay | Own payslips | — | — |
| Accounting | Full | Full | View | — | Vouchers, reports (no month closing) | — | — | — |
| Reports | All 11 | All 11 | 10 of 11 | 3 | 9 | 2 | — | 4 |
| Audit log | Yes | Yes | Yes | — | — | — | — | — |

The **platform super admin** is not an institute role: it is the person with server access who installs, creates
institutes and takes backups ([chapter 1](#start), [chapter 15](#backups)). In total there are 108 separate permissions.

## Keyboard shortcuts

| Keys | Action |
|---|---|
| `Ctrl K` (Mac: `Cmd K`) or `/` | Search screens and actions: type "collect", "new admission", a student's name |
| `Ctrl B` | Collapse or expand the left menu |
| `↑` `↓` then `Enter` | Move through search results and open one |
| `Esc` | Close a window, menu or search |
| `Tab` / `Shift Tab` | Next / previous field in a form; `Enter` on **Continue** moves to the next step |

---

<a id="start"></a>
## 1. Getting started

<a id="install"></a>
### 1.1 Install (super admin, once)

On the server (Linux with PHP 8.3+, PostgreSQL 16+, Node 20+). Full details: [installation.md](../installation.md).

```bash
git clone https://github.com/alimarchal/ims.git /var/www/ims && cd /var/www/ims
cp .env.example .env && composer install --no-dev -o
sudo -u postgres createdb -O ims -E UTF8 -T template0 ims
php artisan ims:install --company="Your Institute" --short-name=YI --city=Muzaffarabad \
  --owner-name="Owner" --owner-email=owner@example.com --owner-password='a-strong-password' --with-catalog
npm ci && npm run build && php artisan optimize
```

1. `ims:install` checks the requirements, creates the tables, roles and permissions, the first institute, its head-office branch, the owner login and the accounting books.
2. Set `APP_URL` in `.env` to the address people use (QR codes and public links are built from it).
3. Start the **scheduler** (cron, every minute) and the **queue worker**. Without them invoices are not issued on their date, reminders are not sent and backups do not run.
4. Run `php artisan ims:doctor`: it must show `0 failed`.

**Start with an empty institute.** After a trial, one command removes everything and sets IMS up ready for the first student:

```bash
php artisan migrate:fresh --seed --empty
```

It **wipes the whole database**, so take a backup first ([chapter 15](#backups)). Roles, form lists, courses, fee rates, rooms,
holidays and the books are loaded; students, invoices, receipts and payroll are not. Check the prices before the first admission.
Your own names go into the same job with `php artisan ims:fresh --empty --company="…" --short-name=… --city=… --owner-email=…`.
Without a password, a temporary one is printed once.

IMS needs no internet inside the office: fonts and scripts are on your server. Internet is needed only for WhatsApp/SMS/e-mail and the public forms.

### 1.2 Sign in

![Sign-in page](../screenshots/guide-en/01-login.png)

<!-- legend:01-login -->
Legend: **1** Type your e-mail address · **2** Type your password · **3** Sign in · **4** Switch the language (English / Urdu)
<!-- /legend -->

1. Type your e-mail [1] and password [2], then **Sign in** [3].
2. Change the language here [4] or later from the top bar.
3. Forgot the password? **Forgot password?** sends a link, or the owner sets a temporary one in **Users**.

### 1.3 The dashboard and the top bar

![Owner dashboard](../screenshots/guide-en/02-dashboard-owner.png)

<!-- legend:02-dashboard-owner -->
Legend: **1** Switch branch, or All branches (head office) · **2** Search screens and actions (Ctrl K) · **3** Language: English / اردو · **4** (see) Notifications (red dot = unread) · **5** Find a student, invoice, receipt or certificate · **6** (see) Menu: shows only what your role may use
<!-- /legend -->

- Head office users switch branch or choose **All branches** [1] to see totals of the whole institute.
- `Ctrl K` [2] finds any screen or action; [5] finds any student, invoice, receipt or certificate.
- The bell [4] shows new online forms, payments and alerts ([chapter 14](#notifications)).

Each role sees its own dashboard:

![Receptionist dashboard](../screenshots/guide-en/03-dashboard-reception.png)

<!-- legend:03-dashboard-reception -->
Legend: **1** (see) Today's admissions · **2** (see) Cash collected today (yours below) · **3** (see) Overdue fees and invoices · **4** (see) Students to call, oldest due first · **5** (see) Classes that start today
<!-- /legend -->

![Teacher dashboard](../screenshots/guide-en/04-dashboard-teacher.png)

<!-- legend:04-dashboard-teacher -->
Legend: **1** (see) Your classes today · **2** (see) Students you teach today · **3** (see) Time, course, room and students of each class
<!-- /legend -->

Teachers also have **My classes** with their pending work ([chapter 16.7](#lifecycle)).

The whole system also runs in Urdu, right to left, and on phones:

![Dashboard in Urdu](../screenshots/guide-en/05-dashboard-urdu.png)

<!-- legend:05-dashboard-urdu -->
Legend: **1** Language switch: the whole app turns right-to-left
<!-- /legend -->

![Phone layout](../screenshots/guide-en/06-phone-dashboard.png)

<!-- legend:06-phone-dashboard -->
Legend: **1** Bottom bar: the main tasks one tap away · **2** Full menu
<!-- /legend -->

---

<a id="admin"></a>
## 2. Institute set-up (owner, head office admin, branch manager)

<a id="institute"></a>
### 2.1 Institute profile

**Settings & Admin → Institute**

![Institute profile](../screenshots/guide-en/16-company.png)

<!-- legend:16-company -->
Legend: **1** Full name of the institute (printed on receipts and certificates) · **2** Short name (certificate serial numbers start with it) · **3** Phone number
<!-- /legend -->

1. Enter the full name [1], short name [2] and phone [3]; add address and logo below.
2. **Save**. Receipts, certificates, ID cards and messages use these details.

<a id="branches"></a>
### 2.2 Branches

**Settings & Admin → Branches**

![Branches](../screenshots/guide-en/10-branches.png)

<!-- legend:10-branches -->
Legend: **1** New branch · **2** Open a branch to edit address, phone, bank · **3** (see) Branches page in the menu
<!-- /legend -->

1. **New branch** [1]: name and code (e.g. `GD`). The code starts admission, invoice and receipt numbers (`GD-26-00001`).
2. Open a branch [2] to set its address, phone and bank account.

Each branch has its own numbering, cash book and ledger. Head office sees all branches together.

<a id="users"></a>
### 2.3 Staff users

**Settings & Admin → Users → New user**

![New user](../screenshots/guide-en/11-users-new.png)

<!-- legend:11-users-new -->
Legend: **1** Name, e-mail and phone · **2** Language of this user · **3** Role(s) and branches · **4** Create (blank password = one-time temporary password)
<!-- /legend -->

1. Name, e-mail and phone [1]; the user's language [2].
2. Tick the role(s) and the branches where the user works [3].
3. **Create** [4]. Leave the password empty and IMS shows a temporary password once; the user changes it at first sign-in.

To stop a user, open the user and switch **Active** off. Their history stays.

### 2.4 Roles and permissions

**Settings & Admin → Roles & permissions**

![Roles](../screenshots/guide-en/12-roles.png)

<!-- legend:12-roles -->
Legend: **1** New role · **2** Open a role to see its permissions
<!-- /legend -->

![Permissions of a role](../screenshots/guide-en/13-role-matrix.png)

<!-- legend:13-role-matrix -->
Legend: **1** Search permissions · **2** Only granted: hide the rest · **3** Select all in a group · **4** Make a copy of this role
<!-- /legend -->

1. Open a role [2]; search a permission [1] or show only granted ones [2].
2. Tick single permissions, or **Select all** in a group [3].
3. To make a variant (e.g. "Senior receptionist"), use **Make a copy** [4] and change it. Default roles can always be reset.

Every change of roles is written to the audit log ([2.7](#audit)).

### 2.5 General settings

**Settings & Admin → All settings** shows every settings page as a card.

![All settings](../screenshots/guide-en/18-settings-hub.png)

<!-- legend:18-settings-hub -->
Legend: **1** Search: discount, document, logo ... · **2** Open a settings page · **3** Straight to one part of a page
<!-- /legend -->

Type what you want to change [1] ("discount", "logo", "CNIC"), or open a card [2]. The blue links [3] go straight to one part of a page.

**Settings & Admin → General settings**

![General settings](../screenshots/guide-en/14-settings.png)

<!-- legend:14-settings -->
Legend: **1** Applies to: whole institute or one branch · **2** Weekly off days · **3** First month of the financial year · **4** Save · **5** Discounts typed at the desk: on or off
<!-- /legend -->

1. **Applies to** [1]: the whole institute, or one branch (a branch value overrides the institute value).
2. Weekly off days [2], first month of the financial year [3] (July in Pakistan), currency, time zone, date format.
3. **Allow manual discount** [5]: on, a manager may type a discount while enrolling ([5.4](#enrol)); off, only the ready discount schemes are used. The highest percent is set below it.
4. **Save** [4].

**Settings & Admin → Form lists**: the choices offered on the admission and enrolment forms.

![Form lists](../screenshots/guide-en/19-form-lists.png)

<!-- legend:19-form-lists -->
Legend: **1** Choose a list · **2** Add a value · **3** Move up or down (order in the forms) · **4** Edit, or switch off · **5** Show the values that are switched off
<!-- /legend -->

1. Choose a list [1]: districts, qualifications, phone networks, admission types, computer knowledge, referral sources, document types, certificate required, concession reasons, student statuses, blood groups.
2. **Add value** [2] in English and Urdu; the arrows [3] change the order in the forms; the pencil [4] renames.
3. Nothing is deleted: a value you no longer want is switched off. Students who have it keep it, and **Inactive** [5] shows it again.

<a id="checklist"></a>
### 2.6 Setup checklist

**Academics → Setup checklist** lists everything a new institute needs before the first admission, in order. Each step turns green when done; "Ready for admissions" appears at the top when all required steps are complete.

![Setup checklist](../screenshots/guide-en/15-setup-checklist.png)

<!-- legend:15-setup-checklist -->
Legend: **1** (see) Branches · **2** (see) Courses · **3** (see) Fee rates · **4** (see) Calendar
<!-- /legend -->

<a id="audit"></a>
### 2.7 Audit log

**Settings & Admin → Audit log**: who did what and when (sign-ins, payments, voids, enrolments, fee changes, role changes). Entries cannot be edited or deleted.

![Audit log](../screenshots/guide-en/17-audit.png)

<!-- legend:17-audit -->
Legend: **1** (see) Counts of today: actions, people, sign-ins, sensitive actions · **2** Search a person, record or reason · **3** Filters: who, what, branch, dates · **4** Click a row for the full details · **5** Export (CSV)
<!-- /legend -->

The counters [1] show today's actions, people, sign-ins and sensitive actions (such as voids). Search a person, record or reason [2] or
use **Filters** [3]. Every line is a plain sentence; click it [4] for the values before and after. **Export** [5] gives a CSV file.

---

<a id="academics"></a>
## 3. Courses, programmes, rooms and calendar (owner, branch manager)

### 3.1 Courses

**Academics → Courses**

![Courses](../screenshots/guide-en/20-courses.png)

<!-- legend:20-courses -->
Legend: **1** New course · **2** Filters, columns, saved views, export and print
<!-- /legend -->

**New course** [1]: name, code, hours, category. Every list in IMS has the same bar [2]: search, **Filters**, **Views** (saved filters), **Columns**, export (CSV) and print. Each filter you set appears as a chip under the bar; click its × to remove it, or **Clear all**. Dropdowns in forms can be searched: open one and type. Big catalogues: **Academics → Import / export** (CSV).

### 3.2 Programmes

A programme is a set of courses sold together, e.g. "Certificate in IT" = MS Word + Excel + PowerPoint.

![Programme](../screenshots/guide-en/21-program.png)

<!-- legend:21-program -->
Legend: **1** How the courses run (one at a time by default)
<!-- /legend -->

**How the courses run** [1]: by default *one course at a time*: course 2 starts in the same time slot when course 1 ends. Duration follows the pace: about one month per course at 1 hour a day, half at 2 hours, a quarter at 4 hours.

### 3.3 Pace plans

**Academics → Pace plans**: hours per day (1, 2, 3, 4). Pace sets the length of each course and its fee schedule.

![Pace plans](../screenshots/guide-en/27-pace-plans.png)

<!-- legend:27-pace-plans -->
Legend: **1** New pace plan · **2** (see) Hours per day; sets the length of each course
<!-- /legend -->

### 3.4 Rooms, labs and time slots

**Academics → Rooms & slots**

![Rooms and time slots](../screenshots/guide-en/22-rooms.png)

<!-- legend:22-rooms -->
Legend: **1** New room (name, type, seats) · **2** Room rules: which course in which room · **3** Time slots of the day
<!-- /legend -->

1. **New room** [1]: name, type, seats (e.g. Lab 1, 20 computers).
2. **Room rules** [2]: which courses may use which room.
3. **Time slots** [3]: the class hours of the day.

**Deactivate instead of delete.** Courses, programmes, pace plans, rooms, time slots, fee types and discounts are not deleted. **Deactivate** first tells you who still uses the item:

![Deactivate a room](../screenshots/guide-en/28-deactivate.png)

<!-- legend:28-deactivate -->
Legend: **1** (see) Who still uses it; nothing they have is changed · **2** Deactivate (Activate brings it back)
<!-- /legend -->

The students keep what they have [1]; after **Deactivate** [2] the item is no longer offered to new students. **Activate** brings it back at any time.

A full room or slot cannot be booked: enrolment checks the free seats over the whole course period, so capacity is always right.

<a id="calendar"></a>
### 3.5 Calendar and holidays

**Academics → Calendar**

![Calendar](../screenshots/guide-en/23-calendar.png)

<!-- legend:23-calendar -->
Legend: **1** Load the national holidays · **2** Add a holiday · **3** Weekly off days
<!-- /legend -->

1. **Load Pakistan holidays** [1] adds public and religious holidays for the year in one click.
2. **Add holiday** [2] for your own closures; **Weekly off days** [3].

Religious dates are estimates: confirm each after moon sighting. Class dates and fee due dates move past holidays automatically.

---

<a id="fees"></a>
## 4. Fees, revisions, discounts and offers (owner, accountant)

<a id="fee-rates"></a>
### 4.1 Fee rates

**Fees & Billing → Set fee rates**

![Fee rates](../screenshots/guide-en/24-fee-rates.png)

<!-- legend:24-fee-rates -->
Legend: **1** Revise fees (many at once) · **2** New rate · **3** Change one price from a date
<!-- /legend -->

1. **New rate** [2]: fee type (registration, tuition, exam, certificate), course or programme, pace, branch (optional), amount, start date.
2. **Change price** [3] sets a new price from a future date. Past, current and scheduled prices stay visible; old invoices keep their old price.

### 4.2 Fee revision (many prices at once)

**Set fee rates → Revise fees**, or **Fees & Billing → Fee increase / change**

![Fee revision](../screenshots/guide-en/25-fee-revision.png)

<!-- legend:25-fee-revision -->
Legend: **1** (see) Four steps: what, who, preview, confirm · **2** New amount · **3** Or a percent change · **4** Continue
<!-- /legend -->

1. Step 1 [1]: which fees change (all, by fee type, programme or course).
2. New amount [2] or percent change [3], effective date, branch. **Continue** [4].
3. Step 2: new students only, or also existing students' future instalments.
4. Step 3 previews every changed line; step 4 confirms with a reason. Nothing changes before confirmation, and a revision can be undone. Report: **Reports → Fee revision impact**.

### 4.3 Discounts, scholarships and coupon codes

**Fees & Billing → Discount schemes**

![Discounts](../screenshots/guide-en/26-discounts.png)

<!-- legend:26-discounts -->
Legend: **1** New discount or scholarship · **2** (see) Coupon code typed on the form
<!-- /legend -->

1. **New discount** [1]: amount or percent, fee types, validity, usage limit, optional coupon code [2].
2. **Needs approval**: a manager approves before it applies.
3. Discounts do not add up: on each fee line the single best discount applies.
4. A one-time discount for one student is typed while enrolling: see **Manual discount** in [5.4](#enrol).

<a id="offers"></a>
### 4.4 Offers and coupon cards

**Fees & Billing → Offers & coupons**

![Offers and coupons](../screenshots/guide-en/57-promotions.png)

<!-- legend:57-promotions -->
Legend: **1** New offer · **2** Send the offer by WhatsApp / SMS / e-mail · **3** Performance report · **4** (see) An offer with its shared coupon code
<!-- /legend -->

1. **New offer** [1]: e.g. "20 % off registration until 31 March", fee types, branches, programmes, card design.
2. **Send offer** [2]: to students, inquiries or contacts by WhatsApp, SMS or e-mail, each with a personal or shared coupon code.
3. **Performance report** [3]: people reached, codes used, discount given, fees billed.

Printed coupon cards carry a QR code that opens the online registration form with the code filled in. A code is checked live on the form and at enrolment (validity, branch, programme, one use per student).

---

<a id="reception"></a>
## 5. Admission and enrolment (receptionist)

### 5.1 Students list

**Students → Students**

![Students](../screenshots/guide-en/30-students.png)

<!-- legend:30-students -->
Legend: **1** New admission · **2** Search: name, mobile, admission no., CNIC · **3** Filters · **4** Export (CSV) · **5** Print
<!-- /legend -->

**New admission** [1]; search by name, mobile, admission number or CNIC [2]; **Filters** [3] (branch, status, district); export [4]; print [5].
The buttons under the search (Applicant, Active, Frozen ...) show one status with one click. Tick students to change the status of many at once ([16.4](#lifecycle)).

<a id="admission"></a>
### 5.2 New admission in five short steps

**Step 1: the student**

![Admission step 1](../screenshots/guide-en/31-admission-person.png)

<!-- legend:31-admission-person -->
Legend: **1** (see) Step 1 of 5: the student · **2** First and last name · **3** Gender · **4** CNIC / B-form (format checked) · **5** Continue
<!-- /legend -->

1. Name [2] and gender [3]. CNIC / B-form [4] is formatted as `00000-0000000-0` and checked.
2. **Continue** [5].

**Step 2: contacts**

![Admission step 2](../screenshots/guide-en/32-admission-contacts.png)

<!-- legend:32-admission-contacts -->
Legend: **1** (see) Step 2: contacts · **2** Mobile (format and network detected) · **3** WhatsApp / SMS consent · **4** Add another mobile · **5** Continue
<!-- /legend -->

1. Mobile number [2]: formatted as `0300-1234567`; the network is detected.
2. Switch on WhatsApp / SMS [3] only if the student agrees to receive messages. **Add mobile** [4] for father, mother.
3. **Continue** [5]. Step 3 adds guardians and an emergency contact.

**Step 4: photo from the camera**

![Admission photo](../screenshots/guide-en/33-admission-photo.png)

<!-- legend:33-admission-photo -->
Legend: **1** (see) Keep the face inside the frame · **2** Capture · **3** Or upload a file · **4** Switch camera
<!-- /legend -->

1. Click **Take photo**, keep the face in the frame [1], **Capture** [2].
2. No camera? **Upload instead** [3]. Phones and tablets: **Switch camera** [4].
3. Step 5: check everything and **Save**. If the same mobile or CNIC already exists, IMS warns before creating a duplicate.

The browser allows the camera only on HTTPS or `localhost`.

### 5.3 Student profile

![Student profile](../screenshots/guide-en/34-student-profile.png)

<!-- legend:34-student-profile -->
Legend: **1** More: profile PDF, ID card, status, transfer · **2** Enrolments & fees · **3** Documents · **4** Enrol in a programme · **5** Change status: freeze, inactive, re-join ...
<!-- /legend -->

1. **More** [1]: admission form PDF, ID card, send the profile by WhatsApp / e-mail, transfer to another branch.
2. **Enrolments & fees** [2]: courses, schedules and fees; **Documents** [3]: scanned CNIC, results.
3. **Enrol** [4] starts an enrolment. "Due now" and "Paid" under the photo show the balance at a glance.
4. **Change status** [5]: freeze, inactive, re-join, drop, completed ([chapter 16](#lifecycle)).

**Edit** (at the top) opens the same five steps as a new admission:

![Edit a student](../screenshots/guide-en/36-student-edit.png)

<!-- legend:36-student-edit -->
Legend: **1** The same five steps as an admission; click any step · **2** Applied for: search and add programmes · **3** Save changes from any step · **4** Or go on to the next step
<!-- /legend -->

Go to any step by clicking it [1]. **Applied for** [2]: search the programmes the student is interested in; they are ticked on the printed admission form (enrolment is separate). **Save changes** [3] saves from any step; **Continue** [4] goes to the next one.

<a id="enrol"></a>
### 5.4 Enrolment: programme, seat, fees

**Step 1: programme**

![Enrolment step 1](../screenshots/guide-en/40-enrol-program.png)

<!-- legend:40-enrol-program -->
Legend: **1** (see) The student · **2** Choose the programme · **3** Continue
<!-- /legend -->

Pick the student [1] (or arrive from the profile), choose the programme [2], **Continue** [3].

**Step 2: time and seat**

![Enrolment step 2](../screenshots/guide-en/41-enrol-seat.png)

<!-- legend:41-enrol-seat -->
Legend: **1** Pace: regular, fast track, crash · **2** Joining date · **3** Click a free hour (number = free seats) · **4** Or assign the seat later · **5** (see) Counter: hours chosen of the hours needed
<!-- /legend -->

1. Pace [1] and joining date [2]; Sundays and holidays are skipped.
2. Click a free hour [3]: the number is the free seats for the whole course period (green free, amber almost full, grey full). Rooms that do not suit the course are locked, with the reason.
3. The pace decides how many hours are needed. At 2 hours a day one click ticks two hours in a row, and the counter [5] shows "2 of 2 hours selected". Or **Assign seat later** [4].

The hours need not be next to each other, e.g. 10:00 and 15:00:

![Hours that are apart](../screenshots/guide-en/47-enrol-hours-apart.png)

<!-- legend:47-enrol-hours-apart -->
Legend: **1** Click a ticked hour again to untick it · **2** Click another hour, not next to the first · **3** (see) The number of hours is right
<!-- /legend -->

Click a ticked hour again to untick it [1], then click the hour you want [2]. The counter [3] must show the full number before you continue.

**Step 3: discounts**

![Enrolment step 3](../screenshots/guide-en/42-enrol-discounts.png)

<!-- legend:42-enrol-discounts -->
Legend: **1** Tick a discount that applies · **2** Type a coupon code and check it · **3** Price lock for the whole programme · **4** Extra fees (board, exam)
<!-- /legend -->

Tick a discount [1] or type a coupon code and **Check** [2]. **Price lock** [3] fixes today's prices for the whole programme. Add **Extra fees** [4] (board, exam).

**Manual discount** (owner or manager): a discount for this one student.

![Manual discount](../screenshots/guide-en/48-enrol-manual-discount.png)

<!-- legend:48-enrol-manual-discount -->
Legend: **1** (see) Manual discount: percent or amount · **2** Switch to an amount in rupees · **3** Or press a ready percent · **4** Reason (or write a note) · **5** (see) New total at once
<!-- /legend -->

1. In **Manual discount** [1] press a ready percent [3], or switch to an amount in rupees [2]. Choose whether it counts once on the whole fee or on every course.
2. Choose the concession reason or write a note [4]: without one the enrolment does not go on. The new total [5] shows at once.

A receptionist sees "Ask a manager" here. The box appears only while **Allow manual discount** is on in **General settings** ([2.5](#admin)). A manual discount does not add up with others: the better one counts.

**Step 4: schedules**

![Enrolment step 4](../screenshots/guide-en/43-enrol-schedule.png)

<!-- legend:43-enrol-schedule -->
Legend: **1** (see) Course schedule: dates of each course · **2** (see) Fee schedule: date and amount of each instalment
<!-- /legend -->

Check the course schedule [1] (each course after the other) and the fee schedule [2] (date and amount of each instalment, with the discount in its own column). Future invoices are created automatically on their issue date.

**Step 5: payment**

![Enrolment step 5](../screenshots/guide-en/44-enrol-payment.png)

<!-- legend:44-enrol-payment -->
Legend: **1** First fee now · **2** Or another amount · **3** Payment method · **4** Confirm enrolment
<!-- /legend -->

1. **First fee** [1] or **Other amount** [2] (more becomes advance; **Pay later** is possible).
2. Method [3]: cash, bank transfer, cheque, JazzCash, Easypaisa ... For bank and cheque write the reference number. A photo of the slip or cheque can be added under **Attachment** (optional).
3. **Confirm enrolment** [4].

![Enrolment saved](../screenshots/guide-en/45-enrol-done.png)

<!-- legend:45-enrol-done -->
Legend: **1** Receipt for an 80 mm thermal printer · **2** Receipt on A4 · **3** Print the schedule for the student
<!-- /legend -->

Print the receipt on a thermal printer [1] or A4 [2], and the schedule [3] for the student.

Enrolment, invoices, receipt and ledger entries are saved in **one database transaction**: either everything is saved or nothing is, so there are never half records. A double click on **Confirm** cannot enrol twice.

![Enrolment details](../screenshots/guide-en/46-enrolment-show.png)

<!-- legend:46-enrolment-show -->
Legend: **1** Print schedule · **2** Statement of this enrolment
<!-- /legend -->

From the enrolment: **Print schedule** [1] and **Statement** [2] (every invoice and payment of this enrolment).

---

<a id="collections"></a>
## 6. Collecting fees (receptionist, accountant)

### 6.1 Collect a fee

**Fees & Billing → Collect fee**

![Collect fee](../screenshots/guide-en/50-collect.png)

<!-- legend:50-collect -->
Legend: **1** Find the student · **2** (see) What is due · **3** Oldest first, or choose amounts · **4** Amount received · **5** Payment method · **6** Receive payment · **7** Photo of the slip or cheque (optional)
<!-- /legend -->

1. Find the student [1] (name, admission no., phone, CNIC). What is due [2] is listed, overdue first.
2. **Oldest first** [3] pays the oldest fee first, or **Choose amounts** to pick lines.
3. Amount [4] and method [5]. For a bank transfer or cheque write the reference and, if you like, add a photo of the slip [7] (JPG, PNG, WebP or PDF, up to 5 MB).
4. **Receive payment** [6]. Print the receipt or send it by WhatsApp. A slip can also be added later on the receipt's page.

Overpayment is kept as advance and used on the next invoice.

### 6.2 Today desk

**Fees & Billing → Today: fees to collect**: who should pay today and whom to call.

![Today desk](../screenshots/guide-en/51-today-desk.png)

<!-- legend:51-today-desk -->
Legend: **1** Group by teacher, class, time or programme · **2** Overdue only · **3** Call · **4** WhatsApp with a ready message · **5** Remind · **6** Will pay on (promise date) · **7** Collect · **8** Collection sheet (A4)
<!-- /legend -->

1. Group by teacher, class, time or programme [1]; show **Overdue** only [2].
2. Per student: **Call** [3], **WhatsApp** with a ready message [4], **Remind** [5], **Will pay on** [6] (promise date: the student leaves the list until then), **Collect** [7].
3. **Collection sheet** [8] prints today's list on A4 with tick boxes.

### 6.3 Reminders to many students

Tick students (or **Select all on this page**) and press **Remind**:

![Send reminders](../screenshots/guide-en/58-remind-dialog.png)

<!-- legend:58-remind-dialog -->
Legend: **1** Channel (count = students who agreed) · **2** Send
<!-- /legend -->

![Reminders queued](../screenshots/guide-en/59-remind-sent.png)

<!-- legend:59-remind-sent -->
Legend: **1** (see) Last reminder shown on each student
<!-- /legend -->

Only students who agreed to that channel receive it [1], and each student gets at most one reminder per day.

### 6.4 Daily fee print (by class hour)

**Fees & Billing → Daily fee print**: every invoice and receipt of one day, grouped by class hour.

![Daily fee print](../screenshots/guide-en/52-fee-day.png)

<!-- legend:52-fee-day -->
Legend: **1** Previous / next day · **2** Due or paid · **3** One hour or all hours · **4** Print all · **5** Send to students
<!-- /legend -->

Pick the day [1], due or paid [2], one hour or all [3]; **Print all** [4] (A4, thermal or list) or **Send to students** [5] by WhatsApp.

To print only some students, tick them:

![Print the ticked students](../screenshots/guide-en/5a-fee-day-print.png)

<!-- legend:5a-fee-day-print -->
Legend: **1** Tick the students · **2** Print the ticked ones · **3** A4 pages · **4** 80 mm thermal slips, one per document · **5** One A4 list with tick boxes
<!-- /legend -->

Tick the students [1] and press **Print** [2]. Choose A4 pages [3], 80 mm slips for the thermal printer [4], or one A4 list with tick boxes [5]. Everything comes in one file, so you print once.

### 6.5 Invoices and receipts

**Fees & Billing → Fee invoices**

![Invoices](../screenshots/guide-en/53-invoices.png)

<!-- legend:53-invoices -->
Legend: **1** Filters: status, dates, branch · **2** Search an invoice or student · **3** (see) Scheduled: issued on its date automatically
<!-- /legend -->

*Scheduled* invoices [3] are issued automatically on their date; late fines are added by the late-fee rule. Filter by status, date or branch [1].

**Fees & Billing → Receipts**, open a receipt:

![Receipt](../screenshots/guide-en/54-receipt.png)

<!-- legend:54-receipt -->
Legend: **1** Print · **2** Send by WhatsApp / e-mail · **3** Void (reason required)
<!-- /legend -->

**Print** [1], **Send** [2]. A wrong receipt is **Void**ed [3] with a reason: it is never deleted; a reversing entry is posted and the invoice opens again. The slip or cheque photo of the payment is under **Attachments**. Invoices, receipts, timetables and reports all print with the same letterhead of your institute.

### 6.6 Day book and closing the day

**Fees & Billing → Day cash book**

![Day book](../screenshots/guide-en/55-daybook.png)

<!-- legend:55-daybook -->
Legend: **1** Close the day (count the cash drawer)
<!-- /legend -->

Totals by method and by cashier. At the end of the day count the drawer and **Close the day** [1]; the difference (if any) is recorded.

### 6.7 Defaulters

**Fees & Billing → Defaulters**

![Defaulters](../screenshots/guide-en/56-defaulters.png)

<!-- legend:56-defaulters -->
Legend: **1** Filters: days late, branch, programme · **2** More actions per student · **3** Export
<!-- /legend -->

Filter by days late, branch or programme [1]; per student actions [2] (call, remind, promise); export [3].

---

<a id="online"></a>
## 7. Online registration, appointments and inquiries

Public pages let people register or book a visit from a Facebook post, a WhatsApp status or a printed QR poster.
Every online form arrives as **Pending**: nobody becomes a student until staff approve.

### 7.1 Turn the public pages on

**Settings & Admin → Public pages** (owner, branch manager)

![Public pages](../screenshots/guide-en/80-online-settings.png)

<!-- legend:80-online-settings -->
Legend: **1** Online registration · **2** Appointment booking · **3** Course list · **4** Fields on the registration form · **5** Save settings
<!-- /legend -->

1. Switch on **Online registration** [1], **Appointment booking** [2] and the **Course list** [3].
2. Choose the form fields [4] (CNIC, city, preferred time, coupon, photo), then **Save settings** [5]. Below: visit types, opening hours, daily limits.

### 7.2 Campaign links (Facebook, WhatsApp, posters)

**Messages → Campaign links**

![Campaign links](../screenshots/guide-en/81-online-links.png)

<!-- legend:81-online-links -->
Legend: **1** New campaign link · **2** Copy the short link · **3** Copy WhatsApp text · **4** QR & poster · **5** Pause
<!-- /legend -->

1. **New link** [1]: one short link per campaign (e.g. "Facebook December"), with optional coupon and expiry.
2. Copy the link [2] or a ready WhatsApp text [3]; print a **QR & poster** [4]; **Pause** [5] when the campaign ends.

Each link counts visits and forms, so you see which campaign brings students.

### 7.3 What the visitor sees (phone)

![Public registration form](../screenshots/guide-en/82-public-register.png)

<!-- legend:82-public-register -->
Legend: **1** (see) Public form opened from the campaign link
<!-- /legend -->

![Registration filled](../screenshots/guide-en/83-public-register-filled.png)

<!-- legend:83-public-register-filled -->
Legend: **1** Full name · **2** Gender · **3** Mobile number
<!-- /legend -->

![Registration received](../screenshots/guide-en/84-public-register-sent.png)

<!-- legend:84-public-register-sent -->
Legend: **1** (see) Saved as pending (under review) · **2** (see) Reference number to check the status
<!-- /legend -->

Name, gender and mobile are required. After sending, the visitor gets a reference number to check the status later. Anti-spam: after a few forms from one connection the page asks a small sum; forms sent faster than a human can type are refused.

![Booking a visit](../screenshots/guide-en/85-public-book.png)

<!-- legend:85-public-book -->
Legend: **1** Day (holidays closed) · **2** Time (places left shown)
<!-- /legend -->

![Visit booked](../screenshots/guide-en/86-public-book-done.png)

<!-- legend:86-public-book-done -->
Legend: **1** (see) Visit booked · **2** Visitor can change the time · **3** or cancel
<!-- /legend -->

Closed days are greyed out [1]; each time shows the places left [2]. The visitor can change or cancel the visit from the link.

### 7.4 Approve online registrations

**Students → Online registrations**

![Online registrations](../screenshots/guide-en/87-online-inbox.png)

<!-- legend:87-online-inbox -->
Legend: **1** Registrations · **2** Bookings · **3** (see) Pending count · **4** Open a registration
<!-- /legend -->

![Review a registration](../screenshots/guide-en/88-online-review.png)

<!-- legend:88-online-review -->
Legend: **1** Approve & admit · **2** Reject (with reason) · **3** Edit
<!-- /legend -->

1. Open a pending form [4].
2. **Approve & admit** [1] opens the admission form already filled; **Reject** [2] with a reason; **Edit** [3] to correct.
3. "Already on file" means the same mobile or CNIC exists: link to the existing student instead of creating a duplicate.

### 7.5 Inquiries and appointments

**Students → Inquiries**

![Inquiries](../screenshots/guide-en/89-crm-leads.png)

<!-- legend:89-crm-leads -->
Legend: **1** New inquiry · **2** Follow up today
<!-- /legend -->

**New inquiry** [1] for walk-ins and calls; **Today** [2] lists who to follow up today. The counters track new, contacted, appointment, visited, admitted and lost.

**Students → Appointments**

![Appointments](../screenshots/guide-en/8a-crm-appointments.png)

<!-- legend:8a-crm-appointments -->
Legend: **1** New appointment · **2** Day view · **3** Week view
<!-- /legend -->

**New appointment** [1]; day [2] or week [3] view. Reminders go out before each appointment automatically.

---

<a id="messages"></a>
## 8. Messages: WhatsApp, SMS and e-mail

### 8.1 Message list

**Messages → Messages**

![Messages](../screenshots/guide-en/70-messages.png)

<!-- legend:70-messages -->
Legend: **1** New message · **2** Waiting to be sent · **3** Failed (with reason; resend)
<!-- /legend -->

**New message** [1]; **Waiting** [2] to be sent; **Failed** [3] with the reason (resend from the row).

Without any paid service, WhatsApp works in **click-to-chat** mode: staff press the button, WhatsApp opens with the message ready, staff press Send.

### 8.2 New message to a group

![New message](../screenshots/guide-en/71-compose.png)

<!-- legend:71-compose -->
Legend: **1** Who: branch, programme, fee status, student status · **2** Continue: write, preview, send
<!-- /legend -->

Choose who [1]: branch, programme, fee status, student status. The box on the right counts how many can be reached on each channel. **Continue** [2] to write, preview and send.

### 8.3 Templates

**Messages → Templates**: the wording of each automatic message, in English and Urdu.

![Templates](../screenshots/guide-en/72-templates.png)

<!-- legend:72-templates -->
Legend: **1** Open a template to edit its wording · **2** (see) Each template in English and Urdu
<!-- /legend -->

Open a template [1] to edit it; placeholders such as `{student_name}`, `{balance}`, `{due_date}` are filled in when sending.

### 8.4 Automatic reminder rules

**Messages → Reminder rules**

![Reminder rules](../screenshots/guide-en/73-rules.png)

<!-- legend:73-rules -->
Legend: **1** Add rule (e.g. 3 days before the due date) · **2** Edit a rule; the switch turns it on / off
<!-- /legend -->

**Add rule** [1]: e.g. 3 days before the due date, on the day, 7 days after; class start; birthday. Edit or switch a rule off [2].

**Messages → Fee reminders** shows what will be sent, when and to whom:

![Fee reminder plan](../screenshots/guide-en/66-reminders.png)

<!-- legend:66-reminders -->
Legend: **1** Planned reminders · **2** Rules · **3** By student
<!-- /legend -->

### 8.5 Providers

**Messages → Providers**

![Messaging providers](../screenshots/guide-en/74-providers.png)

<!-- legend:74-providers -->
Legend: **1** Send a test · **2** Save settings (channels, quiet hours)
<!-- /legend -->

**Send a test** [1]; **Save settings** [2] (default channels, language, quiet hours: nothing is sent at night). API keys for WhatsApp Business, the SMS gateway and e-mail live only in the server's `.env` file and are never shown on screen.

---

<a id="teachers"></a>
## 9. Teachers: attendance, marks and reports

A teacher signs in with their own login and sees only their own classes and students. Their start page, **My classes**, is in [chapter 16](#lifecycle).

### 9.1 Attendance

**Academics → Attendance**

![Attendance](../screenshots/guide-en/90-attendance.png)

<!-- legend:90-attendance -->
Legend: **1** Present · **2** Absent (or leave / late) · **3** Mark the rest present
<!-- /legend -->

1. Choose date, room and time slot at the top.
2. **Present** [1] or **Absent** [2] (also leave, late) per student, or **Mark the rest present** [3].

### 9.2 Marks

**Academics → Marks**

![Marks](../screenshots/guide-en/91-marks.png)

<!-- legend:91-marks -->
Legend: **1** Search a student · **2** Filters: course, status, period · **3** Open a row to enter marks
<!-- /legend -->

Search [1] or filter [2], open a course run [3] and enter each student's marks. Result and grade are calculated and printed on the certificate.

### 9.3 Teacher reports

**Teacher reports**: who teaches whom, when, and how full each slot is.

![Teacher reports](../screenshots/guide-en/67-teacher-reports.png)

<!-- legend:67-teacher-reports -->
Legend: **1** Report type · **2** Period · **3** Show the student names · **4** Print / CSV
<!-- /legend -->

Choose the view [1] and period [2]; **Show names** [3]; **Print** or **CSV** [4]. Teachers see their payslips under **Accounts → My payslips**.

---

<a id="certificates"></a>
## 10. Certificates and ID cards (certificate officer, owner)

### 10.1 Students ready for a certificate

**Students → Ready for certificate**: students who completed all courses of a programme.

![Ready for certificate](../screenshots/guide-en/92-cert-eligible.png)

<!-- legend:92-cert-eligible -->
Legend: **1** Tick the students · **2** Issue certificates
<!-- /legend -->

Tick the students [1], **Issue certificates** [2].

### 10.2 Design, language, issue

![Certificate design](../screenshots/guide-en/93-cert-design.png)

<!-- legend:93-cert-design -->
Legend: **1** Choose a design · **2** Bilingual Urdu-English design · **3** Continue
<!-- /legend -->

![Certificate language](../screenshots/guide-en/94-cert-language.png)

<!-- legend:94-cert-language -->
Legend: **1** English · **2** Bilingual · **3** Continue
<!-- /legend -->

![Certificates issued](../screenshots/guide-en/95-cert-issued.png)

<!-- legend:95-cert-issued -->
Legend: **1** (see) Serial number of each certificate · **2** Print · **3** All issued certificates
<!-- /legend -->

1. Pick one of 12 designs [1] (300 DPI print quality), e.g. the bilingual Urdu-English design [2]. **Continue** [3].
2. Language: English [1], Urdu or Bilingual [2]; black-and-white option; **Continue** [3], check the preview, issue.
3. Each certificate gets a serial number [1] and a QR code. Print [2] one by one or all.

### 10.3 Issued certificates and verification

![Issued certificates](../screenshots/guide-en/96-certificates.png)

<!-- legend:96-certificates -->
Legend: **1** Issue certificates · **2** Special certificate (workshop, award)
<!-- /legend -->

Reprint, revoke and reissue from the list. **Special certificate** [2]: workshop, seminar or award for anyone.

Anyone can verify a certificate by scanning its QR code or typing the serial on the public page:

![Verify a certificate](../screenshots/guide-en/97-cert-verify.png)

<!-- legend:97-cert-verify -->
Legend: **1** Type the serial number to verify
<!-- /legend -->

### 10.4 Student ID cards

**Settings & Admin → Student ID cards**

![ID card settings](../screenshots/guide-en/35-id-cards.png)

<!-- legend:35-id-cards -->
Legend: **1** Sample card · **2** Design · **3** Orientation
<!-- /legend -->

Design [2], orientation [3], colours and logo; **Sample card** [1] previews. Cards are bank-card size (85.6 × 54 mm). Print one from the student's profile (**More → ID card**) or many at once on A4 with cutting marks (10 landscape or 9 portrait per sheet).

---

<a id="payroll"></a>
## 11. Payroll (owner, accountant)

**Accounts → Payroll**: one payroll per branch per month.

![Payroll](../screenshots/guide-en/a0-payroll.png)

<!-- legend:a0-payroll -->
Legend: **1** Make payroll (month) · **2** People and how they are paid · **3** Absences · **4** Reports
<!-- /legend -->

### 11.1 How a person is paid

**Payroll → People** [2] → open a person → **How paid**. The whole pay is on one page with one **Save**.

![How a person is paid](../screenshots/guide-en/a5-payroll-person.png)

<!-- legend:a5-payroll-person -->
Legend: **1** How paid: choose one or more · **2** Amount or percent of each choice · **3** (see) Live example: what this person would get · **4** Starts on: older payrolls never change · **5** Save
<!-- /legend -->

1. Choose one or more [1]: share of fees, fixed salary, per class, per hour, per student. They are added together.
2. Type the percent or amount [2]; another rate for a course, programme or branch is possible.
3. Below: working hours, allowances and cuts of **every month**, items for **this month only**, cut for absence and the security deposit.
4. The **Example** [3] shows at once what the person would get, e.g. if a student pays Rs 6,000.
5. **Starts on** [4] and **Save** [5]. Earlier payrolls never change; **History of pay** keeps every change.

**Share from selected students only**

![Share from selected students](../screenshots/guide-en/a7-payroll-students.png)

<!-- legend:a7-payroll-students -->
Legend: **1** All my students, or only selected ones · **2** Find and add a student · **3** Own percent (empty = the percent above) · **4** (see) Example with this student
<!-- /legend -->

**All my students** is the normal rule. With **Only selected students** [1] only the students you add [2] count. Each may have an own percent [3]; empty means the percent above. The example [4] follows.

### 11.2 Absences, pay period and settings

**Payroll → Absences → Add absence**

![Absence over several days](../screenshots/guide-en/a8-payroll-absence.png)

<!-- legend:a8-payroll-absence -->
Legend: **1** One day, or from – to · **2** First day · **3** Last day · **4** Not paid, half paid, paid or own amount · **5** Cut the fee share too, if agreed · **6** Save
<!-- /legend -->

1. **One day**, or **From – to** [1] with the first [2] and last day [3].
2. Pay for these days [4]: **Not paid**, **Half paid**, **Paid** (nothing is cut) or **Own amount** (only what you type is cut).
3. The fee share is paid in full unless you tick **Cut the fee share for these days too** [5]. Allowances are never cut. **Save** [6].

**Pay period and fee share: Payroll → Settings**

![Payroll settings](../screenshots/guide-en/a9-pay-period.png)

<!-- legend:a9-pay-period -->
Legend: **1** Pay period: calendar month or e.g. 5th to 4th · **2** What the fee share is worked out on · **3** Save
<!-- /legend -->

1. **Pay period** [1]: the calendar month, or e.g. the 5th to the 4th of the next month. After a change the next payroll first pays the days in between, so no day is missed or paid twice.
2. The fee share is worked out on fees received, when the course is finished, or on fees billed [2]. **Save** [3].

### 11.3 Monthly payroll

![Payroll of a month](../screenshots/guide-en/a4-payroll-run.png)

<!-- legend:a4-payroll-run -->
Legend: **1** (see) Net pay of the month · **2** (see) Paid on (blank = not paid yet) · **3** Pay everyone (cash or bank) · **4** Payslips, summary sheet, CSV
<!-- /legend -->

1. **Make payroll** on the payroll list: the next pay period is proposed; **Other dates for this payroll** sets own dates once. IMS works out each person's earnings, cuts, security and advance instalment; net pay of the month [1].
2. Check the lines; click a person for the full working (each course's fee share, absences, advance).
3. **Approve**: booked to accounts in one journal voucher.
4. **Pay everyone** [3] or one person (cash or bank): each payment is a voucher and the teacher is notified. Paid lines show the payment date [2].
5. **Print** [4]: payslips (English or Urdu), branch summary sheet with signature columns; CSV.

Approval can be undone (with a reason) only while nobody has been paid.

**One person of the payroll**

![One payslip](../screenshots/guide-en/aa-payslip-one.png)

<!-- legend:aa-payslip-one -->
Legend: **1** Write this payslip by hand · **2** Approve only this person · **3** Add a bonus or a cut
<!-- /legend -->

**Add bonus or cut** [3] needs a reason, which prints on the payslip. **Approve only this one** [2] approves this person before the others, e.g. somebody who leaves. **By hand** [1] opens the payslip for typing:

![Payslip by hand](../screenshots/guide-en/ab-payslip-by-hand.png)

<!-- legend:ab-payslip-by-hand -->
Legend: **1** Change an amount · **2** Add a line · **3** Reason (required) · **4** Save
<!-- /legend -->

Change an amount [1], add a line [2], write the reason [3], **Save** [4]. **Work out again** does not touch a payslip made by hand; **Back to automatic** drops what was typed.

**Cuts larger than the pay.** IMS warns, and the payroll is approved only after you confirm it for that person. If cancelled fees took back more than the person earned, nothing is paid and the rest is taken off the next payrolls.

---

<a id="accounts"></a>
## 12. Accounting: income, expenses and statements (accountant)

Every invoice, receipt, refund, payroll and expense is posted automatically to a double-entry ledger with a
standard chart of accounts. Each branch has its own books; head office sees them together.

**Accounts → Accounting**

![Accounting](../screenshots/guide-en/a1-accounting.png)

<!-- legend:a1-accounting -->
Legend: **1** Money in (other income) · **2** Money out (expense) · **3** Cash ⇄ bank · **4** Journal voucher
<!-- /legend -->

**Money in** [1] (income other than fees), **Money out** [2] (expenses), **Cash ⇄ bank** [3] (deposits, withdrawals), **Journal voucher** [4] (for accountants).

### 12.1 Record an expense

![Money out](../screenshots/guide-en/a2-money-out.png)

<!-- legend:a2-money-out -->
Legend: **1** Expense type · **2** Amount · **3** Cash or bank · **4** Save voucher
<!-- /legend -->

1. Category [1] (rent, electricity, salaries ...), amount and date [2], cash or bank [3].
2. Add the bill number or a photo of the bill under **Reference**. **Save voucher** [4].

A saved voucher is not edited: a mistake is corrected by reversing it.

### 12.2 Financial statements

**Accounts → Financial reports**

![Financial reports](../screenshots/guide-en/a3-fin-reports.png)

<!-- legend:a3-fin-reports -->
Legend: **1** (see) Income statement · **2** (see) Trial balance · **3** (see) Receivables ageing · **4** Period of all reports · **5** Open on the screen · **6** Print (PDF) at once
<!-- /legend -->

Income statement [1], balance sheet, trial balance [2], cash book, bank book, general ledger and receivables ageing [3]. Choose the period once [4], then **Open** a report on the screen [5] or **Print** it at once [6].

![Income statement](../screenshots/guide-en/a6-income-statement.png)

<!-- legend:a6-income-statement -->
Legend: **1** Filters: period, branch · **2** (see) Income and expense by account · **3** (see) Net profit (or loss) of the period · **4** Print (PDF); CSV is next to it
<!-- /legend -->

Set the period and branch with **Filters** [1]; income and expense by account [2]; net profit [3]; **Print** (PDF) or **CSV** [4]. A closed month (**Chart & months**) can no longer change.

---

<a id="reports"></a>
## 13. Reports (owner, branch manager)

### 13.1 Timetable and capacity: teachers × time

**Overview → Timetable & capacity**: teachers down the side, hours across, students in each cell. Prints on one A4 page.

![Teachers by hour](../screenshots/guide-en/60-matrix-teachers.png)

<!-- legend:60-matrix-teachers -->
Legend: **1** Report: teachers, capacity, classes & labs, courses · **2** Previous / next day · **3** Filters · **4** Print (A4) · **5** CSV
<!-- /legend -->

Report [1]: Teachers, Teacher capacity, Classes & labs, Courses. Previous / next day [2]; **Filters** [3]; **Print** [4]; **CSV** [5]. Click a cell for the student names.

![Teacher capacity](../screenshots/guide-en/61-matrix-capacity.png)

<!-- legend:61-matrix-capacity -->
Legend: **1** (see) Big = free places, small = used / total · **2** (see) Free places per hour · **3** Places per teacher per hour
<!-- /legend -->

![Free seats in classes and labs](../screenshots/guide-en/62-matrix-rooms.png)

<!-- legend:62-matrix-rooms -->
Legend: **1** (see) Each class / lab with its seats · **2** (see) Colour key: free, almost full, full
<!-- /legend -->

Big number = free places, small = used / total. Use these before promising a time to a new student.

### 13.2 Report list

**Overview → Reports**: fee collection, defaulters and ageing, admissions, student strength, teacher and slot occupancy, discounts given, fee revision impact, branch comparison, offers performance, collection efficiency, enrolment trend, course profitability. Each has filters, totals, print and CSV.

![Reports](../screenshots/guide-en/63-reports.png)

<!-- legend:63-reports -->
Legend: **1** Fee collection · **2** Defaulters and ageing · **3** Course profitability
<!-- /legend -->

### 13.3 Business report

**Overview → Business reports**: income, expenses, profit, cash + bank, collection rate, where money comes from and goes.

![Business report](../screenshots/guide-en/64-business.png)

<!-- legend:64-business -->
Legend: **1** This month · **2** Financial year (or other period) · **3** Print
<!-- /legend -->

This month [1], financial year [2] or another period; **Print** [3].

### 13.4 Report builder

**Overview → Custom reports → New report**

![Report builder](../screenshots/guide-en/65-builder.png)

<!-- legend:65-builder -->
Legend: **1** What to report on · **2** List of rows · **3** Or summary with totals · **4** Add a condition · **5** Save and run
<!-- /legend -->

1. What to report on [1]: students, invoices, receipts, enrolments ...
2. **List of rows** [2] (choose columns) or **Summary** [3] (group and total).
3. **Add condition** [4] (e.g. branch = MAIN, balance > 0). **Save and run** [5]; optionally share with colleagues.

The preview updates as you choose. Everyone sees only the branches they may see.

The daily fee desk print is in [6.4](#collections); the fee reminder plan in [8.4](#messages).

---

<a id="notifications"></a>
## 14. Notifications and personal settings

### 14.1 Notifications

![Notifications](../screenshots/guide-en/b2-notifications.png)

<!-- legend:b2-notifications -->
Legend: **1** (see) New booking, registration, payment ... · **2** Mark all as read · **3** Sound and alerts · **4** Filters
<!-- /legend -->

New online bookings and registrations, payments, failed messages, overdue invoices, low seat capacity, applied fee revisions [1]. **Mark all as read** [2]; **Sound and alerts** [3]; **Filters** [4].

### 14.2 Sounds

![Sound and alerts](../screenshots/guide-en/b1-notification-sounds.png)

<!-- legend:b1-notification-sounds -->
Legend: **1** Play the success sound · **2** Play the urgent sound · **3** Mute these types
<!-- /legend -->

Test the sounds [1] [2]; mute types you do not need [3]; volume, quiet mode and reduced motion at the top.

### 14.3 Theme and language

**User menu → My settings → Appearance**

![Appearance](../screenshots/guide-en/b0-appearance.png)

<!-- legend:b0-appearance -->
Legend: **1** Light / dark / system · **2** Language
<!-- /legend -->

Light, dark or automatic [1]; English or Urdu [2]. Urdu digits can be shown; forms always take 0-9.

---

<a id="backups"></a>
## 15. Backups and server tasks (super admin)

These are commands on the server; there is no web page for them.

| Task | Command |
|---|---|
| Health check (database, queue, scheduler, last backup) | `php artisan ims:doctor` |
| Backup now | `php artisan ims:backup` (encrypted: `--encrypt`) |
| Decrypt a backup | `php artisan ims:backup --decrypt=storage/app/backups/<file>.dump.enc` |
| Restore into an empty database | `pg_restore --clean --if-exists --no-owner -d ims <file>.dump` |
| New institute on the same server | `php artisan ims:company:create --name="…" --short-name=… --owner-email=… --with-catalog` |
| Update | `php artisan ims:backup`, `git pull`, `composer install --no-dev -o`, `npm ci && npm run build`, `php artisan migrate --force`, `php artisan ims:install --skip-company -n` |
| Empty institute (wipes everything, see [1.1](#install)) | `php artisan migrate:fresh --seed --empty` |
| Demo data (wipes everything; testing only) | `php artisan ims:demo --students=300` |

- A backup runs every night at 02:10; the last 14 are kept in `storage/app/backups`.
- Copy a backup and `storage/app/public` (photos, documents) off the server at least weekly.
- Test a restore on a spare database once a month.

---

<a id="lifecycle"></a>
## 16. Student status history and the teacher portal

A student can be **active**, take a break (**frozen**), stop coming (**inactive**), come back (**re-join**), leave
(**dropped**) or finish (**completed**). Each change is recorded with date, reason and who made it. A student
who returns later for another course keeps the same record and gets a new enrolment.

| Action | When | Seats | Fees |
|---|---|---|---|
| **Freeze** | Planned break (travel, exams, illness) | Every hour released | Future fees on hold |
| **Mark inactive** | Stopped coming without notice | Every hour released | Future fees on hold |
| **Re-join** | Back from a freeze or inactive | Booked again from the return date; another hour or room if the old one is full | Held fees follow the new dates |
| **Drop** | Leaving for good (final) | Released | Unpaid future fees cancelled; paid money becomes credit or a refund |
| **Complete** | Finished early (final, cannot be reopened) | Released | Fees of skipped courses cancelled |

Every action shows a preview first and saves everything at once or nothing (room full, day closed: nothing changes).

### 16.1 Marks, fees and status of one student

**Students → open a student → Marks & fees**

![Marks & fees](../screenshots/guide-en/c1-marks-fees.png)

<!-- legend:c1-marks-fees -->
Legend: **1** Marks & fees tab · **2** (see) Status of each enrolment · **3** Change status: freeze, inactive, re-join, drop, complete · **4** (see) Marks per course: who entered them and when · **5** (see) Result: percentage and grade
<!-- /legend -->

Open **Marks & fees** [1]. Each enrolment shows its status [2] and the **Change status** menu [3] of this enrolment. The **Change status** button under the photo is for the whole student. Below: marks of
every course with the teacher who entered them and the date [4], the result and grade [5], attendance, retakes and
**Fees: what is due when** (every invoice, due date, paid, balance, on hold).

### 16.2 Freeze or mark inactive

**Marks & fees → Change status → Freeze** (or **Mark inactive**)

![Freeze](../screenshots/guide-en/c2-freeze.png)

<!-- legend:c2-freeze -->
Legend: **1** Effective date · **2** Expected return (optional) · **3** Reason (required, kept in the history) · **4** (see) Runs are paused, seats released · **5** (see) Future fees go on hold · **6** Confirm
<!-- /legend -->

1. Effective date [1]; expected return [2] if known.
2. Reason [3] (required; it is kept in the history).
3. Check the preview: courses become **Paused** [4], future fees **Put on hold** [5]. Tick an unpaid invoice to cancel it.
4. **Freeze** [6].

### 16.3 Re-join

**Marks & fees → Change status → Re-join**

![Re-join](../screenshots/guide-en/c3-rejoin.png)

<!-- legend:c3-rejoin -->
Legend: **1** Return date · **2** (see) New dates of each course (held fees follow them) · **3** (see) Paused becomes planned again; the seat is booked · **4** Confirm · **5** Choose another room or hour
<!-- /legend -->

1. Return date [1] (today up to 6 months ahead) and a reason.
2. The preview shows the new dates of each course [2] and the seat booked again [3].
3. If the old hour is full or no longer suits, press **Change room or hour** [5]:

![Another room or hour](../screenshots/guide-en/ca-rejoin-seat.png)

<!-- legend:ca-rejoin-seat -->
Legend: **1** Hours that will be booked; click another free one · **2** (see) Counter: hours chosen of the hours needed · **3** Back to the old seat · **4** Confirm
<!-- /legend -->

The nearest free hours are already ticked [1]; click another free hour if needed. The counter [2] must show the full number. **Keep the old seat** [3] goes back.

4. **Re-join** [4]. Held fees are released with the new dates; the amounts stay the same.

**Drop** and **Complete** work the same way. Drop can also refund paid money in the same step.
**Returning student:** in **New admission** the duplicate check (CNIC or mobile) finds the old record and offers
**Returning student: enrol in a new course**; no second record is made.

### 16.4 Change the status of one or many students quickly

**Students → Students**: tick the students and press **Change status**. For one student it is also in the row menu (three dots) and on the profile.

![Status of many students](../screenshots/guide-en/c9-status-many.png)

<!-- legend:c9-status-many -->
Legend: **1** What happened · **2** From which date · **3** Reason (required) · **4** (see) Preview: how many students, seats and fees · **5** Confirm
<!-- /legend -->

1. What happened [1]: freeze, mark inactive, re-join, drop or completed. Only what is possible for these students is offered.
2. Date [2] and reason [3].
3. The preview [4] says how many students will change, how many seats become free and how many fees go on hold. Students who cannot change are skipped, with the reason.
4. Confirm [5]. A progress bar runs while IMS works through the students. To drop many students at once you first type their number, so it cannot happen by mistake.

### 16.5 Timeline and printed history

**Student → Timeline**

![Timeline](../screenshots/guide-en/c4-timeline.png)

<!-- legend:c4-timeline -->
Legend: **1** Timeline tab · **2** Show: status changes, payments, marks ... · **3** Print history (A4 PDF) · **4** (see) Each change with reason, who and when
<!-- /legend -->

**Timeline** [1] lists every event, newest first. **Show** [2]: status changes, enrolments, payments, marks,
certificates, messages, transfers, documents; also by enrolment and dates. Each line has the reason, who and when [4].
**Print history** [3] gives an A4 report: enrolments, marks per course, fee schedule and the full timeline.

### 16.6 Report: active, left and returned

**Students → Active, left & returned**

![Lifecycle report](../screenshots/guide-en/c5-lifecycle-report.png)

<!-- legend:c5-lifecycle-report -->
Legend: **1** (see) Students by status: active, frozen, completed ... · **2** (see) Enrolments by status · **3** (see) Who left or came back, with reason · **4** (see) Follow-up list: days since, expected back
<!-- /legend -->

Students [1] and enrolments [2] by status; who left or came back in the period, with reason [3]; the follow-up list
of frozen and inactive students with days since and expected return [4]. Call them every week.

### 16.7 Teacher portal: My classes (teacher)

A teacher signs in and opens **My classes**.

![My classes](../screenshots/guide-en/c6-my-classes.png)

<!-- legend:c6-my-classes -->
Legend: **1** (see) Pending work count · **2** Mark attendance for today's class · **3** (see) Pending: attendance, marks, retakes, endings · **4** My payslips
<!-- /legend -->

1. **Pending work** [1] counts what is waiting.
2. **Attendance** [2] next to each of today's classes.
3. **Pending** [3]: attendance not marked, marks not entered, failed students needing a retake, courses ending
   within 7 days, new students starting within 7 days. Each line opens the right screen.
4. **My payslips** [4]. **My timetable** (below) lists every class, room and dates.

Click a class to see its students:

![Class](../screenshots/guide-en/c7-class.png)

<!-- legend:c7-class -->
Legend: **1** (see) Today's attendance · **2** Enter marks
<!-- /legend -->

Today's attendance [1] and attendance %, result, and **Marks** [2] for each student. Mobile numbers and fee status
appear only if the teacher's switches allow it.

**Notifications for teachers** (bell and sound): a new student in their class; a student frozen, inactive, dropped,
completed or back; holiday changes; a daily reminder at 15:40 on working days (attendance, marks, retakes); a class
starting within 15 minutes.

### 16.8 Teacher permissions (owner, branch manager)

**Settings & Admin → Teacher permissions**

![Teacher permissions](../screenshots/guide-en/c8-teacher-permissions.png)

<!-- legend:c8-teacher-permissions -->
Legend: **1** (see) One card per teacher · **2** Switch on or off (saved at once, logged) · **3** (see) Role default, or changed for this teacher
<!-- /legend -->

Search a teacher at the top. One card per teacher [1] with four switches [2]: **Enter marks**, **Mark attendance**, **See student contacts**,
**See fee status**. Each switch shows whether it is the role default or changed for this teacher [3]. Changes are
saved at once and logged in the audit log.

---

<a id="faq"></a>
## 17. Troubleshooting and FAQ

| Problem | What to do |
|---|---|
| A wrong receipt was printed | Open it, **Void** with a reason, collect again. Nothing is deleted. |
| Fees must go up | **Set fee rates → Revise fees**, preview, confirm. Paid invoices never change. |
| Student moves to another branch | Profile → **More → Transfer**: balance and history move too. |
| Who changed this record? | **Settings & Admin → Audit log**; for a student, the **Timeline** tab. |
| A student left, then came back | Do not re-admit: **Marks & fees → Change status → Re-join** (or a new enrolment if completed or dropped). |
| A whole group takes a break | **Students**: tick them, **Change status → Freeze** ([16.4](#lifecycle)). |
| A teacher cannot enter marks or sees no contacts | **Settings & Admin → Teacher permissions**. |
| Forgotten password | **Forgot password?** on the sign-in page, or the owner sets a temporary one in **Users**. |
| Internet is down | IMS keeps working in the office. Messages wait and go out when the connection returns. |
| Invoices not issued, reminders not sent | The scheduler or queue worker is not running: `php artisan ims:doctor`. |
| WhatsApp shows "Not connected (safe mode)" | Normal without API keys; click-to-chat still works. |
| Camera does not start | The site must use HTTPS (or `localhost`); otherwise use **Upload instead**. |
| QR codes or public links point to `localhost` | Set `APP_URL` in `.env`, then `php artisan optimize`. |
| "Page expired" after sign-in | Check `APP_URL`, HTTPS cookie setting and that `storage/` is writable. |
| A seat looks free but cannot be booked | The seat is taken later in the course period; pick another slot or **Assign seat later**. |
| Public form asks a sum | Anti-spam after several forms from one connection; limits are in **Public pages → Daily limits**. |

### Daily checklist

| When | Who | Task |
|---|---|---|
| Morning | Receptionist | **Today: fees to collect**; remind overdue; approve online forms; today's appointments |
| Morning | Teacher | **My classes**: today's classes, attendance, the Pending list |
| Weekly | Branch manager | **Active, left & returned**: call frozen and inactive students |
| All day | Receptionist | Admissions, enrolments, fee collection, receipts |
| Evening | Accountant | Expenses (**Money out**), **Day cash book → Close the day** |
| Weekly | Owner | Business report, capacity report, defaulters; copy the backup off the server |
| Monthly | Accountant / owner | Payroll, close the month, financial statements |
