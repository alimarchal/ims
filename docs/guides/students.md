# Students & admissions

Everything about a person who studies at the institute: the list, the admission wizard, the profile, contacts and
guardians, documents, notes, status changes, branch transfers, printing and export. Fees and enrolments belong to
the billing module: this module only shows a read-only summary and links to it.

## Screens

| Screen | URL | Permission |
|---|---|---|
| Student list | `/students` | `students.view` |
| New admission (wizard) | `/students/create` | `students.create` |
| Profile (tabs) | `/students/{uuid}` | `students.view` |
| Edit personal details | `/students/{uuid}/edit` | `students.update` |
| Transfer to another branch | `/students/{uuid}/transfer` | `students.transfer` |
| CSV export (all filtered rows, streamed) | `/students/export` | `students.export` |
| ID card QR target | `/students/card/{token}` | `students.view` (login required) |

![List](../screenshots/students/01-list.png)

### List

Filters: status, branch (head office users only), programme, district, gender, admission date range, "has fee dues",
and archived (only for users who may archive). The search box takes a name, a mobile number (any format), an
admission number or a CNIC. Names are matched with a PostgreSQL trigram index, so small typos still find the
student. On phones the table becomes cards. The list query is the same size whatever the page size (no N+1;
covered by a test).

### Admission wizard

1. **Student**: name, gender, date of birth, CNIC / B-Form (`12345-1234567-1`), admission date, branch (head office
   only) and the legacy background fields: qualification, district, blood group, computer knowledge, admission type
   and "how did they hear about us".
2. **Contacts**: as many mobiles, landlines and e-mail addresses as needed. Each one has a network (guessed from
   the prefix), a label, a *Primary* flag (one per kind) and its own SMS / WhatsApp / e-mail opt-ins. Mobiles must be
   Pakistani (`03xx-xxxxxxx`, `+92…` accepted) and are stored as `+923xxxxxxxxx`.
3. **Guardians**: father, mother, etc., each with CNIC, occupation, primary/emergency flags and their own contacts.
   A guardian with a CNIC that already exists is reused, so siblings share one guardian record.
4. **Photo & CNIC**: the camera (or a file) for the photo and both sides of the CNIC. Files go to the private disk
   and are only served through an authorised controller.
5. **Review**, then **Save & enrol**: the student gets the next admission number of the branch
   (`MAIN-26-00182`), status *Active*, a status-history line, and `StudentAdmitted` is fired. The browser then opens
   `enrollments.create?student=<uuid>` (billing).

Duplicates are checked when leaving the contacts step and again on save:

* same **CNIC** anywhere in the company: blocked; the modal offers to open the existing student (when that student is
  in a branch you can see);
* same **mobile**: a warning; "Different person, continue" is allowed (brothers and sisters share numbers).

![Wizard](../screenshots/students/03-admit-contacts.png)
![Duplicate](../screenshots/students/04-admit-duplicate.png)

### Profile

Header with photo, admission number, status, branch and the fee totals; tabs **Overview**, **Contacts**,
**Enrolments & fees** (read-only, from billing), **Documents**, **Notes**, **History** (status changes, transfers,
uploads). The *More* menu has: admission profile (A4 PDF), student ID card, send profile (WhatsApp / e-mail), change
status, transfer, archive / restore.

![Profile](../screenshots/students/08-profile-overview.png)

* **Change status** needs a reason; every change appends a row to `student_status_history` (append-only table).
* **Transfer** (3 steps: branch, date + reason, confirm) moves the home branch, writes `student_transfers` and fires
  `StudentTransferred`; billing decides what happens to open fee schedules.
* **Archive** (soft delete) needs `students.delete` and a reason, and is refused while the student owes money.
  Restore checks that no other student has taken the CNIC meanwhile.
* **Notes** are internal; only the author edits a note, the author or a user with `students.delete` removes it.

### Printing and sharing

* PDF links on the profile are temporary signed URLs (30 minutes). They still require the permission.
* *Send profile* queues the PDF through `App\Services\Messaging\Messenger` (template `announcement`) to a contact
  that opted in to that channel. When no driver is configured, a `wa.me` or `mailto:` link is offered instead.

## Admission form

The printed admission form is `App\Services\Students\StudentPdf::profile()` with the view
`resources/views/students/pdf/profile.blade.php`.

* **Paper and style.** A4, **English only**, made for laser printers: pure black lines of at least 0.5 pt, no
  shaded boxes, and tick boxes drawn as vector outlines.
