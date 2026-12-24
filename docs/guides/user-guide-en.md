# IMS User Guide

**Institute Management System: admissions, fees, classes, certificates, payroll and accounts in one place.**

This guide explains every screen of IMS step by step, with numbered pictures. You can learn the whole system from it, even if you have never seen it before.
Printable version: [user-guide-en.pdf](user-guide-en.pdf) (A4). Client edition: [client/IMS-User-Manual-English.pdf](client/IMS-User-Manual-English.pdf). Urdu version: [urdu/user-guide.md](urdu/user-guide.md).

<!-- toc -->
**Contents**

- [How to read this guide](#read-pictures)
- [First set-up after installation](#first-setup)
- [A day with IMS](#day)
- [Roles and what they can do](#roles-table)
- [1. Getting started](#start)
- [2. Institute set-up (owner, head office admin)](#admin)
- [3. Courses, programmes, rooms and calendar (owner, branch manager)](#academics)
- [4. Fees, revisions, discounts and offers (owner, accountant)](#fees)
- [5. Admission and enrolment (receptionist)](#reception)
- [6. Collecting fees (receptionist, accountant)](#collections)
- [7. Student status and history](#lifecycle)
- [8. Online registration, inquiries and appointments](#online)
- [9. Messages: WhatsApp, SMS and e-mail](#messages)
- [10. Teachers: classes, attendance and marks](#teachers)
- [11. Certificates and ID cards (certificate officer, owner)](#certificates)
- [12. Payroll (owner, accountant)](#payroll)
- [13. Accounting: income, expenses and statements (accountant)](#accounts)
- [14. Reports (owner, branch manager)](#reports)
- [15. Notifications and your own settings](#personal)
- [16. Questions and problems](#faq)
- [Appendix: installation and server (IT person)](#server)
<!-- /toc -->

<a id="read-pictures"></a>

## How to read this guide

Every picture carries numbered marks, explained in the **legend** printed under it. There are two kinds of mark:

| Mark | Meaning | How it looks (also in black and white) |
|---|---|---|
| **Do** | Click, type or choose here | Solid frame, solid arrow, **filled round** number |
| **See** | Read this: a total, a status, a result | Dashed frame, dashed arrow, **white square** number |

In the steps, `[2]` means mark 2 of the picture above. Menu paths are written **Menu → Page**; the names of buttons are in **bold**.
The names and amounts in the pictures are examples; yours will differ.

You see only the menus your role allows. If this guide shows a page that you cannot find in your menu, ask the owner or your branch manager.

<a id="first-setup"></a>

## First set-up after installation

Do these steps once, in this order. The owner or the head office admin does them. After step 12 the institute can take its first student. IMS shows the same list, with green ticks, in **Academics → Setup checklist** ([2.8](#checklist)).

| # | Do this | Where | Read |
|---|---|---|---|
| 1 | Sign in and change your password | User menu → **Password & security** | [15.3](#my-account) |
| 2 | Write the name, short name, phone and address of the institute, and add the logo | **Settings & Admin → Institute** | [2.1](#institute) |
| 3 | Set the weekly off day, the financial year and the rules for discounts | **Settings & Admin → General settings** | [2.6](#general-settings) |
| 4 | Add your branches, each with a short code | **Settings & Admin → Branches** | [2.2](#branches) |
| 5 | Add the staff: one login for each person, with a role and a branch | **Settings & Admin → Users** | [2.3](#users) |
| 6 | Check the choices of the forms: districts, qualifications, documents | **Settings & Admin → Form lists** | [2.7](#form-lists) |
| 7 | Add the rooms and labs with their seats, and the class hours of the day | **Academics → Rooms & slots** | [3.4](#rooms) |
| 8 | Load the holidays of the year | **Academics → Calendar** | [3.6](#calendar) |
| 9 | Add the courses, then put them together as programmes | **Academics → Courses**, **Programs** | [3.1](#courses), [3.2](#programmes) |
| 10 | Check the pace plans: how many hours a day a student comes | **Academics → Pace plans** | [3.3](#pace-plans) |
| 11 | Set the fees: fee types and the late fine, then the price of each fee | **Fees & Billing → Fee types & late fees**, **Set fee rates** | [4.1](#fee-types), [4.2](#fee-rates) |
| 12 | Add the discounts you give, such as a brother or sister discount | **Fees & Billing → Discount schemes** | [4.5](#discounts) |
| 13 | Read the wording of the messages and switch on the reminders you want | **Messages → Templates**, **Reminder rules** | [9.3](#templates), [9.4](#reminder-rules) |
| 14 | Choose the look of the ID card and of the certificate | **Settings & Admin → Student ID cards**, **Certificate settings** | [11.8](#id-cards), [11.7](#certificate-settings) |

**Then try the whole chain once with a real student:**

1. **First admission.** The receptionist opens **Students → New admission** and fills the five steps ([5.2](#admission)).
2. **First enrolment.** Choose the programme, the hour, the discount and see the fee schedule ([5.6](#enrol)).
3. **First fee.** Take the first fee in the last step, or later in **Collect fee**, and print the receipt ([6.1](#collect)).
4. **First evening.** Write the expenses of the day and close the cash ([13.2](#money-in-out), [6.10](#day-book)).
5. **First payroll.** Add the teachers and how they are paid, and make the payroll at the end of the month ([12.1](#payroll-people), [12.7](#payroll-month)).

If you already have lists in Excel, you need not type everything: courses and fees come in through **Academics → Import / export** ([3.7](#catalog-import)), old contacts through **Messages → Contacts** ([9.6](#contacts)).

<a id="day"></a>

## A day with IMS

What each person does on a normal day, in order. Print the page of your role and keep it at your desk.

<a id="day-owner"></a>

### Owner

1. **Morning:** open the **Dashboard**. Look at the fees collected yesterday, the overdue fees and the new admissions. Choose **All branches** at the top left to see the whole institute.
2. Open the bell: new online forms, payments, failed messages.
3. **During the day:** approve discounts and fee changes when the staff ask.
4. **Evening:** **Fees & Billing → Day cash book**: is the day closed, and is there a difference in the cash?
5. **Every week:** **Overview → Business reports** for income, expenses and profit; **Timetable & capacity** for free seats; **Defaulters** for old dues.
6. **Every month:** check and approve the payroll, read the income statement, then let the accountant close the month.
7. **Whenever you want to know who did something:** **Settings & Admin → Audit log**.

<a id="day-manager"></a>

### Branch manager

1. **Morning:** **Today: fees to collect** shows what should come in today. **Online registrations** shows the forms waiting for approval.
2. Look at **Timetable & capacity**: which hours are full, which teacher has free places.
3. **During the day:** approve discounts, change the status of students who take a break or leave, cancel wrong receipts with a reason.
4. **Every week:** open **Active, left & returned** and have the frozen and inactive students called.
5. **Every week:** read **Defaulters** and decide whom to call yourself.
6. **Evening:** see that the day is closed in the **Day cash book**.

<a id="day-receptionist"></a>

### Receptionist

1. **Morning:** open **Today: fees to collect**. Call or remind the overdue students. Write down who promises to pay on which date.
2. Open **Inquiries → Today**: people to call back and today's appointments.
3. Open **Online registrations** and approve or reject the new forms.
4. **All day:** visitors become inquiries, inquiries become admissions, admissions become enrolments.
5. **All day:** take fees in **Collect fee** and give a receipt every time.
6. **Before you go:** count your cash and compare it with your name in the **Day cash book**.

<a id="day-accountant"></a>

### Accountant

1. **Morning:** look at yesterday's **Receipts** and check bank transfers and cheques against the bank.
2. **During the day:** write every expense in **Money in / out**, with a photo of the bill.
3. Write cash that goes to the bank under **Cash ⇄ bank**.
4. **Evening:** count the drawer and **Close the day** in the **Day cash book**.
5. **End of the month:** absences and advances first, then **Make payroll**, check, approve and pay.
6. **After that:** read the trial balance and the cash book, then close the month in **Chart & months**.

<a id="day-teacher"></a>

### Teacher

1. Sign in: **My classes** opens. The number at the top is your pending work.
2. In each class mark the attendance. Press **Mark the rest present**, then change only those who are not there.
3. When a course ends, enter the marks. A student who failed gets a **Retake**.
4. Look at the **Pending** list before you leave: it must be empty.
5. Your salary slips are under **My payslips**.

<a id="day-certificate"></a>

### Certificate officer

1. Open **Students → Ready for certificate**: everybody who finished all courses.
2. If somebody is held back, the reason is written there: marks missing, fees due, not passed. Tell the teacher or the reception.
3. Tick the ready students, choose the design, check the preview and issue.
4. Print, have the certificates signed and hand them over.
5. Somebody brings an old certificate? Check it in **Verify certificate**.

<a id="roles-table"></a>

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
| Reports | All | All | Nearly all | A few | Most | Own classes | — | A few |
| Audit log | Yes | Yes | Yes | — | — | — | — | — |

There are more than 100 separate permissions, and every one of them can be switched on or off for a role or for one person ([2.4](#roles)).

<a id="start"></a>

## 1. Getting started

<a id="sign-in"></a>

### 1.1 Sign in

![Sign-in page](../screenshots/guide-en/01-login.png)

<!-- legend:01-login -->
Legend: **1** Type your e-mail address · **2** Type your password · **3** Sign in · **4** Switch the language (English / Urdu)
<!-- /legend -->

1. Type your e-mail [1] and password [2], then **Sign in** [3].
2. Change the language here [4] or later from the top bar.
3. Forgot the password? **Forgot password?** sends a link, or the owner sets a temporary one in **Users**.

If the institute asks for a second code, open the authenticator app on your phone and type the 6 digits. Lost the phone? Press **Use a recovery code instead**.
Tick **Keep me signed in** only on your own computer, never on a shared one. **Sign out** is in the user menu.

<a id="dashboard"></a>

### 1.2 The dashboard and the top bar

![Owner dashboard](../screenshots/guide-en/02-dashboard-owner.png)

<!-- legend:02-dashboard-owner -->
Legend: **1** Switch branch, or All branches (head office) · **2** Search screens and actions (Ctrl K) · **3** Language: English / اردو · **4** (see) Notifications (red dot = unread) · **5** Find a student, invoice, receipt or certificate · **6** (see) Menu: shows only what your role may use
<!-- /legend -->

- Head office users switch branch or choose **All branches** [1] to see totals of the whole institute.
- `Ctrl K` [2] finds any screen or action; [5] finds any student, invoice, receipt or certificate.
- The bell [4] shows new online forms, payments and alerts ([15.1](#notifications)).

Each role sees its own dashboard:

![Receptionist dashboard](../screenshots/guide-en/03-dashboard-reception.png)

<!-- legend:03-dashboard-reception -->
Legend: **1** (see) Today's admissions · **2** (see) Cash collected today (yours below) · **3** (see) Overdue fees and invoices · **4** (see) Students to call, oldest due first · **5** (see) Classes that start today
<!-- /legend -->

![Teacher dashboard](../screenshots/guide-en/04-dashboard-teacher.png)

<!-- legend:04-dashboard-teacher -->
Legend: **1** (see) Your classes today · **2** (see) Students you teach today · **3** (see) Time, course, room and students of each class
<!-- /legend -->

Teachers also have **My classes** with their pending work ([10.1](#my-classes)).

The whole system also runs in Urdu, right to left, and on phones:

![Dashboard in Urdu](../screenshots/guide-en/05-dashboard-urdu.png)

<!-- legend:05-dashboard-urdu -->
Legend: **1** Language switch: the whole app turns right-to-left
<!-- /legend -->

![Phone layout](../screenshots/guide-en/06-phone-dashboard.png)

<!-- legend:06-phone-dashboard -->
Legend: **1** Bottom bar: the main tasks one tap away · **2** More: the full menu
<!-- /legend -->

**On a phone:** the four pages you use most are at the bottom of the screen [1]; the rest is behind **More** [2].

**Which branch am I in?** The name is at the top left. Everything you see and save belongs to that branch. With **All branches** you can look and print; to add a room or take a fee, choose one branch first.

<a id="lists"></a>

### 1.3 Lists: search, filters, views and print

Students, invoices, receipts, courses, messages: every list in IMS works in the same way.

![The tools of every list](../screenshots/guide-en/07-list-tools.png)

<!-- legend:07-list-tools -->
Legend: **1** Search · **2** Filters · **3** Views: save this search and these filters · **4** Columns: tick what you want to see · **5** Export (CSV) · **6** Print this list
<!-- /legend -->

1. **Search** [1]: type a part of a name, a number or a phone. The list changes while you type.
2. **Filters** [2]: choose the branch, status, dates and more. Each filter you set appears as a chip above the list. Click its × to remove it, or **Clear all**.
3. **Views** [3]: save the filters you use every day under a name, for example "Overdue in Lab 1". Next time open **Views** and choose it.
4. **Columns** [4]: show or hide columns. **Reset columns** brings back the normal ones.
5. Click the title of a column to sort. Choose how many rows a page shows at the bottom.
6. **Export** [5] gives a CSV file that opens in Excel. **Print** [6] prints the list with the letterhead of the institute ([1.6](#printing)). Both use your filters: what you see is what you get.
7. Tick rows on the left to do one thing for many at once, such as changing the status or printing ID cards.

**Fields with a list** can be searched too: open the field and type.

<a id="help"></a>

### 1.4 Help inside IMS

![Help](../screenshots/guide-en/0a-help.png)

<!-- legend:0a-help -->
Legend: **1** Search all help · **2** All topics; this page is chosen · **3** Go to the page · **4** The full manual (PDF)
<!-- /legend -->

This whole guide is inside IMS. You need no internet for it.

1. Press the **question mark** at the top of any page, or the `?` key. The help of exactly that page opens.
2. The help is in Urdu when IMS is in Urdu, and in English when IMS is in English.
3. Type in the search box [1] or choose from the list [2] to find any other subject: "refund", "رعایت" or "fees" all work.
4. Click a picture to make it bigger. **Previous** and **Next** turn the pages.
5. **Full manual (PDF)** [4] opens the printable book at the subject you are reading. Print or download it there.
6. **Open this page** [3] takes you to the screen the help is about, if your role may open it.

<a id="shortcuts"></a>

### 1.5 Keyboard shortcuts

| Keys | Action |
|---|---|
| `Ctrl K` (Mac: `Cmd K`) or `/` | Search screens and actions: type "collect", "new admission", a student's name |
| `?` | Help of the page you are on |
| `Ctrl B` | Collapse or expand the left menu |
| `↑` `↓` then `Enter` | Move through search results and open one |
| `Esc` | Close a window, menu or search |
| `Tab` / `Shift Tab` | Next / previous field in a form |

<a id="printing"></a>

### 1.6 Printing: one Print menu everywhere

![The Print menu](../screenshots/guide-en/08-print-menu.png)

<!-- legend:08-print-menu -->
Legend: **1** Print button · **2** A4 page in colour · **3** A4 in black and white · **4** 80 mm slip for a thermal printer
<!-- /legend -->

Every list, receipt, invoice, statement and report has the same **Print** button. It works the same way in all places.

1. Press **Print** [1] and choose the paper:

| Choice | Use it for |
|---|---|
| **A4** [2] | Office printer, in colour, with the letterhead of the institute |
| **A4 black & white** [3] | Office printer, without colour, saves ink |
| **80 mm slip (thermal)** [4] | The small receipt printer at the counter |

![The preview](../screenshots/guide-en/09-print-preview.png)

<!-- legend:09-print-preview -->
Legend: **1** Paper: A4 or 80 mm · **2** Upright or sideways · **3** Black and white · **4** Save as PDF · **5** Print
<!-- /legend -->

2. A preview opens inside IMS. Check it. You can still change the paper there: **A4** or **80 mm** [1], and **Black & white** [3]. For lists and tables also the **Direction** [2]: **Automatic**, **Portrait** or **Landscape**.
3. Press **Print** [5] at the bottom, or **Download** [4] to keep the PDF or send it to somebody.

- **Lists** print all rows of your filters, not only the page on the screen. The filters are written at the top of the paper and the totals at the end. Hidden columns are not printed.
- **Only some rows?** Tick them first. Then only these rows are printed.
- Some documents have fewer choices. Wide reports such as the timetable are for A4 only, and accounting papers are always black and white.
- When a button has several documents (payslips and summary, or invoices and receipts), choose the document first and the paper in the preview.
- If the thermal printer cuts the text, choose 80 mm paper in the printer window and set the scale to 100%.

<a id="admin"></a>

## 2. Institute set-up (owner, head office admin)

<a id="institute"></a>

### 2.1 Institute profile

**Settings & Admin → Institute**

![Institute profile](../screenshots/guide-en/16-company.png)

<!-- legend:16-company -->
Legend: **1** Full name of the institute (printed on receipts and certificates) · **2** Short name (certificate serial numbers start with it) · **3** Phone number
<!-- /legend -->

1. Enter the full name [1], short name [2] and phone [3]; add address and logo below.
2. **Save**. Receipts, certificates, ID cards and messages use these details.

The box at the side shows how the letterhead will look on printed pages.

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

A branch you no longer use is switched to inactive: it takes no new work and its records stay. Rooms, class hours, fee prices and settings can be different in each branch.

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

**Give the login to the person:** send the temporary password privately. IMS asks for a new one at the first sign-in.

**Forgotten password:** open the user and press **Reset password**. A new temporary password is shown once.

**One person needs a little more or less than the role:** open the user and use **Exceptions for this person → Add exception**. Choose the permission, **Allow** or **Deny**, and write the reason. A deny always wins. **Why can they do this?** lists everything the person can do and where it comes from.

<a id="roles"></a>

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

Every change of roles is written to the audit log ([2.9](#audit)).

Before saving, **Review and save** shows what will be added and removed. The change counts at once for everybody with this role. You can only give permissions that you have yourself.

<a id="all-settings"></a>

### 2.5 All settings on one page

**Settings & Admin → All settings** shows every settings page as a card.

![All settings](../screenshots/guide-en/18-settings-hub.png)

<!-- legend:18-settings-hub -->
Legend: **1** Search: discount, document, logo ... · **2** Open a settings page · **3** Straight to one part of a page
<!-- /legend -->

Type what you want to change [1] ("discount", "logo", "CNIC"), or open a card [2]. The blue links [3] go straight to one part of a page. The search understands Urdu words too.

<a id="general-settings"></a>

### 2.6 General settings

**Settings & Admin → General settings**

![General settings](../screenshots/guide-en/14-settings.png)

<!-- legend:14-settings -->
Legend: **1** Applies to: whole institute or one branch · **2** Weekly off days · **3** First month of the financial year · **4** Save · **5** Discounts typed at the desk: on or off · **6** A holiday moves the unpaid fees · **7** Without the holiday they come back
<!-- /legend -->

1. **Applies to** [1]: the whole institute, or one branch. A branch value counts before the institute value; **Use institute value** takes it back.
2. **Language and region:** the language for new users and the time zone.
3. **Weekly off days** [2]: press the days on which the institute is closed. Classes skip them. Below them, under **Working days**, are two switches (both are on):
    - **Move fee dates when a holiday is added** [6]: the unpaid fees move together with the classes.
    - **Bring them back when it is removed** [7]: the fees get their old dates again. More in [3.6](#calendar).
4. **Financial year** [3]: the first month (July in Pakistan).
5. **Allow manual discount** [5]: on, staff with the discount permission may type a discount while enrolling ([5.6](#enrol)); off, only the ready discount schemes are used. The highest percent is set below it.
6. **Security:** **Require two-step verification** asks every member of staff for a code from the phone at sign-in. **Password expires after** makes everybody choose a new password after so many days (0 = never).
7. **Save** [4]. **Undo changes** puts back what you have not saved.

<a id="form-lists"></a>

### 2.7 Form lists

**Settings & Admin → Form lists**: the choices offered on the admission and enrolment forms.

![Form lists](../screenshots/guide-en/19-form-lists.png)

<!-- legend:19-form-lists -->
Legend: **1** Choose a list · **2** Add a value · **3** Move up or down (order in the forms) · **4** Edit, or switch off · **5** Show the values that are switched off
<!-- /legend -->

1. Choose a list [1]: districts, qualifications, phone networks, admission types, computer knowledge, referral sources, document types, certificate required, concession reasons, student statuses, blood groups.
2. **Add value** [2] in English and Urdu; the arrows [3] change the order in the forms; the pencil [4] renames.
3. Nothing is deleted: a value you no longer want is switched off. Students who have it keep it, and **Inactive** [5] shows it again.
4. In **Document types**, **Remind at admission** shows a friendly reminder while the document is missing. Nothing is blocked.

<a id="checklist"></a>

### 2.8 Setup checklist

**Academics → Setup checklist** lists everything a new institute needs before the first admission, in order. Each step turns green when done; "Ready for admissions" appears at the top when all required steps are complete.

![Setup checklist](../screenshots/guide-en/15-setup-checklist.png)

<!-- legend:15-setup-checklist -->
Legend: **1** (see) Branches · **2** (see) Courses · **3** (see) Fee rates · **4** (see) Calendar
<!-- /legend -->

**Do this next** on the page always shows the next open step, with a button that takes you there. Steps marked **Optional** can wait.

<a id="audit"></a>

### 2.9 Audit log

**Settings & Admin → Audit log**: who did what and when (sign-ins, payments, voids, enrolments, fee changes, role changes). Entries cannot be edited or deleted.

![Audit log](../screenshots/guide-en/17-audit.png)

<!-- legend:17-audit -->
Legend: **1** (see) Counts of today: actions, people, sign-ins, sensitive actions · **2** Search a person, record or reason · **3** Filters: who, what, branch, dates · **4** Click a row for the full details · **5** Export (CSV)
<!-- /legend -->

The counters [1] show today's actions, people, sign-ins and sensitive actions (such as voids). Search a person, record or reason [2] or
use **Filters** [3]. Every line is a plain sentence; click it [4] for the values before and after. **Export** [5] gives a CSV file. **Print** next to it puts the same entries, with your filters, on paper ([1.6](#printing)).

Use the audit log when a fee, a receipt or a role was changed and nobody remembers why. Entries from different days are grouped by date, the newest first.

<a id="academics"></a>

## 3. Courses, programmes, rooms and calendar (owner, branch manager)

<a id="courses"></a>

### 3.1 Courses

**Academics → Courses**: everything you teach.

![Courses](../screenshots/guide-en/20-courses.png)

<!-- legend:20-courses -->
Legend: **1** New course · **2** Filters, columns, saved views, export and print
<!-- /legend -->

1. **New course** [1]: write the name and a short code (e.g. `WEB-101`) and choose the category.
2. **How long is it?** **By hours and pace**: write the hours of the course; the pace of the student decides the days. **Fixed length**: always the same number of weeks or months.
3. **Tuition fee** (optional): the price starts today for all branches. You can also set it later in **Set fee rates**.
4. **More options:** the usual teachers of the course, the hours per day, the room type (e.g. only a computer lab), the software and the NVQF level.
5. **Save**. Use the bar above the list [2] to search and filter.

<a id="programmes"></a>

### 3.2 Programmes

A programme is a set of courses sold together, e.g. "Certificate in IT" = MS Word + Excel + PowerPoint.

**Academics → Programs**

![Programme](../screenshots/guide-en/21-program.png)

<!-- legend:21-program -->
Legend: **1** How the courses run (one at a time by default)
<!-- /legend -->

1. **New programme**: name, code, type (diploma, short course, certificate, special) and months.
2. Open it and press **Add course**. Drag the courses, or use the arrows, until the order is right. **Save order**.
3. **How the courses run** [1]: normally *one course at a time*: course 2 starts in the same hour when course 1 ends. *All courses side by side* divides the daily hours between them.
4. **Optional courses and lengths:** **Add a choice group** lets the student choose, for example, 2 of 3 courses. A course can also have its own length in this programme.

How long it takes follows the pace: about one month per course at 1 hour a day, half of that at 2 hours, a quarter at 4 hours.

<a id="pace-plans"></a>

### 3.3 Pace plans

**Academics → Pace plans**: how many hours a day a student comes (1, 2, 3 or 4).

![Pace plans](../screenshots/guide-en/27-pace-plans.png)

<!-- legend:27-pace-plans -->
Legend: **1** New pace plan · **2** (see) Hours per day; sets the length of each course
<!-- /legend -->

1. **New pace plan** [1]: name (e.g. "Fast Track") and hours per day.
2. The hours of the course divided by the pace give the number of class days [2]. A 40-hour course takes 40 days at 1 hour and 20 days at 2 hours.
3. Each pace can have its own tuition fee ([4.2](#fee-rates)).

<a id="rooms"></a>

### 3.4 Rooms, labs and class hours

**Academics → Rooms & slots**. Choose one branch at the top left first: each branch has its own rooms.

![Rooms](../screenshots/guide-en/22-rooms.png)

<!-- legend:22-rooms -->
Legend: **1** New room (name, type, seats) · **2** Room rules: which course in which room · **3** Time slots of the day
<!-- /legend -->

1. **New room** [1]: name, type and seats (e.g. Lab 1, computer lab, 20 seats).
2. **Room rules** [2]: which kind of course may use which kind of room. A category without a tick can use any room.
3. **Time slots** [3]: the class hours of the day. **New time slot**: from, to and a name.

A full room cannot be booked: while enrolling, IMS checks the free seats over the whole course, so the number of seats is always right.

<a id="deactivate"></a>

### 3.5 Switch off instead of delete

Courses, programmes, pace plans, rooms, class hours, fee types and discounts are not deleted, because old students and invoices still need their names. You switch them off:

![Deactivate](../screenshots/guide-en/28-deactivate.png)

<!-- legend:28-deactivate -->
Legend: **1** (see) Who still uses it; nothing they have is changed · **2** Deactivate (Activate brings it back)
<!-- /legend -->

The window tells you who still uses the item; the students keep what they have [1]. After **Deactivate** [2] it is no longer offered to new students. **Activate** brings it back at any time. Filter the list by status **Inactive** to find it.

<a id="calendar"></a>

### 3.6 Calendar and holidays

**Academics → Calendar**

![Calendar](../screenshots/guide-en/23-calendar.png)

<!-- legend:23-calendar -->
Legend: **1** Load the national holidays · **2** Add a holiday · **3** Weekly off days · **4** Close today, or open again
<!-- /legend -->

1. **Load Pakistan holidays** [1] adds the public and religious holidays of the year in one click. Religious dates are estimates: press **Confirm date** after the moon is sighted.
2. **Add holiday** [2], or click a day in the calendar, for your own closures. Click a holiday to change or delete it.
3. **Weekly off days** [3]: the days on which the institute is closed every week.

**Closed today**

Heavy rain, a strike, no electricity? Press **Closed today** [4] and confirm.

![Close the institute today](../screenshots/guide-en/2c-closed-today.png)

<!-- legend:2c-closed-today -->
Legend: **1** (see) How many students, and how many days · **2** Close today
<!-- /legend -->

1. Read the line [1] first: it says how many students are concerned and by how many days their fee dates move.
2. Press **Closed today** [2]. Classes that have not been held and their unpaid fees move later. A message says what was done.
3. Closed by mistake, or work goes on after all? The same button is now called **Open again**. It brings the old dates back.

**A holiday on another day**

![Add a holiday](../screenshots/guide-en/2d-holiday-form.png)

<!-- legend:2d-holiday-form -->
Legend: **1** Date of the holiday · **2** All branches or one · **3** Closed, or a day with classes · **4** (see) What it changes for the students · **5** Save
<!-- /legend -->

1. Write the date [1] and the name.
2. **Applies to** [2]: all branches, or only one.
3. **Institute is closed** [3]: switch it off for a day that has a name but where classes still run.
4. Read the line [4] about the students, then **Save** [5].

**What moves, and what does not**

- **Amounts never change**, only dates. Paid fees stay as they are.
- If you delete the holiday, switch it off or move it to another date, the fee dates come back by themselves.
- Coming back never makes a student late: a due date that is already over becomes today. A fee that was late before stays late.
- A late fine that was already charged stays. The message tells you how many; waive them by hand if you wish.
- A date you typed yourself, for example with **Shift schedule**, counts as the new plan.
- If a seat was given to somebody else meanwhile, that student keeps the later dates and the office gets a notification.
- For a holiday of one branch only the students of that branch move.

To switch this off, see **Working days** in the general settings ([2.6](#general-settings)).

<a id="catalog-import"></a>

### 3.7 Import courses and fees from Excel

![Import courses and fees](../screenshots/guide-en/2b-import.png)

<!-- legend:2b-import -->
Legend: **1** Empty file with samples · **2** Your present courses and fees · **3** Upload the filled file · **4** Check it; nothing is saved yet
<!-- /legend -->

**Academics → Import / export**

1. **Download:** **Excel template** [1] has example rows. **Export current catalogue** [2] gives you your own courses, programmes and fees to change.
2. **Fill in:** one row for each code. A code that exists is updated, a new code is added. Only the columns you keep in the file are changed.
3. **Upload** the file [3] and press **Check file** [4]. IMS shows every row as **New**, **Changed**, **Same** or **Wrong**, with the mistake written next to it. Nothing is saved yet.
4. **Save changes**. Wrong rows are left out; the others are saved in one go.

A price with a new start date ends the old price the day before. Nothing is ever deleted by an import.

<a id="fees"></a>

## 4. Fees, revisions, discounts and offers (owner, accountant)

<a id="fee-types"></a>

### 4.1 Fee types and late fines

![Fee types](../screenshots/guide-en/29-fee-types.png)

<!-- legend:29-fee-types -->
Legend: **1** New fee type · **2** Late fee rules · **3** Edit or switch off
<!-- /legend -->

**Fees & Billing → Fee types & late fees**

1. **Fee types** are the kinds of money you take: registration, tuition, exam, material, fine. **New fee type** [1] adds one. The three dots [3] at the end of a row edit it or switch it off. The price itself is set in **Set fee rates**.
2. **Late fee rules** [2] **→ New late fee rule**: how much a student pays when an instalment is late.
    - **Charge as**: a fixed amount or a percent.
    - **Grace days**: how many days after the due date nothing is charged.
    - **Maximum**: the fine never becomes more than this.
3. A new rule ends the old one the day before it starts.

IMS adds the fine by itself in the night, once for each late invoice. Without a rule nobody is fined.

<a id="fee-rates"></a>

### 4.2 Fee rates

**Fees & Billing → Set fee rates**

![Fee rates](../screenshots/guide-en/24-fee-rates.png)

<!-- legend:24-fee-rates -->
Legend: **1** Revise fees (many at once) · **2** New rate · **3** Change one price from a date
<!-- /legend -->

1. **New rate** [2]: fee type (registration, tuition, exam, certificate), course or programme, pace, branch (optional), amount, start date.
2. **Change price** [3] sets a new price from a future date. Past, current and scheduled prices stay visible; old invoices keep their old price.

**Correct amount** is only for a typing mistake in a price that has not been used yet. To raise a fee, always use **Change price**.

<a id="price-list"></a>

### 4.3 Price list for visitors

![Price list](../screenshots/guide-en/2a-price-list.png)

<!-- legend:2a-price-list -->
Legend: **1** Search a course or fee · **2** Everything, general fees, courses or programmes · **3** Fees of another day · **4** Print for the counter
<!-- /legend -->

**Fees & Billing → Price list** shows all fees that count today on one page: general fees, course fees for each pace, and programmes.

1. Choose another **date** [3] to see the prices of that day, for example after an announced increase.
2. Show only general fees, courses or programmes [2], or search one course [1].
3. **Print** [4] it for the reception or the notice board, on A4 or as an 80 mm slip. Nobody can change a price here.

<a id="fee-revision"></a>

### 4.4 Fee increase or change

**Set fee rates → Revise fees**, or **Fees & Billing → Fee increase / change**

![Fee revision](../screenshots/guide-en/25-fee-revision.png)

<!-- legend:25-fee-revision -->
Legend: **1** (see) Four steps: what, who, preview, confirm · **2** New amount · **3** Or a percent change · **4** Continue
<!-- /legend -->

1. Step 1 [1]: which fees change (all, by fee type, programme or course).
2. New amount [2] or percent change [3], effective date, branch. **Continue** [4].
3. Step 2: new students only, or also existing students' future instalments.
4. Step 3 previews every changed line; step 4 confirms with a reason. Nothing changes before confirmation, and a revision can be undone. Report: **Reports → Fee revision impact**.

**Who pays the new price?** in step 2 has four answers: only new admissions; also invoices not yet issued; also issued but unpaid invoices; or only students you choose. Students with a **price lock** keep their old fee when you leave that switch on.

**Undo:** open the revision in the list and press **Undo this revision**. This works as long as nobody has paid a changed invoice.

<a id="discounts"></a>

### 4.5 Discounts, scholarships and coupon codes

**Fees & Billing → Discount schemes**

![Discounts](../screenshots/guide-en/26-discounts.png)

<!-- legend:26-discounts -->
Legend: **1** New discount or scholarship · **2** (see) Coupon code typed on the form
<!-- /legend -->

1. **New discount** [1]: amount or percent, fee types, validity, usage limit, optional coupon code [2].
2. **Needs approval**: a manager approves before it applies.
3. Discounts do not add up: on each fee line the single best discount applies.
4. A one-time discount for one student is typed while enrolling: see **Manual discount** in [5.6](#enrol).

<a id="offers"></a>

### 4.6 Offers and coupon cards

**Fees & Billing → Offers & coupons**

![Offers and coupons](../screenshots/guide-en/57-promotions.png)

<!-- legend:57-promotions -->
Legend: **1** New offer · **2** Send the offer by WhatsApp / SMS / e-mail · **3** Performance report · **4** (see) An offer with its shared coupon code
<!-- /legend -->

1. **New offer** [1]: e.g. "20 % off registration until 31 March", fee types, branches, programmes, card design.
2. **Send offer** [2]: to students, inquiries or contacts by WhatsApp, SMS or e-mail, each with a personal or shared coupon code.
3. **Performance report** [3]: people reached, codes used, discount given, fees billed.

Printed coupon cards carry a QR code that opens the online registration form with the code filled in. A code is checked live on the form and at enrolment (validity, branch, programme, one use per student).

**Making an offer** has three steps:

1. **Offer**: a name, percent or amount, which fees, first and last day.
2. **Rules**: which branches, programmes or courses; how often it may be used in total; one use per student; whether it may be added to another discount; whether a manager must approve.
3. **Card look**: design, colour, headline and terms in English and Urdu, with a live preview.

**Coupons of an offer:** open the offer. **Shared code** is one code for everybody, e.g. on a poster. **Batch codes** are many codes that work once each, for printed cards. **Print A4 sheet** gives ten cards on a page. **Pause** stops the offer, **Cancel coupon** stops one code.

<a id="send-offer"></a>

### 4.7 Send an offer

**Fees & Billing → Offers & coupons → Send offer**

1. **Which offer:** choose it, and whether everybody gets the same code or each person a personal code.
2. **Who gets it:** search students, inquiries or contacts by name or phone and add them.
3. **How and what to say:** WhatsApp, SMS or e-mail, the language and the text. The preview shows what the person will read.
4. **Send now**. Nothing goes out before you press this button. People who did not agree to messages are left out, and you see how many.

<a id="reception"></a>

## 5. Admission and enrolment (receptionist)

**Admission** writes down who the student is. **Enrolment** puts the student in a programme, at an hour, with a fee schedule. A student is admitted once and can be enrolled many times.

<a id="students"></a>

### 5.1 Students list

**Students → Students**

![Students](../screenshots/guide-en/30-students.png)

<!-- legend:30-students -->
Legend: **1** New admission · **2** Search: name, mobile, admission no., CNIC · **3** Filters · **4** Export (CSV) · **5** Print
<!-- /legend -->

**New admission** [1]; search by name, mobile, admission number or CNIC [2]; **Filters** [3] (branch, status, district); export [4]; print [5].
The buttons under the search (Applicant, Active, Frozen ...) show one status with one click. Tick students to change the status of many at once ([7.4](#status-many)).

The three dots at the end of a row open, edit, enrol or change the status of that student. **Filters → Fee dues** shows only students with unpaid fees; **Archived** shows the records put away.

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

If the camera does not start, allow it in the browser, or use **Upload instead**.

**Background** in step 1 (qualification, district, blood group, admission type, how they heard about us, applied for) is optional; it is used in the reports and on the printed form. **Guardians:** a father or mother who already has another child here is found by the CNIC and shared between them. Mark one person as **Emergency contact**.

**Save & enrol** takes you straight to the enrolment of this student.

<a id="student-profile"></a>

### 5.3 Student profile

![Student profile](../screenshots/guide-en/34-student-profile.png)

<!-- legend:34-student-profile -->
Legend: **1** More: profile PDF, ID card, status, transfer · **2** Enrolments & fees · **3** Documents · **4** Enrol in a programme · **5** Change status: freeze, inactive, re-join ...
<!-- /legend -->

1. **More** [1]: admission form PDF, ID card, send the profile by WhatsApp / e-mail, transfer to another branch.
2. **Enrolments & fees** [2]: courses, schedules and fees; **Documents** [3]: scanned CNIC, results.
3. **Enrol** [4] starts an enrolment. "Due now" and "Paid" under the photo show the balance at a glance.
4. **Change status** [5]: freeze, inactive, re-join, drop, completed ([7](#lifecycle)).

**Edit** (at the top) opens the same five steps as a new admission:

![Edit a student](../screenshots/guide-en/36-student-edit.png)

<!-- legend:36-student-edit -->
Legend: **1** The same five steps as an admission; click any step · **2** Applied for: search and add programmes · **3** Save changes from any step · **4** Or go on to the next step
<!-- /legend -->

Go to any step by clicking it [1]. **Applied for** [2]: search the programmes the student is interested in; they are ticked on the printed admission form (enrolment is separate). **Save changes** [3] saves from any step; **Continue** [4] goes to the next one.

The other tabs of the profile: **Overview** (personal details), **Contacts** (numbers, guardians and which messages they allow), **Notes** (remarks only the staff can see), **Marks & fees** ([7.1](#marks-fees)) and **Timeline** ([7.5](#timeline)).

<a id="student-documents"></a>

### 5.4 Documents of a student

![Documents of a student](../screenshots/guide-en/38-student-documents.png)

<!-- legend:38-student-documents -->
Legend: **1** Documents tab · **2** Add a document or scan · **3** (see) Click a document to open it
<!-- /legend -->

Open the student → **Documents** [1]

1. **Add document** [2]: choose the kind (CNIC front, CNIC back, result card, domicile ...), then take a photo or choose a scan or PDF.
2. **Still to collect** lists the papers that are missing. They can be added any day.
3. Click the picture [3] to look at it. **Download** opens the file; **Remove** deletes a wrong one.

The files are private: only staff with the permission for documents can open them. The kinds are set in **Form lists** ([2.7](#form-lists)).

<a id="transfer"></a>

### 5.5 Transfer to another branch, and archive

![The More menu of a student](../screenshots/guide-en/37-student-more.png)

<!-- legend:37-student-more -->
Legend: **1** More · **2** Admission form for the file (A4) · **3** ID card · **4** Transfer to another branch · **5** Archive
<!-- /legend -->

**Transfer:** open the student → **More** [1] **→ Transfer to another branch** [4]

1. **Branch:** choose the new branch.
2. **Date & reason:** from which day, and why.
3. **Confirm**. The history goes with the student. The remaining courses and the coming fees continue at the new branch, which gives a class and a seat.

**What happens to the money?**

- Invoices that are already issued stay with the old branch, and the student pays them there.
- Fees paid in advance go with the student. They first settle what the old branch is still owed; the rest pays the fees at the new branch. The student does not pay twice.
- In the receipts of the new branch this money is called **Moved from another branch**. It is not counted as money of the day, because the cash stayed in the old branch. The accounts show under **Student Advances with Other Branches** what one branch owes the other.
- Moved by mistake? The new branch opens that receipt and presses **Void**: the advance goes back to the old branch.

**Archive:** for a record that should no longer be in the lists, for example a double entry. **More → Archive** [5]. Fees and history are kept. A student with unpaid fees cannot be archived. **Filters → Archived** shows the record again, with **Restore**.

The same menu prints the **Admission profile** [2] for the paper file and the **Student ID card** [3].

<a id="enrol"></a>

### 5.6 Enrolment: programme, seat, fees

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

A receptionist sees "Ask a manager" here. The box appears only while **Allow manual discount** is on in **General settings** ([2.6](#general-settings)). A manual discount does not add up with others: the better one counts.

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

Enrolment, invoices, receipt and accounts are saved together: either everything is saved or nothing is. A double click on **Confirm** cannot enrol twice.

![Enrolment details](../screenshots/guide-en/46-enrolment-show.png)

<!-- legend:46-enrolment-show -->
Legend: **1** Print schedule · **2** Statement of this enrolment
<!-- /legend -->

From the enrolment: **Print schedule** [1] and **Statement** [2] (every invoice and payment of this enrolment).

**What a student normally pays:** the registration fee on the first day, one tuition fee for each course when it starts, and the certificate or exam fee at the end. The fee schedule shows every one of them with its date.

<a id="enrolments"></a>

### 5.7 Enrolments: find one, move the start

![Enrolments](../screenshots/guide-en/49-enrolments.png)

<!-- legend:49-enrolments -->
Legend: **1** Quick filter by status · **2** Find a student · **3** Click a row to open the enrolment · **4** Print
<!-- /legend -->

**Students → Enrolments** lists every enrolment with programme, pace, start, status and open fees. **New enrolment** starts one. Search a student [2], choose a status [1], or print the list [4]. **Filters** find, for example, everybody with a discount or with unpaid fees.

Click a row [3] to open an enrolment and see its courses (room, hour, teacher, dates) and its fees. From here you can **Collect fee**, **Print schedule** and open the **Statement**.

**Shift schedule** (manager): the student starts the next course later, for example because of a journey.

1. Press **Shift schedule** and choose the **New start of the next course**.
2. Write the reason and press **Shift**. The courses that have not started and their unpaid fees move with it. Paid fees do not change.

For a long break use **Freeze** instead ([7.2](#freeze)): it also frees the seat for others.

<a id="collections"></a>

## 6. Collecting fees (receptionist, accountant)

<a id="collect"></a>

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

**Include upcoming** shows fees that are not due yet, if the student wants to pay ahead. **Next student** starts again with an empty page.

<a id="advance-refund"></a>

### 6.2 Advance and refund

**A student paid too much, or pays ahead.** The extra money stays with the student as **Advance / credit**. On **Collect fee**, **Use credit now** pays the open fees with it. No cash is taken.

**Give the money back:**

1. Open the receipt in **Fees & Billing → Receipts**.
2. Press **Refund**, write the amount (not more than the unused advance), the method and the reason.
3. **Pay back**. The refund has its own number, and it is taken off the day cash book and the accounts.

Money that already pays an invoice cannot be refunded directly. First cancel the invoice ([6.7](#invoices)); then it becomes advance.

**A refund was entered by mistake** (accountant, manager): open the receipt, find the refund under **Refunds** and press **Cancel refund** [1].

![Cancel a refund](../screenshots/guide-en/5r-refund-cancel.png)

<!-- legend:5r-refund-cancel -->
Legend: **1** Cancel a refund entered by mistake (reason required)
<!-- /legend -->

Write the reason. Do this only when the money was not paid out, or came back: the amount is the student's advance again, and the day book and the accounts are corrected. A refund of a closed day can be cancelled after the day is opened again ([6.10](#day-book)).

<a id="today-desk"></a>

### 6.3 Today: fees to collect

**Fees & Billing → Today: fees to collect**: who should pay today and whom to call.

![Today desk](../screenshots/guide-en/51-today-desk.png)

<!-- legend:51-today-desk -->
Legend: **1** Group by teacher, class, time or programme · **2** Overdue only · **3** Call · **4** WhatsApp with a ready message · **5** Remind · **6** Will pay on (promise date) · **7** Collect · **8** Collection sheet (A4)
<!-- /legend -->

1. Group by teacher, class, time or programme [1]; show **Overdue** only [2].
2. Per student: **Call** [3], **WhatsApp** with a ready message [4], **Remind** [5], **Will pay on** [6] (promise date: the student leaves the list until then), **Collect** [7].
3. **Collection sheet** [8] prints today's list with tick boxes: by teacher, room, hour or programme, or everyone in one list.

At the top you see what is expected today, what has come in and what is still open. Further down: **New admissions** who have not paid their first fee, **Classes today** room by room, and the **Next 14 days**. A student who did not keep a promise comes back to the list, marked as missed.

<a id="upcoming"></a>

### 6.4 Coming schedule

![Coming schedule](../screenshots/guide-en/5c-upcoming.png)

<!-- legend:5c-upcoming -->
Legend: **1** How many days ahead · **2** (see) Darker = more money due that day; click a day · **3** (see) Day, students and amount · **4** Collect early
<!-- /legend -->

**Today: fees to collect → Next 14 days → Open schedule**: which fees fall due in the next days.

1. Choose 7, 14 or 30 days [1]. The darker the day [2], the more money falls due.
2. Click a day to see its students [3]; group them by teacher, class, time or programme. **Collect** [4] takes a fee early.
3. **Print sheet for this day** gives the list with tick boxes.

Use it on Thursday to prepare the calls for the next week.

<a id="remind-many"></a>

### 6.5 Reminders to many students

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

<a id="fee-day"></a>

### 6.6 Daily fee print (by class hour)

**Fees & Billing → Daily fee print**: every invoice and receipt of one day, grouped by class hour.

![Daily fee print](../screenshots/guide-en/52-fee-day.png)

<!-- legend:52-fee-day -->
Legend: **1** Previous / next day · **2** Due or paid · **3** One hour or all hours · **4** Print all · **5** Send to students
<!-- /legend -->

Pick the day [1], due or paid [2], one hour or all [3]; **Print all** [4] or **Send to students** [5] by WhatsApp.

To print only some students, tick them:

![Print the ticked students](../screenshots/guide-en/5a-fee-day-print.png)

<!-- legend:5a-fee-day-print -->
Legend: **1** Tick the students · **2** Print the ticked ones · **3** (see) What to print: both, invoices, receipts, or the day list
<!-- /legend -->

Tick the students [1] and press **Print** [2]. In the menu [3] choose **Invoices and receipts**, **Invoices only**, **Receipts only**, or **Day list with tick boxes**. In the preview choose A4 or 80 mm for the thermal printer. Everything comes in one file, so you print once.

<a id="invoices"></a>

### 6.7 Invoices

An **invoice** says what the student has to pay. A **receipt** says what the student has paid.

**Fees & Billing → Fee invoices**

![Fee invoices](../screenshots/guide-en/53-invoices.png)

<!-- legend:53-invoices -->
Legend: **1** Filters: status, dates, branch · **2** Search an invoice or student · **3** (see) Scheduled: issued on its date automatically
<!-- /legend -->

1. **Filters** [1]: status, due date, branch, only overdue. Search a number or a student [2].
2. *Scheduled* invoices [3] are issued by IMS on their date. The late fine is added by the late-fee rule.

Open an invoice:

- **Collect fee** takes the money for it.
- **Issue now** makes a scheduled invoice due today, if the student wants to pay early.
- **Edit** changes the lines of an invoice that has not been issued yet.
- **Void** (accountant, manager) cancels a wrong invoice, with a reason. Money already paid on it stays with the student as advance.
- **Print** and **Send** by WhatsApp or e-mail.

**More time, or no late fee** (accountant, manager): press **More** on an issued invoice that is not fully paid.

![Change the due date or waive the late fee](../screenshots/guide-en/5s-invoice-more.png)

<!-- legend:5s-invoice-more -->
Legend: **1** Another due date · **2** Waive the late fee, all or a part
<!-- /legend -->

- **Change due date** [1]: give the new date and the reason. Late fees count from the new date. A late fee that is already on the invoice stays.
- **Waive late fee** [2]: all of it or a part, with the reason. IMS does not add it again. A late fee that is already paid cannot be waived.

| Status | Meaning |
|---|---|
| Scheduled | Planned for later; not due yet |
| Issued | The student has to pay it |
| Part paid | A part has been paid |
| Paid | Nothing is open |
| Overdue | The due date has passed |
| On hold | The student is on a break; it waits |
| Void | Cancelled |

<a id="receipts"></a>

### 6.8 Receipts

**Fees & Billing → Receipts**, open a receipt:

![Receipt](../screenshots/guide-en/54-receipt.png)

<!-- legend:54-receipt -->
Legend: **1** Print · **2** Send by WhatsApp / e-mail · **3** Void (reason required)
<!-- /legend -->

1. **Print** [1]: A4, A4 black & white, or an 80 mm slip for the thermal printer. A receipt can be printed again at any time.
2. **Send** [2] by WhatsApp, SMS or e-mail. The student gets a link that works for 7 days.
3. **Void** [3] a wrong receipt, with a reason. It is never deleted: the invoice opens again and the accounts are corrected. A receipt of a closed day can be cancelled only after the day is opened again ([6.10](#day-book)).

The photo of the slip or cheque is under **Attachments**; **Attach a file** adds one later. Receipt numbers run without a gap in every branch.

<a id="statement"></a>

### 6.9 Statement of a student

![Statement](../screenshots/guide-en/5b-statement.png)

<!-- legend:5b-statement -->
Legend: **1** (see) What the student owes now · **2** (see) Each invoice and receipt, oldest first · **3** Print the statement · **4** Collect a fee
<!-- /legend -->

The **Statement** button is on the student, the enrolment, the invoice and the collect page. It shows every invoice, payment and refund of the student in order [2], with the balance after each line, and the coming fees at the end. The balance of today is at the top [1]. **Print** [3] it on A4 or as an 80 mm slip when a parent asks what has been paid. **Collect fee** [4] opens the counter when they want to pay.

<a id="day-book"></a>

### 6.10 Day book and closing the day

**Fees & Billing → Day cash book**

![Day book](../screenshots/guide-en/55-daybook.png)

<!-- legend:55-daybook -->
Legend: **1** Close the day (count the cash drawer)
<!-- /legend -->

Totals by method and by cashier. **Print** gives the day on paper. At the end of the day count the drawer and **Close the day** [1]; the difference (if any) is recorded.

1. **Cash expected in drawer** is what IMS has counted. Count the real money and write it under **Cash counted**.
2. If the two are different, write in **Note** why.
3. After closing, no receipt of that day can be added or cancelled. Close only when all receipts are written.

**Closed by mistake, or a receipt is missing?** The owner, the head office or the branch manager opens the page of that day and presses **Open the day again** [1], with a reason.

![Open a closed day again](../screenshots/guide-en/5t-day-reopen.png)

<!-- legend:5t-day-reopen -->
Legend: **1** Open the closed day again (reason required)
<!-- /legend -->

Make the correction, count the cash and close the day once more. The first closing stays on record, with the name and the reason. If later days are closed too, open the last one first.

<a id="defaulters"></a>

### 6.11 Defaulters

**Fees & Billing → Defaulters**

![Defaulters](../screenshots/guide-en/56-defaulters.png)

<!-- legend:56-defaulters -->
Legend: **1** Filters: days late, branch, programme · **2** More actions per student · **3** Export
<!-- /legend -->

Filter by days late, branch or programme [1]; per student actions [2] (call, remind, promise); export [3].

**Late at least** shows only students who are 7, 15, 30, 60 or 90 days late. Start with the oldest dues.

<a id="lifecycle"></a>

## 7. Student status and history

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

<a id="marks-fees"></a>

### 7.1 Marks, fees and status of one student

**Students → open a student → Marks & fees**

![Marks & fees](../screenshots/guide-en/c1-marks-fees.png)

<!-- legend:c1-marks-fees -->
Legend: **1** Marks & fees tab · **2** (see) Status of each enrolment · **3** Change status: freeze, inactive, re-join, drop, complete · **4** (see) Marks per course: who entered them and when · **5** (see) Result: percentage and grade
<!-- /legend -->

Open **Marks & fees** [1]. Each enrolment shows its status [2] and the **Change status** menu [3] of this enrolment. The **Change status** button under the photo is for the whole student. Below: marks of
every course with the teacher who entered them and the date [4], the result and grade [5], attendance, retakes and
**Fees: what is due when** (every invoice, due date, paid, balance, on hold).

<a id="freeze"></a>

### 7.2 Freeze or mark inactive

**Marks & fees → Change status → Freeze** (or **Mark inactive**)

![Freeze](../screenshots/guide-en/c2-freeze.png)

<!-- legend:c2-freeze -->
Legend: **1** Effective date · **2** Expected return (optional) · **3** Reason (required, kept in the history) · **4** (see) Runs are paused, seats released · **5** (see) Future fees go on hold · **6** Confirm
<!-- /legend -->

1. Effective date [1]; expected return [2] if known.
2. Reason [3] (required; it is kept in the history).
3. Check the preview: courses become **Paused** [4], future fees **Put on hold** [5]. Tick an unpaid invoice to cancel it.
4. **Freeze** [6].

<a id="rejoin"></a>

### 7.3 Re-join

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

Then press **Re-join** [4]. Held fees are released with the new dates; the amounts stay the same.

**Drop** and **Complete** work the same way. Drop can also refund paid money in the same step.
**Returning student:** in **New admission** the duplicate check (CNIC or mobile) finds the old record and offers
**Returning student: enrol in a new course**; no second record is made.

<a id="status-many"></a>

### 7.4 Change the status of one or many students

**Students → Students**: tick the students and press **Change status**. For one student it is also in the row menu (three dots) and on the profile.

![Status of many students](../screenshots/guide-en/c9-status-many.png)

<!-- legend:c9-status-many -->
Legend: **1** What happened · **2** From which date · **3** Reason (required) · **4** (see) Preview: how many students, seats and fees · **5** Confirm
<!-- /legend -->

1. What happened [1]: freeze, mark inactive, re-join, drop or completed. Only what is possible for these students is offered.
2. Date [2] and reason [3].
3. The preview [4] says how many students will change, how many seats become free and how many fees go on hold. Students who cannot change are skipped, with the reason.
4. Confirm [5]. A progress bar runs while IMS works through the students. To drop many students at once you first type their number, so it cannot happen by mistake.

<a id="timeline"></a>

### 7.5 Timeline and printed history

**Student → Timeline**

![Timeline](../screenshots/guide-en/c4-timeline.png)

<!-- legend:c4-timeline -->
Legend: **1** Timeline tab · **2** Show: status changes, payments, marks ... · **3** Print history · **4** (see) Each change with reason, who and when
<!-- /legend -->

**Timeline** [1] lists every event, newest first. **Show** [2]: status changes, enrolments, payments, marks,
certificates, messages, transfers, documents; also by enrolment and dates. Each line has the reason, who and when [4].
**Print history** [3] gives an A4 report: enrolments, marks per course, fee schedule and the full timeline.

<a id="lifecycle-report"></a>

### 7.6 Report: active, left and returned

**Students → Active, left & returned**

![Lifecycle report](../screenshots/guide-en/c5-lifecycle-report.png)

<!-- legend:c5-lifecycle-report -->
Legend: **1** (see) Students by status: active, frozen, completed ... · **2** (see) Enrolments by status · **3** (see) Who left or came back, with reason · **4** (see) Follow-up list: days since, expected back
<!-- /legend -->

Students [1] and enrolments [2] by status; who left or came back in the period, with reason [3]; the follow-up list
of frozen and inactive students with days since and expected return [4]. Call them every week.

<a id="online"></a>

## 8. Online registration, inquiries and appointments

Public pages let people register or book a visit from a Facebook post, a WhatsApp status or a printed QR poster.
Every online form arrives as **Pending**: nobody becomes a student until staff approve.

<a id="public-pages"></a>

### 8.1 Turn the public pages on

**Settings & Admin → Public pages** (owner, branch manager)

![Public pages](../screenshots/guide-en/80-online-settings.png)

<!-- legend:80-online-settings -->
Legend: **1** Online registration · **2** Appointment booking · **3** Course list · **4** Fields on the registration form · **5** Save settings
<!-- /legend -->

1. Switch on **Online registration** [1], **Appointment booking** [2] and the **Course list** [3].
2. Choose the form fields [4] (CNIC, city, preferred time, coupon, photo), then **Save settings** [5]. Below: visit types, opening hours, daily limits.

- **Booking:** the visit types (counselling, demo class, admission, test), the opening hours, how long a visit takes, how many visitors at the same time, and how many days ahead.
- **Automatic replies:** the messages for "received", "approved", "rejected", "visit booked", in English and Urdu.
- **Daily limits:** the most forms and bookings a day, against misuse.
- **Show fees on the course list**: on or off.

<a id="campaign-links"></a>

### 8.2 Campaign links (Facebook, WhatsApp, posters)

**Messages → Campaign links**

![Campaign links](../screenshots/guide-en/81-online-links.png)

<!-- legend:81-online-links -->
Legend: **1** New campaign link · **2** Copy the short link · **3** Copy WhatsApp text · **4** QR & poster · **5** Pause
<!-- /legend -->

1. **New link** [1]: one short link per campaign (e.g. "Facebook December"), with optional coupon and expiry.
2. Copy the link [2] or a ready WhatsApp text [3]; print a **QR & poster** [4]; **Pause** [5] when the campaign ends.

Each link counts visits and forms, so you see which campaign brings students.

<a id="visitor-pages"></a>

### 8.3 What the visitor sees (phone)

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

<a id="online-inbox"></a>

### 8.4 Approve online registrations

**Students → Online registrations**

![Online registrations](../screenshots/guide-en/87-online-inbox.png)

<!-- legend:87-online-inbox -->
Legend: **1** Registrations · **2** Bookings · **3** (see) Pending count · **4** Open a registration
<!-- /legend -->

Click a pending form [4] to open it. The tab **Bookings** [2] shows the visits that people booked themselves.

![Review a registration](../screenshots/guide-en/88-online-review.png)

<!-- legend:88-online-review -->
Legend: **1** Approve & admit · **2** Reject (with reason) · **3** Edit
<!-- /legend -->

1. **Approve & admit** [1] opens the admission form already filled; **Reject** [2] with a reason; **Edit** [3] to correct.
2. "Already on file" means the same mobile or CNIC exists: link to the existing student instead of creating a duplicate.

<a id="inquiries"></a>

### 8.5 Inquiries

An inquiry is somebody who asked about a course but is not a student yet.

**Students → Inquiries**

![Inquiries](../screenshots/guide-en/89-crm-leads.png)

<!-- legend:89-crm-leads -->
Legend: **1** New inquiry · **2** Follow up today
<!-- /legend -->

1. **New inquiry** [1]: a name and one phone number are enough. Add the course, how they heard about you and **Next follow-up**: the day you want to call again. If the number is already known, IMS tells you.
2. The counters show the way of every inquiry: new, contacted, appointment, visited, admitted, lost. Click one to see its people.
3. Open an inquiry to write down what happened: **Log a call**, **Add a note**, **Book appointment**.
4. **Start admission** opens the admission form. When the student is saved, the inquiry is marked as admitted.
5. **Mark as lost** asks for the reason. After some months you see why people do not come.

**Permission to message:** tick a channel only if the person said yes. **Stop messages** ends all messages to this person.

<a id="crm-today"></a>

### 8.6 Today: calls and visits

![Today](../screenshots/guide-en/8b-crm-today.png)

<!-- legend:8b-crm-today -->
Legend: **1** (see) Today's visits · **2** (see) Inquiries to call today · **3** (see) New inquiries without a person · **4** (see) Students to call about fees
<!-- /legend -->

**Students → Inquiries → Today** is the call list of the reception: inquiries to call today [2], appointments today [1], new inquiries that belong to nobody yet [3], and fee follow-ups [4]. Work through it every morning until it says **All done for today**.

<a id="appointments"></a>

### 8.7 Appointments

**Students → Appointments**

![Appointments](../screenshots/guide-en/8a-crm-appointments.png)

<!-- legend:8a-crm-appointments -->
Legend: **1** New appointment · **2** Day view · **3** Week view
<!-- /legend -->

1. **New appointment** [1]: with whom, the type (counselling, visit, demo class, fee follow-up), day, time, how long, which member of staff and room.
2. **Remind them**: 1 hour, 3 hours or 1 day before, by message, if the person allowed it.
3. Day [2] or week [3] view; **Mine** shows only your own.
4. After the visit press **Mark done** or **Did not come**.

If the person or the room is already booked at that time, IMS warns you; you can still save.

<a id="messages"></a>

## 9. Messages: WhatsApp, SMS and e-mail

IMS only writes to people who agreed. The switches for WhatsApp, SMS and e-mail are next to each number of a student or guardian.

<a id="message-list"></a>

### 9.1 Message list

**Messages → Messages**

![Messages](../screenshots/guide-en/70-messages.png)

<!-- legend:70-messages -->
Legend: **1** New message · **2** Waiting to be sent · **3** Failed (with reason; resend)
<!-- /legend -->

**New message** [1]; **Waiting** [2] to be sent; **Failed** [3] with the reason (resend from the row).

Without any paid service, WhatsApp works in **click-to-chat** mode: staff press the button, WhatsApp opens with the message ready, staff press Send.

After you pressed Send in WhatsApp, press **I sent it**, so that the message leaves the waiting list.

<a id="compose"></a>

### 9.2 New message to a group

![New message](../screenshots/guide-en/71-compose.png)

<!-- legend:71-compose -->
Legend: **1** Who: branch, programme, fee status, student status · **2** Continue: write, preview, send
<!-- /legend -->

Choose who [1]: branch, programme, fee status, student status. The box on the right counts how many can be reached on each channel. **Continue** [2] to write, preview and send.

1. **Who:** the box shows how many students match and how many can be reached.
2. **Message:** start from a ready message or write your own. Tap a name such as `{student_name}` to put it in; every student gets his or her own name.
3. **Check and send:** read the preview, then **Send**.

If your institute uses the **AI assistant**, it can write a draft or translate it. Always read the draft before you send it.

<a id="templates"></a>

### 9.3 Templates

**Messages → Templates**: the wording of each automatic message, in English and Urdu.

![Templates](../screenshots/guide-en/72-templates.png)

<!-- legend:72-templates -->
Legend: **1** Open a template to edit its wording · **2** (see) Each template in English and Urdu
<!-- /legend -->

Open a template [1] to edit it; placeholders such as `{student_name}`, `{balance}`, `{due_date}` are filled in when sending.

The preview at the side shows the message with example names. **Restore default text** brings back the original. **Use this template** off stops this message completely.

<a id="reminder-rules"></a>

### 9.4 Automatic reminder rules

**Messages → Reminder rules**

![Reminder rules](../screenshots/guide-en/73-rules.png)

<!-- legend:73-rules -->
Legend: **1** Add rule (e.g. 3 days before the due date) · **2** Edit a rule; the switch turns it on / off
<!-- /legend -->

**Add rule** [1]: what happens (fee due, fee overdue, payment received, class start, birthday), how many days before or after, at what time, by which channel and with which message. Edit a rule or switch it off [2]. A rule for one branch replaces the rule for all branches with the same timing.

<a id="reminder-plan"></a>

### 9.5 Fee reminders: what goes out and when

**Messages → Fee reminders** shows what will be sent, when and to whom:

![Fee reminders](../screenshots/guide-en/66-reminders.png)

<!-- legend:66-reminders -->
Legend: **1** Planned reminders · **2** Rules · **3** By student
<!-- /legend -->

1. **Planned** [1]: the messages of the next days. **Sent** shows what has gone out.
2. **Rules** [2]: a programme can have its own rules.
3. **Students** [3]: **Add student** to mute one student (e.g. paid in advance), until a date if you like, or to use only one channel. **Back to normal** ends it.

<a id="contacts"></a>

### 9.6 Contacts and old student lists

**Messages → Contacts** holds people you may write to who are not students now, such as students of earlier years.

**Bring in a list from Excel:** **Import contacts** has four steps [3]; **Continue** [4] goes to the next one.

![Import contacts](../screenshots/guide-en/75-contacts-import.png)

<!-- legend:75-contacts-import -->
Legend: **1** Sample file · **2** Choose your file · **3** (see) Four steps: file, columns, check, permission · **4** Continue
<!-- /legend -->

1. **File:** an Excel or CSV file [2]. **Download sample file** [1] shows how it should look.
2. **Columns:** say which column is the name, the phone, the e-mail. IMS has already guessed.
3. **Check:** new, already there, or with a problem. Nothing is saved yet.
4. **Permission:** choose the channels these people agreed to and tick the confirmation. Without it they are saved, but nobody can write to them.
5. **Start import**.

**Tags** such as "2024 batch" help you to find a group later.

<a id="campaigns"></a>

### 9.7 Campaigns

![New campaign](../screenshots/guide-en/76-campaign-new.png)

<!-- legend:76-campaign-new -->
Legend: **1** Who: students, inquiries or contacts · **2** Narrow the group · **3** (see) Steps: who, message, review, send · **4** Continue
<!-- /legend -->

**Messages → Campaigns → New campaign**: one message to many people, for example a new batch. The steps are at the top [3]; **Continue** [4] goes to the next one.

1. **Who:** students, inquiries and imported contacts [1], with filters [2] such as course or tag.
2. **Message:** channels, language, a saved template or your own text.
3. **Review:** how many will receive it, and how many are left out and why.
4. **Send:** now, or **Schedule for later**.

Open the campaign later to see what was sent, what waits and what failed. **Cancel campaign** stops the messages that have not gone out yet.

<a id="providers"></a>

### 9.8 Providers and quiet hours

**Messages → Providers**

![Messaging providers](../screenshots/guide-en/74-providers.png)

<!-- legend:74-providers -->
Legend: **1** Send a test · **2** Save settings (channels, quiet hours)
<!-- /legend -->

**Send a test** [1]; **Save settings** [2] (default channels, language, quiet hours: nothing is sent at night). The secret keys of the services are never shown on the screen; the person who looks after your computer system puts them in.

**Daily limit of automatic messages** protects you against a surprise on the bill. **Weekly fee schedule e-mail** sends the unpaid fees of the next week to the addresses you write there.

<a id="teachers"></a>

## 10. Teachers: classes, attendance and marks

A teacher signs in with their own login and sees only their own classes and students.

<a id="my-classes"></a>

### 10.1 My classes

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

<a id="attendance"></a>

### 10.2 Attendance

**Academics → Attendance**

![Attendance](../screenshots/guide-en/90-attendance.png)

<!-- legend:90-attendance -->
Legend: **1** Present · **2** Absent (or leave / late) · **3** Mark the rest present
<!-- /legend -->

1. Choose date, room and time slot at the top.
2. **Present** [1] or **Absent** [2] (also leave, late) per student, or **Mark the rest present** [3].

The line at the top counts present, absent, leave and not marked. Everything is saved at once; there is no Save button. A wrong mark is corrected by pressing the right one. If the student list is empty, look at the date, the room and the branch.

<a id="marks"></a>

### 10.3 Marks, retakes and result card

**Academics → Marks**

![Marks](../screenshots/guide-en/91-marks.png)

<!-- legend:91-marks -->
Legend: **1** Search a student · **2** Filters: course, status, period · **3** Open a row to enter marks
<!-- /legend -->

Search [1] or filter [2], open a course run [3] and enter each student's marks. Result and grade are calculated and printed on the certificate.

1. Type the marks of each part. **Pass mark** is shown below. An empty box means: not entered.
2. **Save**. The result shows pass or fail at once.
3. **Retake** for a student who failed: the old result stays in the history and the marks are empty for the new try.
4. **Result card** prints an A4 page with the marks of the student, in English, Urdu or both.

When a certificate has been issued, the marks are locked. Cancel the certificate first if they must change.

<a id="teacher-reports"></a>

### 10.4 Teacher reports

**Overview → Timetable & capacity → Open the period report**, or **Reports**: who teaches whom, when, and how full each hour is.

![Teacher reports](../screenshots/guide-en/67-teacher-reports.png)

<!-- legend:67-teacher-reports -->
Legend: **1** Report type · **2** Period · **3** Show the student names · **4** Print
<!-- /legend -->

Choose the view [1] and period [2]; **Show names** [3]; **Print** or **CSV** [4]. Teachers see their payslips under **Accounts → My payslips**.

The views: by teacher and hour, timetable grid, teacher load, courses without a teacher, and room occupancy.

<a id="teacher-permissions"></a>

### 10.5 What each teacher may do

**Settings & Admin → Teacher permissions**

![Teacher permissions](../screenshots/guide-en/c8-teacher-permissions.png)

<!-- legend:c8-teacher-permissions -->
Legend: **1** (see) One card per teacher · **2** Switch on or off (saved at once, logged) · **3** (see) Role default, or changed for this teacher
<!-- /legend -->

Search a teacher at the top. One card per teacher [1] with four switches [2]: **Enter marks**, **Mark attendance**, **See student contacts**,
**See fee status**. Each switch shows whether it is the role default or changed for this teacher [3]. Changes are
saved at once and logged in the audit log.

<a id="certificates"></a>

## 11. Certificates and ID cards (certificate officer, owner)

<a id="cert-ready"></a>

### 11.1 Students ready for a certificate

**Students → Ready for certificate**: students who completed all courses of a programme.

![Ready for certificate](../screenshots/guide-en/92-cert-eligible.png)

<!-- legend:92-cert-eligible -->
Legend: **1** Tick the students · **2** Issue certificates
<!-- /legend -->

Tick the students [1], **Issue certificates** [2].

Somebody is missing or marked as not ready? The reason is written next to the name: courses not finished, fees due, marks missing, below the pass mark, or already issued. Which of these count is set in **Certificate settings → Rules and grades**.

<a id="cert-issue"></a>

### 11.2 Issue a certificate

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

If you like, print the photo and choose how much of the result is shown. An issued certificate cannot be changed. If something is wrong, cancel it and make a new one ([11.4](#cert-issued)). Up to 50 students can be done at once.

<a id="cert-special"></a>

### 11.3 Special certificate (training, workshop, award)

![Special certificate](../screenshots/guide-en/99-cert-special.png)

<!-- legend:99-cert-special -->
Legend: **1** Training, workshop, award ... · **2** One person, students, or a list · **3** Name of the person · **4** Continue
<!-- /legend -->

**Students → Issued certificates → Special certificate**: for a training, workshop, seminar, internship, participation, achievement, appreciation or a competition winner. The person need not be a student.

1. **Type and recipient:** choose the type [1]. Then **Type a person** [2], choose **Existing students**, or **Paste a list** with one person on each line: name, father or organisation, CNIC. Write the name [3] exactly as it should be printed, then **Continue** [4].
2. **Event details:** title, dates, place, hours, position. Tick which fields are printed; **Save as default for this type** remembers it.
3. **Design:** choose one of the designs.
4. **Language and print**, other signers if needed, then the preview and **Issue**.

Each type has its own number series, for example `WSH-26-000001` for a workshop.

<a id="cert-issued"></a>

### 11.4 Issued certificates: print, cancel, reissue

**Students → Issued certificates**

![Issued certificates](../screenshots/guide-en/96-certificates.png)

<!-- legend:96-certificates -->
Legend: **1** Issue certificates · **2** Special certificate (workshop, award)
<!-- /legend -->

1. Search a name or a serial number. **Print / preview** prints the certificate again. **Send** by WhatsApp or e-mail.
2. **Revoke** cancels a certificate, with a reason. Whoever scans it now sees **REVOKED**.
3. **Reissue** cancels the old one and makes a new one with a new number, for example after a mistake in the name.
4. **Issue certificates** [1] goes to the students who are ready; **Special certificate** [2] is for events.

<a id="cert-verify"></a>

### 11.5 Verify a certificate

**Students → Verify certificate** is for the staff: type the serial number or code, or press **Scan QR**.

Anyone else can check a certificate too, by scanning its QR code or typing the serial on the public page:

![Public verification](../screenshots/guide-en/97-cert-verify.png)

<!-- legend:97-cert-verify -->
Legend: **1** Type the serial number to verify
<!-- /legend -->

The page says valid, revoked or not found. It never shows the CNIC, phone or address. How much of the name is shown is your choice.

<a id="cert-designs"></a>

### 11.6 Certificate designs

**Students → Issued certificates → Certificate designs**

![Certificate designs](../screenshots/guide-en/98-cert-designs.png)

<!-- legend:98-cert-designs -->
Legend: **1** Click a design to choose it · **2** (see) The tick shows the present default · **3** Make the chosen design the default
<!-- /legend -->

There are twelve designs, landscape and portrait.

1. Click a design [1]. The tick [2] shows which one the institute uses now.
2. **Make default** [3] makes the chosen design the one of the whole institute.
3. **Design per programme** (below the gallery): a diploma can have a formal design and a short course a simple one.

While issuing a certificate you can still take another design.

<a id="certificate-settings"></a>

### 11.7 Certificate settings

**Settings & Admin → Certificate settings** has five tabs. On the first two a **Live preview** shows a sample certificate: every change is seen at once, before you save. Above it you choose the design, the language and **Black and white print**.

**Branding**

![Certificate settings: Branding](../screenshots/guide-en/9a-cert-branding.png)

<!-- legend:9a-cert-branding -->
Legend: **1** Another logo only for certificates · **2** Registration line · **3** Who signs: name and title · **4** Picture of the signature · **5** (see) Live preview: every change shows here · **6** Save
<!-- /legend -->

1. **Certificate logo** [1]: only if certificates need another logo than the institute.
2. **Registration line** [2]: printed at the bottom, e.g. "Registered with TEVTA AJK".
3. **Signers** [3]: up to three people with name and title. **Signature image** [4]: a picture of the signature on white or transparent ground. **Add a signer** adds the next one.
4. Check the preview [5] and press **Save** [6]. New pictures appear in the preview after saving.

**Fields and print**

![Certificate settings: Fields and print](../screenshots/guide-en/9b-cert-fields.png)

<!-- legend:9b-cert-fields -->
Legend: **1** Add a field or your own line · **2** Student photo on or off · **3** How much of the result is printed · **4** QR code · **5** Watermark text · **6** Look at the preview in black and white
<!-- /legend -->

1. **Extra fields**: choose one from the list (father's name, CNIC, date of birth ...) or **Add a text line** [1] of your own. Set the order, the wording in both languages, and which designs show it.
2. **Print the photo by default** [2], with its frame and size.
3. **Results on certificate** [3]: nothing, the overall grade, or a table of all courses. **Different for some programmes** changes photo and result for one programme.
4. **Verification and security**: the QR code [4], the "Verify at ..." line, the fine border pattern, a **Watermark text** [5] and the picture of a seal.
5. **Certificate number**: how the serial number is built and how many digits it has. An example is shown.
6. **Invoices, receipts and statements**: a footer note and the accent colour of the fee papers.
7. **Public verification page**: which details a visitor sees who scans the QR code.
8. Switch on **Black and white print** [6] to see how it looks on a printer without colour.

**Rules and grades**

![Certificate settings: Rules and grades](../screenshots/guide-en/9c-cert-rules.png)

<!-- legend:9c-cert-rules -->
Legend: **1** Only when all fees are paid · **2** Only when the result is a pass · **3** Only when marks are entered · **4** Pass mark in percent · **5** (see) Grades and from which percent
<!-- /legend -->

1. Who gets a certificate: **Fees must be cleared** [1], **Result must be a pass** [2], **Marks are compulsory** [3].
2. The **Pass mark** [4] and the **Grade bands** [5], e.g. A from 80 %. **Add a band** adds one.

**Verification and e-mail**

![Certificate settings: Verification and e-mail](../screenshots/guide-en/9d-cert-verify-settings.png)

<!-- legend:9d-cert-verify-settings -->
Legend: **1** How the name shows to visitors · **2** Who gets the daily list
<!-- /legend -->

1. **Holder name on the public page** [1]: partly hidden, hidden or full. CNIC, phone and address are never shown.
2. **Defaults when issuing**: the usual language and paper.
3. **Daily e-mail** [2]: who gets the list of the certificates issued that day. Empty means no e-mail.

**Marks and GPA**

![Certificate settings: Marks and GPA](../screenshots/guide-en/9e-cert-grading.png)

<!-- legend:9e-cert-grading -->
Legend: **1** How teachers enter marks · **2** Another way for one programme
<!-- /legend -->

1. **Default grading mode** [1]: teachers enter marks, a percentage, a letter, GPA points, or only pass / fail.
2. **Mode per programme** [2]: leave **Default** unless a programme is graded in another way.
3. Further down: the pass mark of a part such as "practical", the pass mark of one course, and the GPA points of each grade.

Press **Save** on every tab you changed.

<a id="id-cards"></a>

### 11.8 Student ID cards

Cards have the size of a bank card (85.6 × 54 mm). The name, the admission number, the photo and the last valid day are always on the front.

**How the cards look: Settings & Admin → Student ID cards**

![ID card settings](../screenshots/guide-en/35-id-cards.png)

<!-- legend:35-id-cards -->
Legend: **1** Sample card · **2** Design · **3** Orientation
<!-- /legend -->

1. **Settings for**: the whole institute, or one branch with its own look.
2. Choose the **Design** [2], the colour, the **Orientation** [3], the shape of the photo and the brand colour. The preview at the side changes at once; look also at **Long names** and **Urdu**.
3. **Sample card** [1] opens the card as a PDF to print a test.

Further down you choose what is printed:

![What is printed on the card](../screenshots/guide-en/3a-card-contents.png)

<!-- legend:3a-card-contents -->
Legend: **1** Details on the front · **2** Details on the back · **3** Print the back side · **4** Days the card stays valid after the last course · **5** Whose signature · **6** Rules, one on each line · **7** Save
<!-- /legend -->

1. Tick the details of the front [1] (programme, father's name, branch) and of the back [2] (CNIC, blood group, emergency contact, home address). What is missing in the record of a student is left out.
2. **Print the back side** [3]: when it is off, the QR code moves to the front.
3. **Logo**: position, height, and whether the name of the institute stands next to it.
4. **Grace days after the last course** [4]: a card is valid until the end of the last course plus these days.
5. **Signature on the back** [5]: an empty line, or one of the signers of the certificate settings ([11.7](#certificate-settings)).
6. **Terms on the back** [6]: one rule on each line. The preview shows how many fit.
7. **3 mm bleed** only when a print shop asks for it. Then **Save** [7]. **Reset to defaults** brings back the normal card; in a branch **Use institute values** removes its own settings.

**Print one card:** open the student → **More → Student ID card**

![Print a student card](../screenshots/guide-en/3b-card-print.png)

<!-- legend:3b-card-print -->
Legend: **1** Another design only for this card · **2** Colour or black and white · **3** Landscape or portrait · **4** Print
<!-- /legend -->

You can take another design [1], colour [2] or orientation [3] only for this print. Then **Print** [4].

**Print many cards:** tick the students in **Students** and press **Print ID cards**, or filter one programme and use **Export → Print ID cards (this list)**. They come on A4 with cut marks, 10 landscape or 9 portrait cards on a page.

The QR code on the card opens a page that says whether the card is still valid.

<a id="payroll"></a>

## 12. Payroll (owner, accountant)

**Accounts → Payroll**: one payroll per branch per month. First the people, then the absences and advances of the month, then the payroll.

![Payroll](../screenshots/guide-en/a0-payroll.png)

<!-- legend:a0-payroll -->
Legend: **1** Make payroll (month) · **2** The parts of payroll: people, advances, absences, reports · **3** Click a month to open it
<!-- /legend -->

<a id="payroll-people"></a>

### 12.1 People on the payroll

![People on the payroll](../screenshots/guide-en/ac-payroll-people.png)

<!-- legend:ac-payroll-people -->
Legend: **1** Add a person · **2** (see) How the person is paid · **3** Click to open the person
<!-- /legend -->

**Payroll → People**

1. **Add person** [1]: choose a staff login, or type the name of somebody without a login, such as a guard.
2. Fill in designation, phone, CNIC, bank account and **Joined on**.
3. Click the person [3] and set the pay [2] ([12.2](#payroll-how-paid)).
4. When somebody leaves, write **Left on** in **Edit details**. Fixed pay stops after that day; fees of their classes that come in later still count.

The page of a person also has the tabs **Absences**, **Advances**, **Security deposit** and **Payslips**. **Statement** prints everything that was earned, cut and paid.

<a id="payroll-how-paid"></a>

### 12.2 How a person is paid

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

**Two teachers in one class?** They share the fee. Open the class in the payroll and use **Change split** to give each a weight, for example 2 and 1.

<a id="payroll-absences"></a>

### 12.3 Absences and leave

**Payroll → Absences → Add absence**

![Absence](../screenshots/guide-en/a8-payroll-absence.png)

<!-- legend:a8-payroll-absence -->
Legend: **1** One day, or from – to · **2** First day · **3** Last day · **4** Not paid, half paid, paid or own amount · **5** Cut the fee share too, if agreed · **6** Save
<!-- /legend -->

1. **One day**, or **From – to** [1] with the first [2] and last day [3].
2. Pay for these days [4]: **Not paid**, **Half paid**, **Paid** (nothing is cut) or **Own amount** (only what you type is cut).
3. The fee share is paid in full unless you tick **Cut the fee share for these days too** [5]. Allowances are never cut. **Save** [6].

<a id="payroll-advances"></a>

### 12.4 Advances and loans

![Advances and loans](../screenshots/guide-en/ad-payroll-advances.png)

<!-- legend:ad-payroll-advances -->
Legend: **1** Give an advance or loan · **2** (see) Cut from each payroll · **3** (see) Still to be paid back
<!-- /legend -->

**Payroll → Advances**

1. **Give advance or loan** [1] and choose the person.
2. Write the amount, the date, cash or bank, and **Recover per month** [2]: how much is taken off each month.
3. Every payroll takes the instalment off by itself until nothing is left. The list shows **Recovered** and **Outstanding** [3].
4. **Cancel** takes back an advance that was written by mistake.

<a id="payroll-security"></a>

### 12.5 Security deposit

A part of the pay can be kept back each month as security.

1. Open the person → **How paid** → **Hold security**: a percent of the pay, and **Stop holding at** if there is a limit.
2. The tab **Security deposit** shows what is held now and every movement.
3. When the person leaves, press **Refund deposit**. It is paid from the cash or bank of the branch.

<a id="payroll-settings"></a>

### 12.6 Pay period and settings

**Payroll → Settings**

![Pay period](../screenshots/guide-en/a9-pay-period.png)

<!-- legend:a9-pay-period -->
Legend: **1** Pay period: calendar month or e.g. 5th to 4th · **2** What the fee share is worked out on · **3** Save
<!-- /legend -->

1. **Pay period** [1]: the calendar month, or e.g. the 5th to the 4th of the next month. After a change the next payroll first pays the days in between, so no day is missed or paid twice.
2. The fee share is worked out on fees received, when the course is finished, or on fees billed [2]. **Save** [3].
3. **Names of earnings and cuts**: use your own words for allowances and cuts, in English and Urdu.

<a id="payroll-month"></a>

### 12.7 Make, approve and pay the payroll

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

<a id="payslip-one"></a>

### 12.8 One person: bonus, own payslip, leaving early

Click a person in the payroll:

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

**Leave one student out:** under **Where the fee share comes from**, **Leave out this month** does not pay the share of that student now; the next payroll offers it again.

<a id="payroll-reports"></a>

### 12.9 Payroll reports

**Payroll → Reports** counts approved payrolls only. Choose the months, then: **By person**, **By month**, **Fee share vs fees**, **Cuts summary**, or **Advances & deposits**. Each can be printed or saved as CSV.

<a id="my-payslips"></a>

### 12.10 My payslips

**Accounts → My payslips**: every member of staff sees their own approved salaries, what was cut and when it was paid, and can print the payslip in English or Urdu. Nobody sees the pay of others here. The page is empty? Ask the office to connect your login with your payroll record.

<a id="accounts"></a>

## 13. Accounting: income, expenses and statements (accountant)

Every invoice, receipt, refund and payroll is written into the accounts by IMS itself. You only enter what did not come from fees or payroll: rent, bills, other income, money to the bank. Each branch has its own books; head office sees them together.

<a id="accounting-home"></a>

### 13.1 Accounting page

**Accounts → Accounting**

![Accounting](../screenshots/guide-en/a1-accounting.png)

<!-- legend:a1-accounting -->
Legend: **1** Money in (other income) · **2** Money out (expense) · **3** Cash ⇄ bank · **4** Journal voucher
<!-- /legend -->

Cash in hand, bank balance, fees receivable, and income and expenses of this month. The buttons: **Money in** [1] (income other than fees), **Money out** [2] (expenses), **Cash ⇄ bank** [3], **Journal voucher** [4].

<a id="money-in-out"></a>

### 13.2 Money in and money out

**Accounts → Money in / out**

![Money out](../screenshots/guide-en/a2-money-out.png)

<!-- legend:a2-money-out -->
Legend: **1** Expense type · **2** Amount · **3** Cash or bank · **4** Save voucher
<!-- /legend -->

1. Category [1] (rent, electricity, salaries ...), amount and date [2], cash or bank [3].
2. Write a short **Description**, the bill number under **Reference**, and add a photo of the bill.
3. **Voucher preview** shows what will be written into the books. **Save voucher** [4].

**Money in** works the same way, for income that is not a student fee, such as rent for a room. Never write student fees here: they come from **Collect fee**.

<a id="transfer-journal"></a>

### 13.3 Cash to bank, and journal voucher

![Cash to bank](../screenshots/guide-en/b3-transfer.png)

<!-- legend:b3-transfer -->
Legend: **1** Into the bank, or out of it · **2** Amount · **3** (see) What will be written in the books · **4** Save · **5** Journal voucher for everything else
<!-- /legend -->

**Cash ⇄ bank:** **Deposit cash in bank** when you take cash to the bank, **Withdraw cash from bank** when you bring it [1]. Write the amount [2], the date and the slip number. Check the preview [3] and press **Save voucher** [4]. Neither is income or an expense; the money only changes its place.

**Journal voucher** [5] is for accountants: choose accounts, write debit and credit in the lines, **Add line** for more. It can be saved only when it says **Balanced**.

<a id="vouchers"></a>

### 13.4 Vouchers: find, print, correct

![Vouchers](../screenshots/guide-en/b4-vouchers.png)

<!-- legend:b4-vouchers -->
Legend: **1** Number, reference or words · **2** Filters: date, type · **3** Click a voucher to open, print or reverse it
<!-- /legend -->

**Accounts → Vouchers** lists every entry of the books. Search a number, a reference or a description [1]. **Filters** [2]: dates, type, branch, and whether it came from fees or was typed.

Click a voucher [3] to see its lines and the bill, or to print it. A saved voucher is never edited. **Reverse** writes an opposite voucher with your reason; then enter the right one. Vouchers of fees are corrected in billing: cancel the receipt or invoice there.

<a id="chart"></a>

### 13.5 Chart of accounts

![Chart of accounts](../screenshots/guide-en/b5-chart.png)

<!-- legend:b5-chart -->
Legend: **1** Find an account · **2** Click an account to see its ledger · **3** Close or open a month
<!-- /legend -->

**Accounts → Chart & months** shows all accounts with their balances: assets, liabilities, equity, income, expenses. **Add account** makes a new one under a group, for example "Generator fuel" under expenses. Leave the code empty; IMS takes the next free one.

Search an account [1] and click it [2] to see all its entries. **Accounting months** [3] opens the page for closing a month ([13.6](#close-month)).

<a id="close-month"></a>

### 13.6 Close a month

![Accounting months](../screenshots/guide-en/b6-close-month.png)

<!-- legend:b6-close-month -->
Legend: **1** Close this month · **2** (see) Read this first · **3** Check before closing
<!-- /legend -->

**Accounts → Chart & months → Accounting months**

1. Read the trial balance [3] and the cash book of the month first. The box at the side [2] reminds you of the steps.
2. **Close month** [1]: nothing can be written into this month any more, fees included.
3. Something is wrong after all? **Reopen** with a reason, correct it, close it again. The reason is kept in the audit log.

<a id="financial-reports"></a>

### 13.7 Financial statements

**Accounts → Financial reports**

![Financial reports](../screenshots/guide-en/a3-fin-reports.png)

<!-- legend:a3-fin-reports -->
Legend: **1** (see) Income statement · **2** (see) Trial balance · **3** (see) Receivables ageing · **4** Period of all reports · **5** Open on the screen · **6** Print (PDF) at once
<!-- /legend -->

Income statement [1], balance sheet, trial balance [2], cash book, bank book, general ledger and receivables ageing [3]. Choose the period once [4], then **Open** a report on the screen [5] or **Print** it at once [6].

![Income statement](../screenshots/guide-en/a6-income-statement.png)

<!-- legend:a6-income-statement -->
Legend: **1** Filters: period, branch · **2** (see) Income and expense by account · **3** (see) Net profit (or loss) of the period · **4** Print; CSV is next to it
<!-- /legend -->

Set the period and branch with **Filters** [1]; income and expense by account [2]; net profit [3]; **Print** (PDF) or **CSV** [4]. A closed month (**Chart & months**) can no longer change.

| Report | It answers |
|---|---|
| Income statement | Did we make a profit in this period? |
| Balance sheet | What do we own and what do we owe on this day? |
| Trial balance | Do debit and credit agree? |
| Cash book, bank book | What came in and went out, line by line? |
| General ledger | What happened in one account? |
| Receivables ageing | Which fees are unpaid, and for how long? |

<a id="reports"></a>

## 14. Reports (owner, branch manager)

<a id="timetable"></a>

### 14.1 Timetable and capacity: teachers × time

**Overview → Timetable & capacity**: teachers down the side, hours across, students in each cell. Prints on one A4 page.

![Teachers by hour](../screenshots/guide-en/60-matrix-teachers.png)

<!-- legend:60-matrix-teachers -->
Legend: **1** Report: teachers, capacity, classes & labs, courses · **2** Previous / next day · **3** Filters · **4** Print (A4) · **5** CSV
<!-- /legend -->

Report [1]: Teachers, Teacher capacity, Classes & labs, Courses. Previous / next day [2]; **Filters** [3]; **Print** [4], also with the student names; **CSV** [5]. Click a cell for the student names.

![Teacher capacity](../screenshots/guide-en/61-matrix-capacity.png)

<!-- legend:61-matrix-capacity -->
Legend: **1** (see) Big = free places, small = used / total · **2** (see) Free places per hour · **3** Places per teacher per hour
<!-- /legend -->

![Free seats in classes and labs](../screenshots/guide-en/62-matrix-rooms.png)

<!-- legend:62-matrix-rooms -->
Legend: **1** (see) Each class / lab with its seats · **2** (see) Colour key: free, almost full, full
<!-- /legend -->

Big number = free places, small = used / total. Use these before promising a time to a new student.

**Teacher capacity** at the settings of the page is how many students one teacher can take in an hour. **Place a student here** in an open cell starts an enrolment at that hour.

<a id="report-list"></a>

### 14.2 Report list

**Overview → Reports**: fee collection, defaulters and ageing, admissions, student strength, teacher and slot occupancy, discounts given, fee revision impact, branch comparison, offers performance, collection efficiency, enrolment trend, course profitability. Each has filters, totals, print and CSV.

![Reports](../screenshots/guide-en/63-reports.png)

<!-- legend:63-reports -->
Legend: **1** Fee collection · **2** Defaulters and ageing · **3** Course profitability
<!-- /legend -->

1. Open a report. It starts with this month.
2. **Filters**: dates, branch, programme, teacher and more. **Views** saves the filters under a name.
3. The totals count all rows that match, not only the page you see.
4. **Print** on A4 or 80 mm, or **Export CSV** for Excel.

| Report | It answers |
|---|---|
| Fee collection | How much came in, by day, branch, method or cashier? |
| Defaulters and overdue ageing | Who owes how much, for how long? |
| Admissions | Who was admitted in this period? |
| Student strength by program and slot | How many students sit in which hour? |
| Teacher and slot occupancy | Which rooms and teachers are full? |
| Discounts given | Who got a discount, and which? |
| Fee revision impact | What did a fee increase change? |
| Branch comparison | Which branch does better? (head office) |
| Offers performance | Did the offer bring students? |
| Collection efficiency | How much of the due fees came in? |
| Enrolment trend | Are there more or fewer enrolments each month? |
| Course profitability | Which course earns money? |

<a id="business-report"></a>

### 14.3 Business report

**Overview → Business reports**: income, expenses, profit, cash + bank, collection rate, where money comes from and goes.

![Business report](../screenshots/guide-en/64-business.png)

<!-- legend:64-business -->
Legend: **1** This month · **2** Your own dates · **3** Print
<!-- /legend -->

Choose this month [1], last month, a quarter, the financial year or your own dates [2]; **Print** [3].

<a id="report-builder"></a>

### 14.4 Your own reports

**Overview → Custom reports → New report**

![Report builder](../screenshots/guide-en/65-builder.png)

<!-- legend:65-builder -->
Legend: **1** What to report on · **2** List of rows · **3** Or summary with totals · **4** Add a condition · **5** Save and run
<!-- /legend -->

1. What to report on [1]: students, invoices, receipts, enrolments ...
2. **List of rows** [2] (choose columns) or **Summary** [3] (group and total).
3. **Add condition** [4] (e.g. branch = MAIN, balance > 0). **Save and run** [5]; optionally share with colleagues.

The preview updates as you choose. Everyone sees only the branches they may see.

<a id="personal"></a>

## 15. Notifications and your own settings

<a id="notifications"></a>

### 15.1 Notifications

![Notifications](../screenshots/guide-en/b2-notifications.png)

<!-- legend:b2-notifications -->
Legend: **1** (see) New booking, registration, payment ... · **2** Mark all as read · **3** Sound and alerts · **4** Filters
<!-- /legend -->

New online bookings and registrations, payments, failed messages, overdue invoices, low seat capacity, applied fee revisions [1]. **Mark all as read** [2]; **Sound and alerts** [3]; **Filters** [4].

Click a notification to open the student, form or payment it is about.

<a id="sounds"></a>

### 15.2 Sounds

![Sound and alerts](../screenshots/guide-en/b1-notification-sounds.png)

<!-- legend:b1-notification-sounds -->
Legend: **1** Play the success sound · **2** Play the urgent sound · **3** Mute these types
<!-- /legend -->

Test the sounds [1] [2]; mute types you do not need [3]; volume, quiet mode and reduced motion at the top.

<a id="my-account"></a>

### 15.3 Your profile, password and second code

![The user menu](../screenshots/guide-en/0b-user-menu.png)

<!-- legend:0b-user-menu -->
Legend: **1** Light, dark or automatic · **2** Your name, e-mail and phone · **3** Password and second code · **4** Help and manual · **5** Sign out
<!-- /legend -->

**User menu** (your name) **→ Profile** [2]: your name, e-mail, phone and language.

The same menu has light and dark [1], the help [4] and **Sign out** [5]. Sign out when you leave the desk.

**User menu → Password & security** [3]

![Password and second code](../screenshots/guide-en/b7-password.png)

<!-- legend:b7-password -->
Legend: **1** A second code when signing in · **2** Your present password · **3** New password · **4** Change it
<!-- /legend -->

1. **Password:** the old one [2], then the new one twice [3], and **Change password** [4]. At least 8 characters with letters and numbers.
2. **Two-factor sign-in** [1] **→ Turn on:** scan the QR code with an authenticator app on your phone and type the 6-digit code. From now on IMS asks for a code at each sign-in.
3. **Keep the recovery codes** in a safe place. Each works once, if the phone is lost.

These settings are only for you; nobody else is affected.

<a id="appearance"></a>

### 15.4 Theme and language

**User menu → My settings → Appearance**

![Appearance](../screenshots/guide-en/b0-appearance.png)

<!-- legend:b0-appearance -->
Legend: **1** Light / dark / system · **2** Language
<!-- /legend -->

Light, dark or automatic [1]; English or Urdu [2]. Urdu digits can be shown; forms always take 0-9.

<a id="faq"></a>

## 16. Questions and problems

<a id="troubleshooting"></a>

### 16.1 What to do when ...

| Problem | What to do |
|---|---|
| A wrong receipt was made | Open it, **Void** with a reason, take the fee again. Nothing is deleted. ([6.8](#receipts)) |
| The wrong student got the receipt | The same: **Void**, then collect from the right student. |
| A student paid too much | The rest stays as advance, or give it back with **Refund**. ([6.2](#advance-refund)) |
| Fees must go up | **Fee increase / change**: preview, then confirm. Paid invoices never change. ([4.4](#fee-revision)) |
| A student moves to another branch | Profile → **More → Transfer**. ([5.5](#transfer)) |
| A student was admitted twice | Keep the right record and archive the other one. ([5.5](#transfer)) |
| A student left and came back | Do not admit again: **Marks & fees → Change status → Re-join**, or a new enrolment if the old one is completed or dropped. ([7.3](#rejoin)) |
| A whole group takes a break | **Students**: tick them, **Change status → Freeze**. ([7.4](#status-many)) |
| A menu or button is missing | Your role does not allow it. Ask the owner or the manager. ([2.4](#roles)) |
| The page is empty or a record is "not found" | Look at the branch at the top left. The record may belong to another branch. |
| "Choose a branch first" | You are looking at **All branches**. Choose one branch at the top left. |
| A teacher cannot enter marks or sees no phone numbers | **Settings & Admin → Teacher permissions**. ([10.5](#teacher-permissions)) |
| Forgotten password | **Forgot password?** on the sign-in page, or the owner sets a temporary one in **Users**. ([2.3](#users)) |
| "Session expired" or "Page expired" | You were signed out for safety. Sign in again. |
| "You are offline" | The connection to IMS is broken. Check the cable or Wi-Fi. What you have not saved is still on the screen. |
| The internet is down | IMS keeps working in the office. Messages wait and go out later. |
| A message was not sent | **Messages → Failed** shows the reason. Often the person has not agreed to that channel. ([9.1](#message-list)) |
| WhatsApp shows "Not connected (safe mode)" | Normal if you do not use the paid service: press **Open WhatsApp** and send it yourself. |
| The camera does not start | Allow the camera in the browser, or use **Upload instead**. |
| A seat looks free but cannot be booked | It is taken later in the course. Choose another hour, or the one IMS proposes. |
| No receipt can be cancelled for yesterday | The day is closed. The manager can open it again. ([6.10](#day-book)) |
| A voucher cannot be saved in last month | The month is closed. **Chart & months → Reopen**. ([13.6](#close-month)) |
| The public form asks a sum | Protection against misuse after several forms from one connection. |
| Who changed this record? | **Settings & Admin → Audit log**; for a student, the **Timeline**. |

<a id="questions"></a>

### 16.2 Questions of new users

**What is the difference between admission and enrolment?** Admission writes down the person, once. Enrolment puts that person into a programme and makes the fees. The second course later is only a new enrolment.

**What is the difference between freeze, inactive and drop?** Freeze: a planned break. Inactive: the student stopped coming. In both cases the seat is free, the fees wait, and the student can come back. Drop: left for good; it cannot be undone.

**Do I have to make invoices myself?** No. They are made at enrolment, each with its date, and issued by IMS on that day.

**Does a price change alter old invoices?** No. A new price counts from its date. Only **Fee increase / change** can also change open invoices, and it shows you every one before.

**Can something be deleted for good?** Almost nothing. Receipts, invoices and vouchers are cancelled with a reason, lists and courses are switched off, students are archived. So you can always see what happened.

**Can two people work at the same time?** Yes, as many as you like, in every branch. IMS makes sure that a seat or a receipt number is not given twice.

**Can I use IMS on the phone?** Yes, every page. Open the same address in the browser of the phone.

**How do I change to Urdu?** Press the language button at the top. The whole program turns to the right.

**What do the words mean?** *Due*: to be paid now. *Overdue*: the date has passed. *Advance*: money paid ahead. *Void*: cancelled. *Voucher*: one entry in the books. *Consent*: the person has agreed to messages.

<a id="daily-checklist"></a>

### 16.3 Daily checklist

| When | Who | Task |
|---|---|---|
| Morning | Receptionist | **Today: fees to collect**; remind overdue; approve online forms; today's appointments |
| Morning | Teacher | **My classes**: today's classes, attendance, the Pending list |
| All day | Receptionist | Admissions, enrolments, fee collection, receipts |
| Evening | Accountant | Expenses (**Money out**), **Day cash book → Close the day** |
| Weekly | Branch manager | **Active, left & returned**: call frozen and inactive students |
| Weekly | Owner | Business report, capacity, defaulters |
| Monthly | Accountant, owner | Payroll, close the month, financial statements |

<!-- server -->

<a id="server"></a>

## Appendix: installation and server (IT person)

This part is only for the person who looks after the server. It is not in the client edition of the manual.

<a id="install"></a>

### A.1 Install (once)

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

It **wipes the whole database**, so take a backup first ([A.2](#backups)). Roles, form lists, courses, fee rates, rooms,
holidays and the books are loaded; students, invoices, receipts and payroll are not. Check the prices before the first admission.
Your own names go into the same job with `php artisan ims:fresh --empty --company="…" --short-name=… --city=… --owner-email=…`.
Without a password, a temporary one is printed once.

IMS needs no internet inside the office: fonts and scripts are on your server. Internet is needed only for WhatsApp/SMS/e-mail and the public forms.

- The camera of a browser works only on HTTPS or `localhost`.
- The keys of WhatsApp Business, the SMS gateway and e-mail live only in the server's `.env` file.
- The pictures of this guide show the demo institute (`php artisan ims:demo`).

<a id="backups"></a>

### A.2 Backups and server tasks

These are commands on the server; there is no web page for them.

| Task | Command |
|---|---|
| Health check (database, queue, scheduler, last backup) | `php artisan ims:doctor` |
| Backup now | `php artisan ims:backup` (encrypted: `--encrypt`) |
| Decrypt a backup | `php artisan ims:backup --decrypt=storage/app/backups/<file>.dump.enc` |
| Restore into an empty database | `pg_restore --clean --if-exists --no-owner -d ims <file>.dump` |
| New institute on the same server | `php artisan ims:company:create --name="…" --short-name=… --owner-email=… --with-catalog` |
| Update | `php artisan ims:backup`, `git pull`, `composer install --no-dev -o`, `npm ci && npm run build`, `php artisan migrate --force`, `php artisan ims:install --skip-company -n` |
| Empty institute (wipes everything, see [A.1](#install)) | `php artisan migrate:fresh --seed --empty` |
| Demo data (wipes everything; testing only) | `php artisan ims:demo --students=300` |

- A backup runs every night at 02:10; the last 14 are kept in `storage/app/backups`.
- Copy a backup and `storage/app/public` (photos, documents) off the server at least weekly.
- Test a restore on a spare database once a month.

| Problem | What to do |
|---|---|
| Invoices not issued, reminders not sent | The scheduler or queue worker is not running: `php artisan ims:doctor`. |
| QR codes or public links point to `localhost` | Set `APP_URL` in `.env`, then `php artisan optimize`. |
| "Page expired" after every sign-in | Check `APP_URL`, the HTTPS cookie setting and that `storage/` is writable. |

<!-- /server -->
