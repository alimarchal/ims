import { Link, router } from '@inertiajs/react';
import { Activity, PhoneCall, UserRoundCheck, Users } from 'lucide-react';
import { Badge, Card, EmptyState, Stat, StatusPill } from '@/components/ui';
import { FilterBar, type FilterDef } from '@/components/datalist';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    filters: { from: string; to: string };
    students: { code: string; en: string; ur: string; n: number }[];
    enrolments: Record<string, number>;
    moves: Record<string, number>;
    recent: { event: string; date: string; reason: string | null; student_id: string; student: string; admission_no: string; program: string | null; by: string | null }[];
    follow_up: { enrollment_id: string; status: string; since: string; return_on: string | null; student_id: string; student: string; admission_no: string; program: string | null }[];
}

const ENROLMENT_ORDER = ['active', 'frozen', 'inactive', 'completed', 'dropped', 'transferred'];
const MOVE_ORDER = ['admitted', 'readmitted', 'frozen', 'inactive', 'rejoined', 'completed', 'graduated', 'dropped', 'transferred'];
const TONE: Record<string, 'success' | 'warning' | 'danger' | 'info' | 'neutral'> = {
    admitted: 'success', readmitted: 'success', rejoined: 'success', frozen: 'warning', inactive: 'warning', completed: 'info', graduated: 'info', dropped: 'danger', transferred: 'neutral',
};

