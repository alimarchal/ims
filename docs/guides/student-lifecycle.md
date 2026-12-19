# Student lifecycle, history and teacher portal

This guide covers how a student is tracked over time: active, left part-way through a course, frozen, back again,
completed, dropped. It also covers coming back later for a new course, the full history of each student, and the
teacher's own login ("My classes"). It starts with an honest audit of what already existed before this work.

## 1. Audit: what existed before

| Area | Before | Gap |
|---|---|---|
| Enrolment status | `active / completed / dropped / frozen / transferred` (CHECK + enum) | Only two code paths changed it: the branch transfer (`transferred`) and the nightly `ims:enrollments:progress` (`completed`). No screen could freeze, drop or complete an enrolment. There was no "inactive" status. |
| Student status | `student_statuses` lookup and an append-only `student_status_history` (status, reason, who, when) | Changed by hand only (profile > Change status). It had no effect on enrolments, seats or fees, recorded no from-status or branch, and was never derived from the enrolments. |
| Course runs | `enrollment_items` with `planned / running / done / skipped`; seats count `planned/running` | No "paused" state, so a student on a break kept the seat, or the run had to be skipped and lost. |
| Fees | Scheduled invoices issued nightly; void releases allocations to credit; refunds; ledger postings through events | No way to hold a student's future invoices during a break. |
| Marks / retakes | `enrollment_marks` (with `entered_by`), `enrollment_attempts`, result calculator | Not visible on the student profile. You could not see who entered which marks, or when. |
| Attendance | `attendance` (present/absent/late/leave), `/attendance` screens | No per-student summary on the profile. |
| Activity log | `AuditLogger` on sensitive actions | No student-centred timeline. |
| Teachers | Teacher role, multi-teacher links per run, teacher-scoped students/marks, payslip page, per-user permission overrides in Admin > Users | No teacher landing page, no pending-work list, no teacher notifications, no simple per-teacher on/off switches. |
| Returning students | Duplicate check by CNIC / mobile in the admission wizard | It did not say that the match had left or finished before, or suggest a new enrolment on the same record. |
| Dashboard | Student counts by status | No report of who left mid-course or came back. |

## 2. Lifecycle of an enrolment

```
            freeze                     rejoin
  active ───────────► frozen ─────────────────► active
    │  \                 │  \
    │   \  inactive      │   \ inactive
    │    ───────────► inactive ──── rejoin ───► active
    │                    │
    ├── drop ────────────┴──► dropped      (final)
    └── complete ────────┴──► completed    (final, enforced by the database)
```

| Action | From | Runs | Seats | Fees |
|---|---|---|---|---|
| Freeze (planned break) | active | planned/running → **paused** | released | scheduled invoices of paused runs and the closing fee → **on hold** (never issued while held); issued, unpaid future invoices may be cancelled (tick) |
| Mark inactive (stopped coming) | active, frozen | same as freeze | released | same as freeze |
| Re-join | frozen, inactive | paused → planned again from the return date (seat and student-timetable checks; a run starting today becomes running) | re-booked, refused if the room is full | held invoices released; unpaid invoices follow the new dates |
| Drop | active, frozen, inactive | remaining → skipped | released | scheduled invoices voided (forced); issued unpaid future ones voided by default; paid ones kept by default. Cancelling a paid invoice turns the money into credit, which can be refunded in the same step. |
| Complete | active, frozen, inactive | running → done, not started → skipped | released | scheduled invoices of skipped runs voided; held closing fee released |

Every action:

- opens a **preview** first: what happens to each run, each invoice, seats released, the new dates, and the credit after;
- needs a **reason** and an effective date (stop actions: between enrolment date and today; re-join: today to 6 months ahead);
- runs in **one database transaction**. The enrolment row is locked and the status the user saw is re-checked
  (`expected_status`), so a double click or a parallel change is refused with "changed meanwhile". If anything
  fails (room full, day closed, refund larger than credit), nothing is saved;
- voids through `InvoiceService` and refunds through `PaymentService`, so the ledger follows through the existing
  `InvoiceVoided` / `RefundIssued` events (AccountingBridge);
- writes one history row per enrolment and re-derives the **student status** from all their enrolments
  (active > frozen > inactive > completed > dropped).

A **completed enrolment is final**: the action is refused, and a database trigger refuses a direct `UPDATE` as well.
To study again, the student gets a **new enrolment** on the **same student record**.

![Marks & fees tab](../screenshots/lifecycle/01-marks-and-fees-1440.png)
![Freeze preview](../screenshots/lifecycle/02-freeze-preview-1440.png)
![After freeze: runs paused, fees on hold](../screenshots/lifecycle/03-after-freeze-1440.png)
![Re-join preview with new dates](../screenshots/lifecycle/04-rejoin-preview-1440.png)

### Returning students

The admission wizard's duplicate check (CNIC or mobile) now shows the match's status. If the student completed,
dropped, is inactive, frozen or transferred, it offers **"Returning student: enrol in a new course"**. This opens the
enrolment wizard for the existing record, so no duplicate student is created. The history shows
`Re-admitted` on the student, and the new enrolment has its own history.

## 3. History

