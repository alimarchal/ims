import type { Keys } from '@/lib/i18n/registry';

/** Teacher-wise reports (per teacher and slot, timetable grid, load, unassigned, occupancy). */
const en = {
    'treports.title': 'Teacher reports',
    'treports.subtitle': 'Who teaches whom, when, and how full each slot is',
    'treports.view.slots': 'By teacher and slot',
    'treports.view.timetable': 'Timetable grid',
    'treports.view.load': 'Teacher load',
    'treports.view.unassigned': 'No teacher',
    'treports.view.occupancy': 'Room occupancy',
    'treports.from': 'From',
    'treports.to': 'To',
    'treports.filters': 'More filters',
    'treports.teacher': 'Teacher',
    'treports.room': 'Room',
    'treports.slot': 'Time slot',
    'treports.branch': 'Branch',
    'treports.any': 'All',
    'treports.apply': 'Show',
    'treports.print': 'Print',
    'treports.csv': 'CSV',
    'treports.time': 'Time',
    'treports.students': 'Students',
    'treports.running': 'Running',
    'treports.completed': 'Completed',
    'treports.courses': 'Courses',
    'treports.runs': 'Course runs',
    'treports.slots': 'Slots',
    'treports.hoursPerDay': 'Hours per day',
    'treports.capacity': 'Capacity',
    'treports.occupancy': 'Full',
    'treports.teachers': 'Teachers',
    'treports.total': 'Total',
    'treports.student': 'Student',
    'treports.course': 'Course',
    'treports.dates': 'Dates',
    'treports.status': 'Status',
    'treports.showNames': 'Show names',
    'treports.hideNames': 'Hide names',
    'treports.empty': 'Nothing in this period.',
    'treports.own': 'Showing only your own classes.',
    'treports.co': 'co-teacher',
};

export default en;

declare module '@/lib/i18n/registry' {
    interface Messages extends Keys<typeof en> {}
}
