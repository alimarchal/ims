import { useEffect, useState, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { ArrowLeftRight, Award, BadgeCheck, CalendarClock, GraduationCap, MessageSquare, NotebookPen, Printer, Upload, Wallet } from 'lucide-react';
import { Badge, Card, EmptyState, Select, Skeleton, StatusPill } from '@/components/ui';
import { DateInput } from '@/components/form';
import { api } from '@/lib/http';
import { formatDate, formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

export type TimelineType = 'lifecycle' | 'enrolment' | 'payment' | 'marks' | 'certificate' | 'message' | 'transfer' | 'document';

/** One row of GET /students/{uuid}/timeline (fields depend on `type`). */
export interface TimelineRow {
    type: TimelineType;
    event: string;
    at: string | null;
    date: string;
    by: string | null;
    branch?: string | null;
    program?: string | null;
    from?: string | null;
    to?: string | null;
    reason?: string | null;
    counts?: { runs: number; held: number; voided: number; released: number; refunds: number };
    return_on?: string | null;
    status?: string;
    course?: string;
    obtained?: string;
    max?: string;
    attempt?: number;
    percent?: string | null;
    grade?: string | null;
    passed?: boolean;
    serial?: string;
    number?: string;
    amount?: string;
    method?: string;
    channel?: string;
    template?: string | null;
    subject?: string | null;
    kind?: string;
    href?: string;
    enrollment_id?: string | null;
}

const ICONS: Record<TimelineType, typeof BadgeCheck> = {
    lifecycle: BadgeCheck, enrolment: GraduationCap, payment: Wallet, marks: NotebookPen, certificate: Award, message: MessageSquare, transfer: ArrowLeftRight, document: Upload,
};

interface Props {
    studentId: string;
    enrolments: { id: string; program: string | null }[];
    fees: boolean;
    pdfHref: string;
}

/** Every event of the student, newest first, filterable by kind, enrolment and dates; prints as an A4 report. */
export function StudentTimeline({ studentId, enrolments, fees, pdfHref }: Props) {
    const { t } = useT();
    const [type, setType] = useState<'' | TimelineType>('');
    const [enrolment, setEnrolment] = useState('');
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const [rows, setRows] = useState<TimelineRow[] | null>(null);

    useEffect(() => {
        const ctl = new AbortController();
        setRows(null);
        api.get<{ events: TimelineRow[] }>(`/students/${studentId}/timeline`, { types: type, enrollment: enrolment, from, to }, ctl.signal)
            .then((r) => setRows(r.events))
            .catch(() => { if (!ctl.signal.aborted) setRows([]); });
        return () => ctl.abort();
    }, [studentId, type, enrolment, from, to]);

    const types: TimelineType[] = ['lifecycle', 'enrolment', 'marks', 'certificate', 'transfer', 'document', ...(fees ? (['payment', 'message'] as TimelineType[]) : [])];
    const query = new URLSearchParams(Object.entries({ types: type, enrollment: enrolment, from, to }).filter(([, v]) => v !== '')).toString();

    return (
        <div className="flex flex-col gap-4">
            <Card className="flex flex-wrap items-end gap-3" data-testid="timeline-filters">
                <Select fieldClassName="min-w-40 flex-1" label={t('life.tl.kind')} value={type} onChange={(e) => setType(e.target.value as TimelineType | '')}
                    options={[{ value: '', label: t('life.tl.all') }, ...types.map((k) => ({ value: k, label: t(`life.tl.type.${k}` as MessageKey) }))]} />
                <Select fieldClassName="min-w-40 flex-1" label={t('life.tl.enrolment')} value={enrolment} onChange={(e) => setEnrolment(e.target.value)}
                    options={[{ value: '', label: t('life.tl.allEnrolments') }, ...enrolments.map((e) => ({ value: e.id, label: e.program ?? '—' }))]} />
                <DateInput fieldClassName="min-w-36 flex-1" label={t('life.tl.from')} value={from} onChange={setFrom} />
                <DateInput fieldClassName="min-w-36 flex-1" label={t('life.tl.to')} value={to} onChange={setTo} />
                <a href={`${pdfHref}${query ? `?${query}` : ''}`} target="_blank" rel="noopener" className="inline-flex h-11 items-center gap-2 rounded-[11px] bg-accent-soft px-4 text-[15px] font-medium text-accent hover:opacity-90 lg:h-10 lg:text-sm">
                    <Printer className="size-4" aria-hidden />{t('life.tl.print')}
                </a>
            </Card>
            <Card>
                {rows === null ? <div className="flex flex-col gap-3"><Skeleton className="h-10" /><Skeleton className="h-10" /><Skeleton className="h-10" /></div>
                    : rows.length === 0 ? <EmptyState icon={CalendarClock} title={t('life.tl.none')} compact /> : (
                        <ol className="relative flex flex-col gap-5 border-s border-line ps-6" data-testid="timeline">
                            {rows.map((r, i) => <Row key={i} r={r} />)}
                        </ol>
                    )}
            </Card>
        </div>
    );
}

function Row({ r }: { r: TimelineRow }) {
    const { t } = useT();
    const Icon = ICONS[r.type];
    const st = (code?: string | null) => (code ? <StatusPill status={code} label={t(`life.st.${code}` as MessageKey)} /> : null);
    let title: ReactNode = null;
    let detail: ReactNode = null;
    switch (r.type) {
        case 'lifecycle':
            // student-level rows mirror the student's overall status; enrolment rows name the course
            title = r.enrollment_id
                ? <>{t(`life.ev.${r.event}` as MessageKey)} {r.from ? <>{st(r.from)} →</> : null} {st(r.to)}</>
                : <>{t('life.tl.studentStatus', { event: t(`life.ev.${r.event}` as MessageKey) })} {r.from ? <>{st(r.from)} →</> : null} {st(r.to)}</>;
            detail = [r.program, r.reason, r.return_on ? t('life.tl.returnOn', { date: formatDate(r.return_on) }) : null,
                r.counts && r.counts.voided ? t('life.tl.voided', { n: r.counts.voided }) : null,
                r.counts && r.counts.held ? t('life.tl.held', { n: r.counts.held }) : null].filter(Boolean).join(' · ');
            break;
        case 'enrolment':
            title = <>{t('life.ev.enrolled')} <b>{r.program}</b></>;
            break;
        case 'marks':
            title = r.event === 'attempt'
                ? <>{t('life.tl.attempt', { n: r.attempt ?? 1, course: r.course ?? '' })} {r.passed ? <Badge tone="success">{t('life.pass')}</Badge> : <Badge tone="danger">{t('life.fail')}</Badge>}</>
                : <>{t('life.tl.marks', { course: r.course ?? '' })} <span className="tabular-nums text-ink-2">{Number(r.obtained)}/{Number(r.max)}</span></>;
            detail = r.program;
            break;
        case 'certificate':
            title = <>{t(r.event === 'revoked' ? 'life.tl.certRevoked' : 'life.tl.cert')} <span className="ltr-iso">{r.serial}</span></>;
            detail = [r.program, r.grade].filter(Boolean).join(' · ');
            break;
        case 'payment':
            title = <>{t(`life.tl.${r.event === 'refund' ? 'refund' : r.event === 'payment_void' ? 'paymentVoid' : 'payment'}` as MessageKey)} <b className="tabular-nums">{formatMoney(r.amount ?? 0)}</b> {r.href ? <Link href={r.href} className="ltr-iso text-accent hover:underline">{r.number}</Link> : <span className="ltr-iso">{r.number}</span>}</>;
            break;
        case 'message':
            title = <>{t('life.tl.message', { channel: r.channel ?? '' })} {st(r.status)}</>;
            detail = r.subject ?? r.template;
            break;
        case 'transfer':
            title = t('life.tl.transfer', { from: r.from ?? '', to: r.to ?? '' });
            detail = r.reason;
            break;
        default:
            title = t('life.tl.document', { kind: r.kind ?? '' });
    }
    return (
        <li className="relative" data-type={r.type}>
            <span className="absolute -start-[37px] top-0 grid size-7 place-items-center rounded-full bg-accent-soft text-accent ring-4 ring-surface"><Icon className="size-4" aria-hidden /></span>
            <p className="flex flex-wrap items-center gap-2 text-[14px] font-medium text-ink">{title}</p>
            {detail ? <p className="text-[13px] text-ink-2">{detail}</p> : null}
            <p className="text-[12px] text-ink-3">{formatDate(r.date)}{r.by ? ` · ${r.by}` : ''}{r.branch ? ` · ${r.branch}` : ''}</p>
        </li>
    );
}