* **Header.** Letterhead style: logo, institute name, branch address, phones and e-mail, the QR code, one hairline,
  then the title *ADMISSION FORM* with the admission number, date and branch code.
* **Footer.** A plain footer with *Page x of y*.
* **Photo.** Centre-cropped to a 35 × 45 mm frame and converted to grayscale at 300 dpi. With no photo, an empty
  frame says where to paste one.
* **Page 1** holds the student, contacts, guardian, *Applied for*, the three tick lists, the declaration and the
  signatures.
* **Page 2** holds the programmes, the fee schedule, the assessment, the terms (setting
  `students.admission_terms`, one line per rule) and signatures.
* Add `?remarks=1` (needs `students.notes`) to also print the official remarks.

The table lists every field of the legacy *Digital Admission Profile* (`main:resources/views/students/print.blade.php`)
and admission form (`create.blade.php`), in the legacy order:

| # | Legacy field (old form / print) | New wizard step (`/students/create`) | Profile | Printed form |
|---|---|---|---|---|
| 1 | Logo, branch name, address, city | institute and branch settings | header | letterhead |
| 2 | Office phone and mobile, branch code | branch settings | — | letterhead and title row (branch code) |
| 3 | Title *DIGITAL ADMISSION PROFILE* | — | — | *ADMISSION FORM* |
| 4 | Student ID `short/id/session/date` | admission no. (automatic, per branch sequence) | header | title row: admission no. and date |
| 5 | QR (branch, ID, name, guardian, developer credit) | — | *Card link* | QR: signed token, no personal data |
| 6 | Full name with Mr./Ms. (first name, last name) | Person: first and last name | header | *Full name* with Mr./Ms. from gender |
| 7 | `guardian_is` + `guardian_name` | Guardians: relationship + name (primary) | Guardians card | *Father name* (from the relationship) and the guardian table |
| 8 | Gender | Person: gender | Overview | *Gender* |
| 9 | Date of birth + age | Person: date of birth | Overview (age) | *Date of birth (n years)* |
| 10 | Address | Background: address | Overview | *Address* |
| 11 | Photo 1 × 1 in | Photo & CNIC: camera or file | header avatar, Documents | photo frame 35 × 45 mm |
| 12 | Education qualification | Background: qualification | Overview | *Qualification* |
| 13 | CNIC | Person: CNIC / B-Form | Overview | *CNIC / B-Form* |
| 14 | CNIC front and back images | Photo & CNIC: camera or file | Documents | not printed (kept as documents) |
| 15 | Student cell no. | Contacts: mobile (any number of numbers) | Contacts | *Contacts* table, every number |
| 16 | Phone network | Contacts: network per number | Contacts | *Network* column |
| 17 | Mobile number for SMS alert | Contacts: *SMS* opt-in per number | Contacts | *SMS alerts* tick |
| 18 | WhatsApp (new) | Contacts: *WhatsApp* opt-in | Contacts | *WhatsApp* tick |
| 19 | Guardian cell no. / emergency contact | Guardians: numbers + *emergency* flag | Guardians | guardian table *Contact numbers* and *Emergency* |
| 20 | E-mail | Contacts: e-mail with e-mail opt-in | Contacts | *Contacts* table and *E-mail* tick |
| 21 | Blood group | Background: blood group | Overview | *Blood group* |
| 22 | District | Background: district | Overview | *District* |
| 23 | Branch | Person: branch (head office only) | header | letterhead and title row |
| 24 | Applied for (certificate categories, ticks) | Background: *Applied for* checkboxes (programmes) | Edit | *Applied for* tick list, 3 columns; when none are ticked, the enrolled programmes are ticked |
| 25 | Admission type (General, Orphan, Deserving, Widow...) | Background: admission type | Overview | *Admission type* tick list (every option) |
| 26 | Certification required (AJK-TEVTA, MCSIT, NAVTTC) | Background: certification required | Overview | *Certification required* tick list |
| 27 | Computer knowledge (Beginner, Satisfactory, Expert) | Background: computer knowledge | Overview | *Computer knowledge* tick list |
| 28 | Admission date | Person: admitted on | Overview | title row *Date* |
| 29 | Student signature | — | — | signature lines: student, guardian, admission officer, date |
| 30 | Developer credit | — | — | not printed; the footer shows the institute name and the page number |
| 31 | Page 2: fee schedule (time, course, fee date, amount with discount, due, late fine, paid, date, status, totals) | Enrolment wizard (billing) | Fees tab | *Fee schedule*: voucher, time, course / fee, fee date, due date, amount after discount, late fine, paid, balance, status, totals |
| 32 | Page 2: student assessment (#, date, course, tutor, examiner, obtained, %) | Marks module | Enrolments | *Student assessment* table, shown when marks exist |
| 33 | Page 2: official remarks | Notes tab | Notes | *Official remarks* only with `?remarks=1` |
| — | New: heard about us, status, programmes, terms | Background: referral source | Overview | printed |

![Admission form page 1](../screenshots/students/16-profile-pdf.png)
![Admission form page 2](../screenshots/students/16-profile-pdf-page2.png)

## Student ID cards

The card follows ISO/IEC 7810 ID-1 (85.60 × 53.98 mm) and has a front and a back. It is made by
`App\Services\Students\Cards\StudentCards` and `CardFace`.

* **Designs.** Four designs: *Classic* (brand band on top), *Modern colour* (side bar, photo on the right), *Minimal
  black and white*, and *Photo left, compact*.
  * Each design prints in **colour or black and white**, in **landscape or portrait**.
  * The photo can be a rectangle, rounded or a circle, cut from the photo with a transparent edge. In black-and-white
    mode the photo is grayscale.
* **Front:** logo and institute name, photo, name, admission no., programme(s), branch, blood group, QR,
  *Issued* and **Valid until**.
* **Back:** terms (from settings), the emergency contact (the guardian marked *emergency*), *If found, return to*
  with the branch address and phones, the QR and a signature line.
* **Valid until** is the last end date of the student's course runs, plus `cards.grace_days`.
  * All open and completed enrolments count, so a concurrent programme extends the card.
  * A student with no enrolment gets one year after admission.
* **Settings** are under *Settings & admin > Student ID cards* (`settings.manage`). They are set for the whole
  institute, and a branch can override them.
  * Look: design, colour, orientation, photo shape, brand colour.
  * Logo: position (left, centre or right), height, and whether to show the institute name.
  * Grace days, 3 mm bleed for print shops, and the terms on the back.
* **Printing one card.** On the profile, *Student ID card* opens a preview where you can change the design, colour
  and orientation for that print. The PDF has two pages at card size: front, then back.
* **Bulk printing.** Select students in the list and choose **Print n ID cards**. To print a whole programme or
  batch, filter the list (for example by programme) and choose *Export > Print ID cards (this list)*. The output is
  A4 sheets with crop marks:
  * landscape cards fit 10 per sheet (2 × 5);
  * portrait cards fit 9 per sheet (3 × 3);
  * the backs follow on the next page, mirrored for long-edge duplex printing;
  * at most 200 cards per print.
* **QR code and public check.** The QR opens the public page **`/s/{token}`**. The token is HMAC-signed and has no
  personal data.
  * The page shows only the name **initials**, the programme, *valid until* and the status.
  * The status is *Valid*, or *EXPIRED* when the date has passed or the student was dropped, expelled, transferred
    or archived.
  * The page is rate limited and not indexed by search engines.
  * Staff who are signed in can still use `/students/card/{token}` to open the record.

![Card designs](../screenshots/students/20-id-card-designs.png)
![Front and back](../screenshots/students/21-id-card-front-back.png)
![A4 sheet](../screenshots/students/23-id-cards-a4-sheet.png)
![Public check](../screenshots/students/24-card-public-check.png)

## Roles

| Role | Access |
|---|---|
| Head-office admin, branch manager | everything |
| Receptionist | view, admit, edit, transfer, documents, notes (no archive, no export) |
| Accountant, certificate officer, viewer | view (CNIC scans need `students.documents`) |
| Teacher | view, only students enrolled with them (enrolment or course teacher) |

Branch users only see students of their branch; other branches and other institutes get 404.

## Data model notes

Tables (owned by the schema migrations): `students`, `guardians`, `student_guardians`, `contact_points` (one row per
number / e-mail with its opt-ins; exclusive owner: student, guardian or user), `student_documents`, `student_notes`,
`student_status_history`, `student_transfers`, plus the lookups (`districts`, `qualifications`, `blood_groups`,
`phone_networks`, `student_statuses`, `lookups`). CNICs are stored as 13 digits and are unique per institute.

## Events

* `App\Events\Students\StudentAdmitted(studentId, companyId, branchId)`
* `App\Events\Students\StudentTransferred(studentId, fromBranchId, toBranchId, companyId, branchId)`

Both are dispatched after commit.

## Not included

Importing students from spreadsheets is a separate feature.
