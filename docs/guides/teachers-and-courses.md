# Teachers, courses and concurrent programmes

How the system handles many teachers per class, students in several programmes at once, courses of any length
(15 days, 1 month, 3 months...), optional courses inside a programme, holidays, and the teacher reports.

## Teachers and students (many to many)

* A teacher is a **user with the `teacher` role** in a branch. There is no separate teacher table.
* Each course run (`enrollment_items`) has one **lead teacher** (`enrollment_items.teacher_id`, else the enrolment's
  `teacher_id`). Extra teachers of the same run are stored in **`enrollment_item_teachers`** (item, teacher, role label
  such as *Theory* or *Practical*). A database trigger refuses a co-teacher row that repeats the lead teacher.
* The view **`enrollment_item_teacher_links`** lists every (run, teacher) pair, lead or co-teacher. All of these read it:
  * teacher visibility: a teacher sees the students of any run they are attached to (`StudentAccess`, `ItemAccess`,
    enrolment lists, dashboard classes);
  * the schedule screen, which shows co-teachers next to each course;
  * the teacher reports.
* **Default teachers per course** (`course_teachers`, with a role and order) are set in *Academics > Courses > More
  options*. When a student is enrolled, the first default teacher becomes the lead and the others become co-teachers. A
  teacher picked in the enrolment wizard always becomes the lead.
* One teacher can teach any number of students in any number of programmes.

## Concurrent programmes

* A student can have several open enrolments at the same time, for example a computer diploma and *Spoken English*.
  Each enrolment has its own invoices, discounts and price lock. Open the enrolment wizard again from the student
  profile to add one.
* **Time clash check.** The same student cannot sit in two classes at overlapping times on overlapping dates, in any
  branch. Rooms do not matter.
  * The preview shows a warning.
  * Saving is refused with a modal (`student_time_clash`) that names the clashing course and time, and suggests the
    nearest free slot.
* Enrolling twice in the *same* programme while the first enrolment is open is still refused.

## Designing courses (Academics > Courses)

The course form shows the basics first. Everything else is under **More options**.

| Field | Meaning |
|---|---|
| Name, Urdu name, code | as before |
| Category | computer / IT, language, exam preparation, design, programming, office, other (used for filters and reports) |
| **How long is it?** | *By hours and pace*: credit hours ÷ the pace plan's daily hours (the old behaviour). *Fixed length*: a number plus a unit (working days, weeks, months). |
| Tuition fee | optional; creates the first fee rate, effective today. Change it later in *Fees > Rates* (with effective dates). |
| More options: hours per day | overrides the pace for this course; the class then takes that many hourly slots |
| More options: room type | lab, classroom or any. The enrolment refuses a room of the wrong type (`room_kind_mismatch`). |
| More options: default teachers | several teachers, each with a role label |

How fixed lengths are counted (`WorkingCalendar`, `Course::runEnd()`):

* **Days** count working days only, so a 15-day course takes exactly 15 working days. Weekly off days and
  holidays are skipped.
* **Weeks and months** count calendar time. The run ends on the last working day on or before the start date plus N
  weeks or months, minus one day. Example: a 1-month course starting 3 Mar 2027 ends on 2 Apr 2027.

**Programme options** (*Academics > Programmes > a programme*):

* **Billing mode**
  * *Per course*: one tuition invoice per course run, as before.
  * *Single*: one invoice for the whole programme, issued on the enrolment day and due on the first class. Use it
    for short courses: a 15-day English course produces exactly one invoice, due on the start day.
* **Optional courses and lengths**
  * Add choice groups such as "Specialisation: choose 2 of 3". Mark each course as *Required* or as part of a group.
  * You can also give a course its own length inside this programme only.
  * The enrolment wizard then asks for the choices before the preview, and the schedule, fees and certificate use only
    the chosen courses. Missing or wrong choices are refused (`electives_required`, `electives_invalid`).

![Course form](../screenshots/teachers/07-course-form-fixed-length-desktop.png)
![Programme choices](../screenshots/teachers/08-program-choices-desktop.png)

## Holidays and the schedule

* A new schedule never puts a class or a due date on an off day: dates move to the next working day.
* When a holiday is added or removed later, `CalendarChanged` reaches `ScheduleRebuilder`:
  * Runs that have not started move, and the following runs of the same enrolment shift with them.
  * Unpaid invoices of the runs that moved move with them.
  * Runs already in progress and paid invoices stay where they are.
  * Seat capacity is checked again.
  * Holidays of one branch only affect that branch.
* The activity log records `calendar.schedules_shifted`, with how many enrolments and runs moved and the reason.
* The enrolment screen shows *Moved due to holiday: <name>* next to each run that moved.

## Teacher reports (Overview > Teacher reports)

Permission `reports.teacher`:

* Owner, head office, branch manager and accountant see every teacher.
* A **teacher sees only their own classes**. The teacher filter is forced to them, and the *No teacher* tab is
  hidden.

Choose a date range. *More filters* adds teacher, room, time slot and branch.

| Tab | What it shows |
|---|---|
| By teacher and slot | per teacher, per time slot (from–to): students, running and completed counts, courses and rooms. *Show names* lists each student with admission no., course and dates; co-teachers are labelled with their role. |
| Timetable grid | teachers × hourly slots with student counts, like a weekly timetable. A 2-hour class counts in both hours. Totals per slot. |
| Teacher load | students, running and completed, course runs, courses, slots, hours per day |
| No teacher | live course runs with no teacher at all (office users only) |
| Room occupancy | students per room and slot against the room capacity (%) |

* **Print** gives an A4 PDF through mPDF. The grid and slot views print in landscape. The PDF is black and white,
  with the institute and branch header, the period, totals, and *Page x of y*.
* **CSV** downloads the same rows. Every print and export is written to the audit log.

![By teacher and slot](../screenshots/teachers/01-report-by-teacher-and-slot-desktop.png)
![Timetable grid](../screenshots/teachers/02-report-timetable-grid-desktop.png)
![PDF](../screenshots/teachers/11-pdf-by-teacher-and-slot.png)

## Code map

| Concern | Where |
|---|---|
| Schema | `database/migrations/2027_01_09_000001_extend_academics_for_teachers_and_courses.php` |
| Lengths, electives, billing mode, teachers, clash warning | `App\Services\Enrollment\ScheduleGenerator`, `Course::runEnd()` |
| Student clash | `App\Services\Enrollment\StudentTimetable` |
| Teacher links | `App\Services\Enrollment\TeacherLinks`, view `enrollment_item_teacher_links` |
| Course designer | `App\Services\Catalog\CourseDesigner` |
| Holiday shifts | `App\Listeners\ShiftSchedulesOnCalendarChange`, `ScheduleRebuilder` |
| Reports | `App\Services\Reports\Teachers\TeacherReports`, `TeacherReportsController`, `routes/teacher_reports.php`, `config/modules/teacher_reports.php`, `resources/views/reports/teachers/pdf.blade.php` |
| Tests | `tests/Feature/Billing/AcademicFlexibilityTest.php`, `TeacherReportsTest.php`, `tests/Feature/Catalog/CourseDesignTest.php` |
