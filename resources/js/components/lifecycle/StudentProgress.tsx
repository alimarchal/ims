import { useCallback, useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { ChevronDown, GraduationCap, NotebookPen, Wallet } from 'lucide-react';
import { Badge, Button, Card, CardHeader, EmptyState, MenuItem, Popover, Skeleton, StatusPill } from '@/components/ui';
import { api } from '@/lib/http';
import { formatDate, formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import { ACTION_ICONS, LifecycleModal, type LifecycleAction } from '@/components/lifecycle/LifecycleModal';

interface Mark { component: string; obtained: string; max: string; by: string | null; at: string | null }
interface CourseRow {
    item_id: string;
    enrollment_id: string;
    program: string | null;
    course: string | null;
    teacher: string | null;
    status: string;
    starts_on: string;
    ends_on: string;
    marks: Mark[];
    result: { percent: number; grade: string; passed: boolean; obtained: number; max: number } | null;
    attempts: { no: number; percent: string | null; grade: string | null; passed: boolean; by: string | null; at: string | null }[];
    attendance: { total: number; present: number; absent: number };
}
interface DueRow { id: string; number: string | null; status: string; issue_date: string; due_date: string; total: string; paid: string; balance: string; held: boolean; program: string | null; overdue: boolean }
export interface EnrolmentState { id: string; program: string | null; branch: string | null; status: string; enrolled_on: string; expected_return_on: string | null; actions: LifecycleAction[] }
interface Academics {
    courses: CourseRow[];
    dues: { rows: DueRow[]; next: string | null } | null;
    enrolments: EnrolmentState[];
    can: { fees: boolean; manage: boolean };
}

/**
 * Profile tab "Courses, marks & fees": each enrolment with its status and the lifecycle actions (freeze, inactive, re-join,
 * drop, complete), the marks of every course run (who entered them and when, attempts, attendance) and the fee dues.
 */
export function StudentProgress({ studentId, onEnrolments }: { studentId: string; onEnrolments?: (e: EnrolmentState[]) => void }) {
    const { t } = useT();
    const [data, setData] = useState<Academics | null>(null);
    const [modal, setModal] = useState<{ action: LifecycleAction; enrolment: EnrolmentState } | null>(null);

    const load = useCallback(() => {
        api.get<Academics>(`/students/${studentId}/academics`).then((d) => { setData(d); onEnrolments?.(d.enrolments); }).catch(() => setData({ courses: [], dues: null, enrolments: [], can: { fees: false, manage: false } }));
    }, [studentId, onEnrolments]);
    useEffect(load, [load]);

    if (data === null) return <Card><div className="flex flex-col gap-3"><Skeleton className="h-12" /><Skeleton className="h-12" /><Skeleton className="h-12" /></div></Card>;

    return (
        <div className="flex flex-col gap-5">
            <Card flush>
                <div className="border-b border-line px-5 py-3"><h2 className="text-[15px] font-semibold">{t('life.pr.enrolments')}</h2></div>
                {data.enrolments.length === 0 ? <EmptyState icon={GraduationCap} title={t('life.pr.noEnrolments')} compact /> : (
                    <ul className="divide-y divide-line">
                        {data.enrolments.map((e) => (
                            <li key={e.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3" data-testid="enrolment-row">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate font-medium text-ink">{e.program ?? '—'}</p>
                                    <p className="text-[12px] text-ink-3">{[e.branch, t('life.pr.since', { date: formatDate(e.enrolled_on) }), e.expected_return_on ? t('life.tl.returnOn', { date: formatDate(e.expected_return_on) }) : null].filter(Boolean).join(' · ')}</p>
                                </div>
                                <StatusPill status={e.status} label={t(`life.st.${e.status}` as MessageKey)} />
                                {e.actions.length > 0 ? (
                                    <Popover label={t('life.pr.change')} role="menu" align="end"
                                        trigger={(p) => <Button {...p} size="sm" variant="tinted" iconEnd={<ChevronDown className="size-3.5 opacity-60" aria-hidden />} data-testid="lifecycle-menu">{t('life.pr.change')}</Button>}>
                                        {({ close }) => (
                                            <>
                                                {e.actions.map((a) => {
                                                    const Icon = ACTION_ICONS[a];
                                                    return <MenuItem key={a} danger={a === 'drop'} icon={<Icon className="size-4" aria-hidden />} onClick={() => { close(); setModal({ action: a, enrolment: e }); }}>{t(`life.action.${a}` as MessageKey)}</MenuItem>;
                                                })}
                                            </>
                                        )}
                                    </Popover>
                                ) : e.status === 'completed' ? <Badge tone="info">{t('life.pr.final')}</Badge> : null}
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            <Card flush>
                <div className="border-b border-line px-5 py-3"><h2 className="flex items-center gap-2 text-[15px] font-semibold"><NotebookPen className="size-4" aria-hidden />{t('life.pr.marks')}</h2></div>
                {data.courses.length === 0 ? <EmptyState icon={NotebookPen} title={t('life.pr.noCourses')} compact /> : (
                    <ul className="divide-y divide-line">
                        {data.courses.map((c) => (
                            <li key={c.item_id} className="px-5 py-3" data-testid="marks-row">
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <p className="min-w-0 flex-1 font-medium text-ink">{c.course}<span className="block text-[12px] font-normal text-ink-3">{[c.program, c.teacher, `${formatDate(c.starts_on)} – ${formatDate(c.ends_on)}`].filter(Boolean).join(' · ')}</span></p>
                                    <StatusPill status={c.status} label={t(`life.item.${c.status}` as MessageKey)} />
                                    {c.result ? <Badge tone={c.result.passed ? 'success' : 'danger'}>{`${c.result.percent}% · ${c.result.grade}`}</Badge> : <Badge>{t('life.pr.noMarks')}</Badge>}
                                    {c.attendance.total > 0 ? <Badge tone="info">{t('life.pr.attendance', { p: c.attendance.present, n: c.attendance.total })}</Badge> : null}
                                </div>
                                {c.marks.length > 0 ? (
                                    <ul className="mt-2 grid gap-1 text-[12px] text-ink-2 sm:grid-cols-2">
                                        {c.marks.map((m, i) => (
                                            <li key={i} className="flex flex-wrap gap-x-2 rounded-lg bg-surface-2 px-2.5 py-1.5">
                                                <span className="font-medium text-ink">{m.component}</span>
                                                <span className="tabular-nums">{Number(m.obtained)}/{Number(m.max)}</span>
                                                <span className="text-ink-3">{[m.by, m.at ? formatDate(m.at) : null].filter(Boolean).join(' · ')}</span>
                                            </li>
                                        ))}
                                    </ul>
                                ) : null}
                                {c.attempts.length > 0 ? (
                                    <p className="mt-1.5 text-[12px] text-ink-3">{c.attempts.map((a) => t('life.pr.attempt', { n: a.no, r: a.passed ? t('life.pass') : t('life.fail'), p: a.percent ?? '—' })).join(' · ')}</p>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            {data.dues ? (
                <Card flush>
                    <CardHeader className="border-b border-line px-5 py-3" title={t('life.pr.dues')} icon={<Wallet className="size-4" aria-hidden />}
                        description={data.dues.next ? t('life.pr.nextDue', { date: formatDate(data.dues.next) }) : t('life.pr.nothingDue')} />
                    {data.dues.rows.length === 0 ? <EmptyState icon={Wallet} title={t('life.noInvoices')} compact /> : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-[13px]">
                                <thead className="text-start text-[12px] text-ink-3">
                                    <tr className="border-b border-line">
                                        <th className="px-5 py-2 text-start font-medium">{t('life.pr.invoice')}</th>
                                        <th className="px-3 py-2 text-start font-medium">{t('life.pr.dueDate')}</th>
                                        <th className="px-3 py-2 text-end font-medium">{t('life.pr.total')}</th>
                                        <th className="px-3 py-2 text-end font-medium">{t('life.pr.paidCol')}</th>
                                        <th className="px-3 py-2 text-end font-medium">{t('life.pr.balance')}</th>
                                        <th className="px-5 py-2 text-start font-medium">{t('life.pr.state')}</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-line">
                                    {data.dues.rows.map((d) => (
                                        <tr key={d.id} data-testid="due-row">
                                            <td className="px-5 py-2"><span className="ltr-iso font-medium">{d.number ?? t('life.inv.scheduled')}</span><span className="block text-[12px] text-ink-3">{d.program}</span></td>
                                            <td className="px-3 py-2">{formatDate(d.due_date)}</td>
                                            <td className="px-3 py-2 text-end tabular-nums">{formatMoney(d.total)}</td>
                                            <td className="px-3 py-2 text-end tabular-nums">{formatMoney(d.paid)}</td>
                                            <td className={`px-3 py-2 text-end tabular-nums ${d.overdue ? 'font-semibold text-danger' : ''}`}>{formatMoney(d.balance)}</td>
                                            <td className="px-5 py-2">{d.held ? <Badge tone="warning">{t('life.inv.onHold')}</Badge> : <StatusPill status={d.overdue ? 'overdue' : d.status} label={t(d.overdue ? 'life.pr.overdue' : (`life.invst.${d.status}` as MessageKey))} />}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            ) : null}

            <LifecycleModal
                open={modal !== null}
                action={modal?.action ?? null}
                enrollment={modal ? { id: modal.enrolment.id, program: modal.enrolment.program, status: modal.enrolment.status } : null}
                onClose={() => setModal(null)}
                onDone={() => { setModal(null); router.reload(); load(); }}
            />
        </div>
    );
}