Table `lifecycle_events` (append-only, enforced by trigger; CHECKed event names) holds one row per change, with
student, enrolment (or none for the student-level row), event (`admitted, readmitted, status_changed, frozen,
inactive, rejoined, completed, dropped, transferred, graduated, enrolled`), from/to status, effective date,
reason, who, branch, and details (runs, held / released / voided invoices, refunds, return date). Existing
`student_status_history` rows were backfilled. Manual status changes from the profile are mirrored automatically.

**Profile > Timeline**: every event, newest first. Filter by kind (status changes, enrolments, payments, marks,
certificates, messages, transfers, documents), by enrolment and by date range. Marks show the course, the
teacher who entered them and when. **Print history** opens an A4 black-and-white PDF with enrolments, marks per
course (component, marks, who, when, result, attendance), the fee schedule and the full timeline.

**Profile > Marks & fees**: each enrolment with its status and the "Change status" menu, then the marks per course
run (who entered them and when, retake attempts, attendance) and **Fees: what is due when** (every invoice with
due date, paid, balance, overdue / on hold, and the next due date).

![Timeline](../screenshots/lifecycle/05-timeline-1440.png)

**Students > Active, left & returned** (`/lifecycle`): students by status, enrolments by status, changes in a
period, who left or came back (with reason and who), and a follow-up list of frozen/inactive enrolments with the
days since and the expected return date.

![Report](../screenshots/lifecycle/06-report-1440.png)

## 4. Teacher portal

A teacher signs in and lands on **My classes** (`/teaching`). It shows only the runs they teach (lead or
co-teacher):

- today's classes with time, room, number of students and an **Attendance** button;
- **Pending**: attendance not marked today, marks not entered (run finished or ending in 3 days), failed students
  needing a retake, courses ending within 7 days, new students starting within 7 days. Each line opens the right
  screen;
- **My timetable** (every class, time, room, dates, students) and **My payslips**.

A class page lists its students with today's attendance, attendance %, result and a **Marks** button. Mobile numbers
appear only with "See student contacts", fee status only with "See fee status". Another teacher's class, or a
student the teacher doesn't teach, returns **404** unless they have `marks.any_teacher`.

**Settings > Teacher permissions** (`/teaching/permissions`, `teaching.manage`): four switches per teacher: Enter marks,
Mark attendance, See student contacts, See fee status. They are saved as per-user overrides relative to the role
default (back to the default removes the override) and logged in the audit trail.

![My classes](../screenshots/lifecycle/08-my-classes-1440.png)
![Class](../screenshots/lifecycle/09-class-roster-1440.png)
![Teacher permissions](../screenshots/lifecycle/07-teacher-permissions-1440.png)
![Teacher sees the student without fees or status actions](../screenshots/lifecycle/10-teacher-sees-student-1440.png)

### Teacher notifications (bell + sound, English/Urdu)

| When | Level | How often |
|---|---|---|
| A student is assigned to their run (lead or co-teacher) | info | once per run and teacher |
| A student of theirs is frozen / inactive / dropped / completed / re-joins | warning or success | per change |
| Holidays change from a date and they have runs after it | warning | per change |
| Daily reminder: attendance not marked, marks pending, retakes (`ims:teachers:remind`, weekdays 15:40 PKT) | warning | once per teacher, branch and day |
| Class starts within 15 minutes (`ims:teachers:class-soon`, every 5 minutes, working days only) | info | once per class and day |

## 5. Permissions and routes

| Route | Permission |
|---|---|
| `GET /lifecycle` | `lifecycle.view` (owner, head office, branch manager, receptionist, accountant, viewer) |
| `POST /lifecycle/enrollments/{uuid}/preview`, `/{freeze|inactive|rejoin|drop|complete}` | `lifecycle.manage` (owner, head office, branch manager, receptionist); voiding issued invoices also needs `invoices.void`, refunds `payments.refund` |
| `GET /students/{uuid}/timeline`, `/academics`, `/history.pdf` | `students.view` + student access (branch, teacher scope) |
| `GET /teaching`, `/teaching/classes/{course uuid}` | `teaching.portal` (teacher) |
| `GET/PUT /teaching/permissions` | `teaching.manage` |

Other branch or other company: 404. Wrong role: 403. Each route has its own rate-limit bucket.

## 6. Tests

`tests/Feature/Lifecycle` (29 tests): freeze/inactive/re-join/drop/complete with seats, held invoices (nightly issue
skips them; DB CHECK refuses issuing), re-join into a full room (refused, everything rolled back), drop with
credit and refund (too large a refund rolls back the whole drop), completed is final (service + trigger), returning
student on the same record, double submit, date rules, nightly completion log, HTTP access by role / branch /
company / teacher, fee and contact switches, timeline / academics / PDF, report, duplicate check, history mirror and
append-only log, teacher portal scope, permission switches, every notification kind with de-duplication.

## 7. Known limits

- A re-joined run that was interrupted restarts with its **full** length, not just the remaining days.
- **Drop is final** for that enrolment. Only frozen/inactive enrolments can re-join. A dropped or completed student
  comes back through a new enrolment.
- Held invoices keep status `scheduled` with `held_at` set. Billing lists do not yet show an "on hold" label (the
  student's Marks & fees tab does).
- Lifecycle actions are offered only for enrolments of the branch currently selected in the top bar.
- Old demo data has frozen enrolments whose runs are still `planned` (created before "paused" existed).
  Re-joining them works; they just did not release seats at the time.
