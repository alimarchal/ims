import { Link } from '@inertiajs/react';
import { AlarmClock, CalendarCheck, CalendarDays, ClipboardList, GraduationCap, NotebookPen, RotateCcw, Users, Wallet } from 'lucide-react';
import { Badge, Card, EmptyState, LinkButton, Stat } from '@/components/ui';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

export interface TeacherClass {
    key: string;
    course_id: string;
    course: string;
    course_code: string | null;
    room_id: string | null;
    room: string | null;
    slot_id: string | null;
    slot: string | null;
    starts_at: string | null;
    ends_at: string | null;
    running: number;
    planned: number;
    done: number;
    today: number;
    first_day: string | null;
    last_day: string | null;
}

interface PendingRow {
    item_id: string;
    student_id: string | null;
    student: string;
    admission_no: string | null;
    course: string | null;
    room: string | null;
    room_id: string | null;
    slot: string | null;
    slot_id: string | null;
    starts_on: string;
    ends_on: string;
    status: string;
    result?: { percent: number; grade: string } | null;
}

type PendingKey = 'attendance' | 'marks' | 'retake' | 'ending' | 'starting';

interface Props {
    today: string;
    classes: TeacherClass[];
    /** running + planned, each student once (a student of two hours is in two classes) */
    students: number;
    pending: Record<PendingKey, PendingRow[]> & { counts: Record<PendingKey, number> };
    can: { marks: boolean; attendance: boolean; contacts: boolean; fees: boolean; payslip: boolean; reports: boolean };
}

export const classHref = (c: { course_id: string; room_id: string | null; slot_id: string | null }): string => {
    const q = new URLSearchParams();
    if (c.room_id) q.set('room', c.room_id);
    if (c.slot_id) q.set('slot', c.slot_id);
    const s = q.toString();
    return `/teaching/classes/${c.course_id}${s ? `?${s}` : ''}`;
};

const time = (v: string | null) => (v ? v.slice(0, 5) : '');

