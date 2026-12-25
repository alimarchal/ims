import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { CalendarOff, Check, CheckCheck, CircleSlash, Clock, Search, SearchX, UserMinus, Users } from 'lucide-react';
import { Button, Card, EmptyState, Input, Select, useDialog, useToast } from '@/components/ui';
import { DateInput } from '@/components/form';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { api, HttpError } from '@/lib/http';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

type Status = 'present' | 'absent' | 'late' | 'leave';

interface Run {
    id: string;
    student: string;
    admission_no: string;
    course: string;
    status: Status | null;
}

interface Props {
    needs_branch: boolean;
    date?: string;
    today?: string;
    /** weekly off day or holiday */
    closed?: boolean;
    room_id?: string | null;
    slot_id?: string | null;
    now_slot_id?: string | null;
    rooms?: { id: string; name: string }[];
    slots?: { id: string; label: string; starts: string; ends: string }[];
    runs?: Run[];
}

const BUTTONS: { status: Status; icon: typeof Check; on: string }[] = [
    { status: 'present', icon: Check, on: 'bg-success-solid text-white' },
    { status: 'absent', icon: CircleSlash, on: 'bg-danger-solid text-white' },
    { status: 'leave', icon: UserMinus, on: 'bg-warning-solid text-white' },
    { status: 'late', icon: Clock, on: 'bg-info-solid text-white' },
];