/** Who is active, who left mid-course, who came back: counts by status, changes in a period and a follow-up list. */
export default function LifecycleReport({ filters, students, enrolments, moves, recent, follow_up }: Props) {
    const { t, pick } = useT();
    const defs: FilterDef[] = [{ key: 'period', label: t('life.report.period'), type: 'dateRange', fromKey: 'from', toKey: 'to' }];
    /** A half-open choice keeps the other end, without ever ending before it starts. No dates = this month. */
    const show = (from?: string, to?: string) => {
        const end = to ?? (from && from > filters.to ? from : filters.to);
        const start = from ?? (end < filters.from ? end : filters.from);
        router.get('/lifecycle', from || to ? { from: start, to: end } : {}, { preserveState: true, preserveScroll: true });
    };
    const days = (d: string) => Math.max(0, Math.round((Date.now() - new Date(`${d}T00:00:00`).getTime()) / 86400000));

    return (
        <AppLayout title={t('life.report.title')} subtitle={t('life.report.subtitle')}
            actions={<PagePrint title={t('life.report.title')} period={`${formatDate(filters.from)} – ${formatDate(filters.to)}`} sections={() => [
                section(students, [{ header: t('life.report.status'), text: (s) => pick(s) }, { header: t('life.report.student'), end: true, text: (s) => s.n }], t('life.report.students')),
                section(ENROLMENT_ORDER, [{ header: t('life.report.status'), text: (s) => t(`life.st.${s}` as MessageKey) }, { header: t('life.tl.type.enrolment'), end: true, text: (s) => enrolments[s] ?? 0 }], t('life.report.enrolments')),
                section(MOVE_ORDER, [{ header: t('life.report.event'), text: (m) => t(`life.ev.${m}` as MessageKey) }, { header: t('life.report.moves'), end: true, text: (m) => moves[m] ?? 0 }], t('life.report.moves')),
                section(recent, [
                    { header: t('life.report.student'), text: (r) => `${r.student}\n${r.admission_no}` }, { header: t('life.report.event'), text: (r) => t(`life.ev.${r.event}` as MessageKey) }, { header: t('life.report.date'), text: (r) => formatDate(r.date) },
                    { header: t('life.report.program'), text: (r) => [r.program, r.reason].filter(Boolean).join('\n') }, { header: t('life.report.by'), text: (r) => r.by },
                ], t('life.report.recent')),
                section(follow_up, [
                    { header: t('life.report.student'), text: (r) => `${r.student}\n${r.admission_no}` }, { header: t('life.report.status'), text: (r) => t(`life.st.${r.status}` as MessageKey) },
                    { header: t('life.report.date'), text: (r) => `${formatDate(r.since)}\n${t('life.report.days', { n: days(r.since) })}` },
                    { header: t('life.report.returnOn'), text: (r) => (r.return_on ? formatDate(r.return_on) : '') }, { header: t('life.report.program'), text: (r) => r.program },
                ], t('life.report.followUp')),
            ]} />}>
            <Card className="mb-5">
                <FilterBar
                    id="lifecycle"
                    values={{ ...(filters.from ? { from: filters.from } : {}), ...(filters.to ? { to: filters.to } : {}) }}
                    onChange={(next) => show(next.from, next.to)}
                    filters={defs}
                />
            </Card>

            <h2 className="mb-2 text-[15px] font-semibold">{t('life.report.students')}</h2>
            <div className="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                {students.map((s) => <Stat key={s.code} label={pick(s)} value={s.n} tone={TONE[s.code] ?? (s.code === 'active' ? 'success' : 'neutral')} icon={<Users className="size-4" aria-hidden />} />)}
            </div>

            <div className="mb-5 grid gap-5 lg:grid-cols-2 [&>*]:min-w-0">
                <Card>
                    <h2 className="mb-3 text-[15px] font-semibold">{t('life.report.enrolments')}</h2>
                    <ul className="flex flex-col gap-2" data-testid="enrolment-counts">
                        {ENROLMENT_ORDER.map((s) => (
                            <li key={s} className="flex items-center gap-3">
                                <StatusPill status={s} label={t(`life.st.${s}` as MessageKey)} />
                                <span className="h-2 flex-1 overflow-hidden rounded-full bg-surface-2">
                                    <span className="block h-full rounded-full bg-accent" style={{ width: `${Math.min(100, ((enrolments[s] ?? 0) / Math.max(1, ...Object.values(enrolments))) * 100)}%` }} />
                                </span>
                                <span className="w-10 text-end font-semibold tabular-nums">{enrolments[s] ?? 0}</span>
                            </li>
                        ))}
                    </ul>
                </Card>
                <Card>
                    <h2 className="mb-3 text-[15px] font-semibold">{t('life.report.moves')}</h2>
                    <div className="flex flex-wrap gap-2" data-testid="move-counts">
                        {MOVE_ORDER.map((m) => <Badge key={m} tone={(moves[m] ?? 0) > 0 ? TONE[m] : 'neutral'}>{`${t(`life.ev.${m}` as MessageKey)}: ${moves[m] ?? 0}`}</Badge>)}
                    </div>
                </Card>
            </div>

            <div className="grid gap-5 lg:grid-cols-2 [&>*]:min-w-0">
                <Card flush>
                    <div className="flex items-center gap-2 border-b border-line px-5 py-3"><Activity className="size-4 text-ink-3" aria-hidden /><h2 className="text-[15px] font-semibold">{t('life.report.recent')}</h2></div>
                    {recent.length === 0 ? <EmptyState icon={UserRoundCheck} title={t('life.report.none')} compact /> : (
                        <ul className="divide-y divide-line">
                            {recent.map((r, i) => (
                                <li key={i} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-5 py-2.5" data-testid="recent-row">
                                    <Badge tone={TONE[r.event] ?? 'neutral'}>{t(`life.ev.${r.event}` as MessageKey)}</Badge>
                                    <Link href={`/students/${r.student_id}`} className="min-w-0 flex-1 truncate font-medium text-ink hover:underline">{r.student} <span className="ltr-iso text-[12px] font-normal text-ink-3">{r.admission_no}</span></Link>
                                    <span className="text-[12px] text-ink-3">{formatDate(r.date)}</span>
                                    {r.program || r.reason ? <p className="w-full truncate text-[12px] text-ink-2">{[r.program, r.reason, r.by].filter(Boolean).join(' · ')}</p> : null}
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
                <Card flush>
                    <div className="flex items-center gap-2 border-b border-line px-5 py-3"><PhoneCall className="size-4 text-ink-3" aria-hidden /><h2 className="text-[15px] font-semibold">{t('life.report.followUp')}</h2></div>
                    {follow_up.length === 0 ? <EmptyState icon={PhoneCall} title={t('life.report.none')} compact /> : (
                        <ul className="divide-y divide-line">
                            {follow_up.map((r) => (
                                <li key={r.enrollment_id} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-5 py-2.5" data-testid="follow-row">
                                    <StatusPill status={r.status} label={t(`life.st.${r.status}` as MessageKey)} />
                                    <Link href={`/students/${r.student_id}`} className="min-w-0 flex-1 truncate font-medium text-ink hover:underline">{r.student} <span className="ltr-iso text-[12px] font-normal text-ink-3">{r.admission_no}</span></Link>
                                    <span className="text-[12px] text-ink-3">{t('life.report.days', { n: days(r.since) })}</span>
                                    <p className="w-full truncate text-[12px] text-ink-2">{[r.program, t('life.report.since', { date: formatDate(r.since) }), r.return_on ? `${t('life.report.returnOn')}: ${formatDate(r.return_on)}` : null].filter(Boolean).join(' · ')}</p>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