/** Teacher portal landing page: today's classes, pending work, own timetable and payslip. Only the teacher's own students. */
export default function TeachingIndex({ today, classes, students, pending, can }: Props) {
    const { t } = useT();
    const todays = classes.filter((c) => c.today > 0).sort((a, b) => (a.starts_at ?? '').localeCompare(b.starts_at ?? ''));
    const sorted = [...classes].sort((a, b) => (a.starts_at ?? '').localeCompare(b.starts_at ?? '') || a.course.localeCompare(b.course));
    const attendanceHref = (r: { room_id: string | null; slot_id: string | null }) => `/attendance?${new URLSearchParams({ date: today, ...(r.room_id ? { room: r.room_id } : {}), ...(r.slot_id ? { slot: r.slot_id } : {}) }).toString()}`;

    const groups: { key: PendingKey; icon: typeof CalendarCheck; show: boolean; href: (r: PendingRow) => string; tone: 'warning' | 'danger' | 'info' }[] = [
        { key: 'attendance', icon: CalendarCheck, show: can.attendance, href: attendanceHref, tone: 'warning' },
        { key: 'marks', icon: NotebookPen, show: can.marks, href: (r) => `/marks/items/${r.item_id}`, tone: 'warning' },
        { key: 'retake', icon: RotateCcw, show: can.marks, href: (r) => `/marks/items/${r.item_id}`, tone: 'danger' },
        { key: 'ending', icon: AlarmClock, show: true, href: (r) => (can.marks ? `/marks/items/${r.item_id}` : `/students/${r.student_id}`), tone: 'info' },
        { key: 'starting', icon: CalendarDays, show: true, href: (r) => `/students/${r.student_id}`, tone: 'info' },
    ];
    const visible = groups.filter((g) => g.show);
    const pendingTotal = visible.reduce((n, g) => n + (g.key === 'ending' || g.key === 'starting' ? 0 : pending.counts[g.key]), 0);

    return (
        <AppLayout title={t('teach.title')} subtitle={t('teach.subtitle', { date: formatDate(today) })}
            actions={<>
                <PagePrint title={t('teach.timetable')} disabled={classes.length === 0} sections={() => [section(sorted, [
                    { header: t('teach.col.course'), text: (c) => c.course }, { header: t('teach.col.time'), text: (c) => `${time(c.starts_at)}${c.ends_at ? `–${time(c.ends_at)}` : ''}` }, { header: t('teach.col.room'), text: (c) => c.room },
                    { header: t('teach.col.dates'), text: (c) => (c.first_day ? `${formatDate(c.first_day)} – ${formatDate(c.last_day)}` : '') }, { header: t('teach.col.students'), end: true, text: (c) => c.running + c.planned },
                ])]} />
                {can.payslip ? <LinkButton href="/payroll/my" icon={<Wallet className="size-4" aria-hidden />}>{t('teach.payslip')}</LinkButton> : null}
            </>}>
            <div className="mb-5 grid grid-cols-2 gap-3 md:grid-cols-4">
                <Stat label={t('teach.stat.classes')} value={classes.length} icon={<GraduationCap className="size-4" aria-hidden />} />
                <Stat label={t('teach.stat.today')} value={todays.length} icon={<CalendarDays className="size-4" aria-hidden />} />
                <Stat label={t('teach.stat.students')} value={students} icon={<Users className="size-4" aria-hidden />} />
                <Stat label={t('teach.stat.pending')} value={pendingTotal} tone={pendingTotal > 0 ? 'warning' : 'success'} icon={<ClipboardList className="size-4" aria-hidden />} />
            </div>

            <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_26rem] xl:items-start [&>*]:min-w-0">
                <div className="flex min-w-0 flex-col gap-5">
                <Card flush>
                    <div className="border-b border-line px-5 py-3"><h2 className="text-[15px] font-semibold">{t('teach.todayClasses')}</h2></div>
                    {todays.length === 0 ? <EmptyState icon={CalendarDays} title={t('teach.noClassToday')} compact /> : (
                        <ul className="divide-y divide-line">
                            {todays.map((c) => (
                                <li key={c.key} className="flex flex-wrap items-center gap-3 px-5 py-3" data-testid="today-class">
                                    <span className="ltr-iso w-20 shrink-0 text-[13px] sm:w-24 font-semibold tabular-nums text-ink-2">{time(c.starts_at)}{c.ends_at ? `–${time(c.ends_at)}` : ''}</span>
                                    <Link href={classHref(c)} className="min-w-0 flex-1 hover:underline">
                                        <span className="block font-medium text-ink sm:truncate">{c.course}</span>
                                        <span className="block text-[12px] text-ink-3">{[c.room, t('teach.studentsN', { n: c.today })].filter(Boolean).join(' · ')}</span>
                                    </Link>
                                    {can.attendance ? <LinkButton size="sm" variant="tinted" href={attendanceHref(c)} icon={<CalendarCheck className="size-3.5" aria-hidden />}>{t('teach.attendance')}</LinkButton> : null}
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

            <Card flush>
                <div className="border-b border-line px-5 py-3"><h2 className="text-[15px] font-semibold">{t('teach.timetable')}</h2><p className="text-[12px] text-ink-3">{t('teach.timetableHint')}</p></div>
                {classes.length === 0 ? <EmptyState icon={GraduationCap} title={t('teach.noClasses')} description={t('teach.noClassesHint')} compact /> : (
                    <>
                    {/* phones: one line per class */}
                    <ul className="divide-y divide-line sm:hidden">
                        {sorted.map((c) => (
                            <li key={c.key} className="px-4 py-2.5 text-[13px]" data-testid="class-item">
                                <Link href={classHref(c)} className="flex items-baseline gap-3">
                                    <span className="ltr-iso w-20 shrink-0 font-semibold tabular-nums text-ink-2">{time(c.starts_at)}{c.ends_at ? `–${time(c.ends_at)}` : ''}</span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium text-accent">{c.course}</span>
                                        <span className="block text-[12px] text-ink-3">{[c.room, c.first_day ? `${formatDate(c.first_day)} – ${formatDate(c.last_day)}` : null, t('teach.studentsN', { n: c.running + c.planned })].filter(Boolean).join(' · ')}</span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    <div className="hidden overflow-x-auto sm:block">
                        <table className="w-full text-[13px]">
                            <thead className="text-[12px] text-ink-3">
                                <tr className="border-b border-line">
                                    <th className="px-5 py-2 text-start font-medium">{t('teach.col.time')}</th>
                                    <th className="px-3 py-2 text-start font-medium">{t('teach.col.course')}</th>
                                    <th className="px-3 py-2 text-start font-medium">{t('teach.col.room')}</th>
                                    <th className="px-3 py-2 text-start font-medium">{t('teach.col.dates')}</th>
                                    <th className="px-5 py-2 text-end font-medium">{t('teach.col.students')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-line">
                                {sorted.map((c) => (
                                    <tr key={c.key} className="hover:bg-hover" data-testid="class-row">
                                        <td className="ltr-iso px-5 py-2.5 whitespace-nowrap tabular-nums">{time(c.starts_at)}{c.ends_at ? `–${time(c.ends_at)}` : ''}</td>
                                        <td className="px-3 py-2.5"><Link href={classHref(c)} className="font-medium text-accent hover:underline">{c.course}</Link>{c.slot ? <span className="block text-[12px] text-ink-3">{c.slot}</span> : null}</td>
                                        <td className="px-3 py-2.5">{c.room ?? '—'}</td>
                                        <td className="px-3 py-2.5 whitespace-nowrap">{c.first_day ? `${formatDate(c.first_day)} – ${formatDate(c.last_day)}` : '—'}</td>
                                        <td className="px-5 py-2.5 text-end tabular-nums">{c.running + c.planned}{c.done > 0 ? <span className="text-ink-3"> (+{c.done})</span> : null}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    </>
                )}
            </Card>
                </div>

                <Card flush>
                    <div className="border-b border-line px-5 py-3"><h2 className="text-[15px] font-semibold">{t('teach.pending')}</h2></div>
                    <div className="divide-y divide-line">
                        {visible.map((g) => {
                            const rows = pending[g.key];
                            const Icon = g.icon;
                            return (
                                <details key={g.key} className="group px-5 py-3" open={rows.length > 0 && rows.length <= 6} data-testid={`pending-${g.key}`}>
                                    <summary className="flex cursor-pointer list-none items-center gap-2 text-[14px] font-medium text-ink">
                                        <Icon className="size-4 text-ink-3" aria-hidden />
                                        <span className="flex-1">{t(`teach.p.${g.key}` as MessageKey)}</span>
                                        <Badge tone={rows.length > 0 ? g.tone : 'success'}>{rows.length}</Badge>
                                    </summary>
                                    {rows.length > 0 ? (
                                        <ul className="mt-2 flex flex-col gap-1">
                                            {rows.slice(0, 30).map((r) => (
                                                <li key={`${g.key}-${r.item_id}`}>
                                                    <Link href={g.href(r)} className="flex flex-wrap items-center gap-x-2 rounded-lg px-2 py-1.5 text-[13px] hover:bg-hover">
                                                        <span className="font-medium text-ink">{r.student}</span>
                                                        <span className="ltr-iso text-ink-3">{r.admission_no}</span>
                                                        <span className="min-w-0 flex-1 truncate text-ink-2">{r.course}</span>
                                                        <span className="text-[12px] text-ink-3">
                                                            {g.key === 'starting' ? formatDate(r.starts_on) : g.key === 'retake' && r.result ? `${r.result.percent}% · ${r.result.grade}` : formatDate(r.ends_on)}
                                                        </span>
                                                    </Link>
                                                </li>
                                            ))}
                                        </ul>
                                    ) : <p className="mt-1 text-[12px] text-ink-3">{t('teach.p.clear')}</p>}
                                </details>
                            );
                        })}
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