export default function AttendanceIndex(props: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const toast = useToast();
    const [local, setLocal] = useState<Record<string, Status>>({});
    const [busy, setBusy] = useState(false);
    const [q, setQ] = useState('');
    const [only, setOnly] = useState<Status | 'none' | ''>('');

    const runs = props.runs ?? [];
    const statusOf = (r: Run): Status | null => local[r.id] ?? r.status;
    const counts = useMemo(() => {
        const c = { present: 0, absent: 0, leave: 0, late: 0, none: 0 };
        runs.forEach((r) => {
            const s = local[r.id] ?? r.status;
            if (s) c[s] += 1;
            else c.none += 1;
        });
        return c;
    }, [runs, local]);

    if (props.needs_branch) {
        return (
            <AppLayout title={t('cert.att.title')}>
                <Card><EmptyState icon={Users} title={t('cert.att.pickBranch')} description={t('cert.att.pickBranchHint')} /></Card>
            </AppLayout>
        );
    }

    const go = (patch: Record<string, string | null | undefined>) => {
        setLocal({});
        router.get('/attendance', { date: props.date, room: props.room_id, slot: props.slot_id, ...patch }, { preserveState: true, replace: true, only: ['runs', 'date', 'closed', 'room_id', 'slot_id'] });
    };

    const needle = q.trim().toLocaleLowerCase();
    const visible = runs.filter((r) => (only === '' || (statusOf(r) ?? 'none') === only) && (needle === '' || `${r.student} ${r.admission_no} ${r.course}`.toLocaleLowerCase().includes(needle)));
    const chips: { key: typeof only; label: string; n: number }[] = [
        { key: '', label: t('cert.att.all'), n: runs.length },
        ...BUTTONS.map(({ status }) => ({ key: status, label: t(`cert.att.${status}` as 'cert.att.present'), n: counts[status] })),
        { key: 'none', label: t('cert.att.unmarked'), n: counts.none },
    ];
    const marks = (r: Run) => (
        <div className="grid grid-cols-4 gap-1.5 md:w-80 md:ms-auto" role="group" aria-label={r.student}>
            {BUTTONS.map(({ status, icon: Icon, on }) => (
                <button
                    key={status}
                    type="button"
                    aria-pressed={statusOf(r) === status}
                    onClick={() => void mark(r, status)}
                    className={cn(
                        'flex h-11 flex-col items-center justify-center gap-0.5 rounded-xl text-[11px] font-medium transition active:scale-95',
                        statusOf(r) === status ? on : 'bg-active text-ink-2 hover:bg-hover',
                    )}
                >
                    <Icon className="size-4" aria-hidden />
                    <span>{t(`cert.att.${status}` as 'cert.att.present')}</span>
                </button>
            ))}
        </div>
    );

    const mark = async (r: Run, status: Status) => {
        const before = statusOf(r);
        setLocal((l) => ({ ...l, [r.id]: status }));
        try {
            await api.post('/attendance/mark', { item: r.id, date: props.date, status });
        } catch (e) {
            setLocal((l) => {
                const { [r.id]: _x, ...rest } = l;
                return before ? { ...rest, [r.id]: before } : rest;
            });
            if (e instanceof HttpError && e.isRule) await dialog.rule({ reason: e.reason ?? '', message: e.message });
            else await dialog.error(e);
        }
    };

    const markAll = async () => {
        setBusy(true);
        try {
            const res = await api.post<{ marked: number; ids: string[]; status: Status }>('/attendance/mark-all', { room: props.room_id, slot: props.slot_id, date: props.date, status: 'present' });
            setLocal((l) => ({ ...l, ...Object.fromEntries(res.ids.map((id) => [id, res.status])) }));
            toast.success(t('cert.att.markedAll', { n: res.marked }));
        } catch (e) {
            if (e instanceof HttpError && e.isRule) await dialog.rule({ reason: e.reason ?? '', message: e.message });
            else await dialog.error(e);
        } finally {
            setBusy(false);
        }
    };

    return (
        <AppLayout title={t('cert.att.title')} subtitle={t('cert.att.subtitle')}
            actions={<PagePrint title={t('cert.att.title')} disabled={visible.length === 0}
                period={[formatDate(props.date ?? ''), props.rooms?.find((r) => r.id === props.room_id)?.name, props.slots?.find((s) => s.id === props.slot_id)?.label].filter(Boolean).join(' · ')}
                sections={() => [section(visible, [
                    { header: t('cert.att.student'), text: (r) => r.student }, { header: t('cert.att.admissionNo'), text: (r) => r.admission_no }, { header: t('cert.att.course'), text: (r) => r.course },
                    { header: t('cert.att.status'), text: (r) => { const s = statusOf(r); return s ? t(`cert.att.${s}`) : ''; } },
                ])]} />}>
            <Card flush className="overflow-hidden">
                <div className="flex flex-col gap-4 px-4 pt-4 pb-3 sm:px-6">
                    <div className="grid items-end gap-3 sm:grid-cols-3 xl:grid-cols-[12rem_16rem_18rem_minmax(0,1fr)]">
                        <DateInput label={t('cert.att.date')} value={props.date ?? ''} max={props.today} onChange={(v) => v && go({ date: v })} />
                        <Select label={t('cert.att.room')} value={props.room_id ?? ''} options={(props.rooms ?? []).map((r) => ({ value: r.id, label: r.name }))} onChange={(e) => go({ room: e.target.value })} />
                        <Select
                            label={t('cert.att.slot')}
                            value={props.slot_id ?? ''}
                            options={(props.slots ?? []).map((s) => ({ value: s.id, label: `${s.label} (${s.starts}-${s.ends})${s.id === props.now_slot_id && props.date === props.today ? ' *' : ''}` }))}
                            onChange={(e) => go({ slot: e.target.value })}
                        />
                        <Input fieldClassName="sm:col-span-full xl:col-span-1" type="search" label={t('cert.att.search')} value={q} onChange={(e) => setQ(e.target.value)} leading={<Search className="size-4" aria-hidden />} autoComplete="off" />
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {chips.map((c) => (
                            <button key={c.key || 'all'} type="button" aria-pressed={only === c.key} onClick={() => setOnly(c.key)}
                                className={cn('inline-flex h-9 items-center gap-1.5 rounded-full px-3 text-[13px] font-medium transition lg:h-8', only === c.key ? 'bg-accent-soft text-accent' : 'bg-active text-ink-2 hover:bg-hover')}>
                                {c.label}<span className="ltr-iso font-semibold">{c.n}</span>
                            </button>
                        ))}
                        <p className="sr-only" aria-live="polite">{t('cert.att.summary', { p: counts.present, a: counts.absent, l: counts.leave + counts.late, n: counts.none })}</p>
                        <div className="flex-1" />
                        <Button variant="tinted" icon={<CheckCheck className="size-4" aria-hidden />} loading={busy} disabled={counts.none === 0} onClick={() => void markAll()}>
                            {t('cert.att.allPresent')}
                        </Button>
                    </div>
                </div>

                <div className="border-t border-line">
                    {props.closed ? (
                        <EmptyState icon={CalendarOff} title={t('cert.att.closed', { date: formatDate(props.date ?? '') })} description={t('cert.att.closedHint')} />
                    ) : runs.length === 0 ? (
                        <EmptyState icon={Users} title={t('cert.att.empty')} description={t('cert.att.emptyHint')} />
                    ) : visible.length === 0 ? (
                        <EmptyState icon={SearchX} title={t('cert.att.noMatch')} />
                    ) : (
                        <>
                            <div className="hidden grid-cols-[3rem_minmax(0,1.4fr)_10rem_minmax(0,1fr)_20rem] gap-4 px-6 py-2 text-[12px] font-semibold text-ink-3 md:grid">
                                <span>#</span><span>{t('cert.att.student')}</span><span>{t('cert.att.admissionNo')}</span><span>{t('cert.att.course')}</span><span className="text-end">{t('cert.att.status')}</span>
                            </div>
                            <ul className="divide-y divide-line">
                                {visible.map((r, i) => (
                                    <li key={r.id} className="px-4 py-3 md:grid md:grid-cols-[3rem_minmax(0,1.4fr)_10rem_minmax(0,1fr)_20rem] md:items-center md:gap-4 md:px-6 md:py-2">
                                        <span className="ltr-iso hidden text-[13px] text-ink-3 md:block">{i + 1}</span>
                                        <span className="block truncate font-medium text-ink">{r.student}</span>
                                        <span className="ltr-iso block text-[12px] text-ink-3 md:text-sm md:text-ink-2">{r.admission_no}</span>
                                        <span className="block truncate text-[12px] text-ink-3 md:text-sm md:text-ink-2">{r.course}</span>
                                        <div className="mt-2 md:mt-0">{marks(r)}</div>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </div>
            </Card>
        </AppLayout>
    );
}
