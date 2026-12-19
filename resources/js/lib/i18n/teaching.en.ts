import type { Keys } from '@/lib/i18n/registry';

/** Teacher portal ("My classes") and per-teacher permission switches. */
const en = {
    'teach.title': 'My classes',
    'teach.subtitle': 'Today, {date}',
    'teach.payslip': 'My payslips',
    'teach.stat.classes': 'Classes',
    'teach.stat.today': 'Classes today',
    'teach.stat.students': 'Students',
    'teach.stat.pending': 'Pending work',
    'teach.todayClasses': 'Today',
    'teach.noClassToday': 'No class today',
    'teach.studentsN': 'Students: {n}',
    'teach.attendance': 'Attendance',
    'teach.marks': 'Marks',
    'teach.pending': 'Pending',
    'teach.p.attendance': 'Attendance not marked today',
    'teach.p.marks': 'Marks not entered',
    'teach.p.retake': 'Failed: needs retake',
    'teach.p.ending': 'Course ends within 7 days',
    'teach.p.starting': 'New students starting within 7 days',
    'teach.p.clear': 'All clear',
    'teach.timetable': 'My timetable',
    'teach.timetableHint': 'Every class you teach, with time, room and dates',
    'teach.noClasses': 'No classes assigned yet',
    'teach.noClassesHint': 'The office assigns you to course runs; they appear here.',
    'teach.col.time': 'Time',
    'teach.col.course': 'Course',
    'teach.col.room': 'Room',
    'teach.col.dates': 'Dates',
    'teach.col.students': 'Students',
    'teach.noStudents': 'No students in this class',
    'teach.noContacts': 'Contacts hidden',
    'teach.att.present': 'Present today',
    'teach.att.absent': 'Absent today',
    'teach.att.late': 'Late today',
    'teach.att.leave': 'On leave today',
    'teach.att.none': 'Not marked',
    'teach.attPercent': 'Attendance {p}%',
    'teach.feeDue': 'Fee due {amount}',
    'teach.feeOverdue': 'Overdue {amount}',
    'teach.feeClear': 'Fees clear',
    'teach.perm.title': 'Teacher permissions',
    'teach.perm.subtitle': 'What each teacher can do in "My classes"',
    'teach.perm.none': 'No teachers yet',
    'teach.perm.noneHint': 'Give a user the Teacher role in Admin > Users.',
    'teach.perm.inactive': 'Login disabled',
    'teach.perm.saved': 'Saved for {name}',
    'teach.perm.changed': 'Changed for this teacher',
    'teach.perm.default': 'Role default',
    'teach.perm.marks_enter': 'Enter marks',
    'teach.perm.attendance_mark': 'Mark attendance',
    'teach.perm.teaching_contacts': 'See student contacts',
    'teach.perm.teaching_fees': 'See fee status',
};

export default en;

declare module '@/lib/i18n/registry' {
    // eslint-disable-next-line @typescript-eslint/no-empty-object-type
    interface Messages extends Keys<typeof en> {}
}
