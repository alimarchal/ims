import { Link } from '@inertiajs/react';
import { CalendarCheck, NotebookPen, Phone, Users } from 'lucide-react';
import { Badge, Card, EmptyState, LinkButton, Stat, StatusPill } from '@/components/ui';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Row {
    item_id: string;
    student_id: string | null;
    student: string;
    admission_no: string | null;
    status: string;
    enrollment_status: string | null;
    starts_on: string;
    ends_on: string;
    today: string | null;
    attendance_percent: number | null;
    result: { percent: number; grade: string; passed: boolean } | null;
    mobile: string | null;
    fees: { due: string; overdue: string } | null;
}

interface Props {
    today: string;
    class: { course_id: string; course: string; room_id: string | null; room?: string | null; slot_id: string | null; slot?: string | null; starts_at?: string | null; ends_at?: string | null };
    students: Row[];
    can: { marks: boolean; attendance: boolean; contacts: boolean; fees: boolean; payslip: boolean; reports: boolean };
}

/** One class of the teacher: its students, today's attendance, marks/result, and contacts / fee status only when allowed. */
export default function TeachingClass({ today, class: c, students, can }: Props) {
    const { t } = useT();
    const q = new URLSearchParams({ date: today, ...(c.room_id ? { room: c.room_id } : {}), ...(c.slot_id ? { slot: c.slot_id } : {}) }).toString();
    const time = [c.starts_at?.slice(0, 5), c.ends_at?.slice(0, 5)].filter(Boolean).join('–');

    return (
        <AppLayout title={c.course} subtitle={[c.room, c.slot ?? time].filter(Boolean).join(' · ')} backHref="/teaching"
            crumbs={[{ label: t('teach.title'), href: '/teaching' }, { label: c.course }]}
            actions={<>
                <PagePrint title={c.course} period={[c.room, c.slot ?? time].filter(Boolean).join(' · ') || undefined} disabled={students.length === 0} sections={() => [section(students, [
                    { header: t('cert.att.student'), text: (s) => `${s.student}\n${s.admission_no ?? ''}` }, { header: t('teach.col.dates'), text: (s) => `${formatDate(s.starts_on)} – ${formatDate(s.ends_on)}` },
                    ...(can.contacts ? [{ header: t('students.col.mobile'), text: (s: Row) => s.mobile }] : []),
                    { header: t('catalog.status'), text: (s) => t(`life.item.${s.status}` as MessageKey) }, { header: t('cert.att.status'), text: (s) => [s.today ? t(`teach.att.${s.today}` as MessageKey) : '', s.attendance_percent !== null ? `${s.attendance_percent}%` : ''].filter(Boolean).join(' · ') },
                    { header: t('teach.marks'), text: (s) => (s.result ? `${s.result.percent}% · ${s.result.grade}` : '') },
                    ...(can.fees ? [{ header: t('billing.overdue'), text: (s: Row) => formatMoney(s.fees?.overdue ?? 0), total: (s: Row) => s.fees?.overdue }] : []),
                ])]} />
                {can.attendance ? <LinkButton href={`/attendance?${q}`} variant="primary" icon={<CalendarCheck className="size-4" aria-hidden />}>{t('teach.attendance')}</LinkButton> : null}
            </>}>
            {students.length > 0 ? (
                <div className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
                    <Stat label={t('teach.stat.students')} value={students.length} />
                    <Stat label={t('teach.att.present')} value={students.filter((s) => s.today && s.today !== 'absent' && s.today !== 'leave').length} tone="success" />
                    <Stat label={t('teach.att.absent')} value={students.filter((s) => s.today === 'absent').length} tone="danger" />
                    <Stat label={t('teach.att.none')} value={students.filter((s) => !s.today && s.status === 'running').length} tone="warning" />
                </div>
            ) : null}
            <Card flush>
                <div className="flex items-center gap-2 border-b border-line px-5 py-3">
                    <Users className="size-4 text-ink-3" aria-hidden />
                    <h2 className="flex-1 text-[15px] font-semibold">{t('teach.studentsN', { n: students.length })}</h2>
                    {!can.contacts ? <Badge>{t('teach.noContacts')}</Badge> : null}
                </div>
                {students.length === 0 ? <EmptyState icon={Users} title={t('teach.noStudents')} compact /> : (
                    <ul className="divide-y divide-line">
                        {students.map((s) => (
                            <li key={s.item_id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3 lg:grid lg:grid-cols-[minmax(0,1fr)_10rem_minmax(0,1.4fr)_7rem]" data-testid="roster-row">
                                <div className="min-w-0 flex-1 basis-full sm:basis-auto lg:basis-0">
                                    <Link href={`/students/${s.student_id}`} className="font-medium text-ink hover:underline">{s.student}</Link>
                                    <p className="text-[12px] text-ink-3"><span className="ltr-iso">{s.admission_no}</span> · {formatDate(s.starts_on)} – {formatDate(s.ends_on)}</p>
                                </div>
                                <div>{s.mobile ? <a href={`tel:${s.mobile.replace(/\s/g, '')}`} className="ltr-iso inline-flex items-center gap-1 text-[13px] text-accent hover:underline"><Phone className="size-3.5" aria-hidden />{s.mobile}</a> : null}</div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <StatusPill status={s.status} label={t(`life.item.${s.status}` as MessageKey)} />
                                    {s.enrollment_status && s.enrollment_status !== 'active' ? <StatusPill status={s.enrollment_status} label={t(`life.st.${s.enrollment_status}` as MessageKey)} /> : null}
                                    {s.today ? <Badge tone={s.today === 'absent' ? 'danger' : 'success'}>{t(`teach.att.${s.today}` as MessageKey)}</Badge> : s.status === 'running' ? <Badge tone="warning">{t('teach.att.none')}</Badge> : null}
                                    {s.attendance_percent !== null ? <Badge tone="info">{t('teach.attPercent', { p: s.attendance_percent })}</Badge> : null}
                                    {s.result ? <Badge tone={s.result.passed ? 'success' : 'danger'}>{`${s.result.percent}% · ${s.result.grade}`}</Badge> : null}
                                    {s.fees ? <Badge tone={Number(s.fees.overdue) > 0 ? 'danger' : Number(s.fees.due) > 0 ? 'warning' : 'success'}>{Number(s.fees.overdue) > 0 ? t('teach.feeOverdue', { amount: formatMoney(s.fees.overdue) }) : Number(s.fees.due) > 0 ? t('teach.feeDue', { amount: formatMoney(s.fees.due) }) : t('teach.feeClear')}</Badge> : null}
                                </div>
                                <div className="lg:text-end">
                                    {can.marks ? <LinkButton size="sm" variant="tinted" href={`/marks/items/${s.item_id}`} icon={<NotebookPen className="size-3.5" aria-hidden />}>{t('teach.marks')}</LinkButton> : null}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </AppLayout>
    );
}
