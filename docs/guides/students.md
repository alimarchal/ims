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

* Admission profile: A4, black-and-white friendly, English with Urdu labels (bundled Noto Nastaliq via
  `App\Services\Pdf\PdfFactory`).
* Student ID card: CR80 (85.6 × 54 mm) with photo, name, admission number, programme, branch and a QR code.
  The QR holds `/students/card/S1.<id>.<signature>`: an HMAC-signed opaque token, no name, CNIC or phone.
  Scanning it opens the profile for a logged-in user with `students.view`.
* PDF links are temporary signed URLs (30 minutes) and still require the permission.
* *Send profile* queues the PDF through `App\Services\Messaging\Messenger` (template `announcement`) to a contact
  that opted in to that channel; when no driver is configured a `wa.me` / `mailto:` link is offered instead.

![Profile PDF](../screenshots/students/16-profile-pdf.png)
![ID card](../screenshots/students/17-id-card-pdf.png)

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
