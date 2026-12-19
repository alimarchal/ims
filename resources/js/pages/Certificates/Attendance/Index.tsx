import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Check, CheckCheck, CircleSlash, Clock, UserMinus, Users } from 'lucide-react';
import { Button, Card, EmptyState, Select, useDialog, useToast } from '@/components/ui';
import { DateInput } from '@/components/form';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { api, HttpError } from '@/lib/http';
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
        router.get('/attendance', { date: props.date, room: props.room_id, slot: props.slot_id, ...patch }, { preserveState: true, replace: true, only: ['runs', 'date', 'room_id', 'slot_id'] });
    };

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
        <AppLayout title={t('cert.att.title')} subtitle={t('cert.att.subtitle')} narrow>
            <div className="flex flex-col gap-4">
                <Card className="grid gap-3 sm:grid-cols-3">
                    <DateInput label={t('cert.att.date')} value={props.date ?? ''} max={props.today} onChange={(v) => v && go({ date: v })} />
                    <Select label={t('cert.att.room')} value={props.room_id ?? ''} options={(props.rooms ?? []).map((r) => ({ value: r.id, label: r.name }))} onChange={(e) => go({ room: e.target.value })} />
                    <Select
                        label={t('cert.att.slot')}
                        value={props.slot_id ?? ''}
                        options={(props.slots ?? []).map((s) => ({ value: s.id, label: `${s.label} (${s.starts}-${s.ends})${s.id === props.now_slot_id && props.date === props.today ? ' *' : ''}` }))}
                        onChange={(e) => go({ slot: e.target.value })}
                    />
                </Card>

                {runs.length === 0 ? (
                    <Card><EmptyState icon={Users} title={t('cert.att.empty')} description={t('cert.att.emptyHint')} /></Card>
                ) : (
                    <>
                        <div className="flex flex-wrap items-center gap-2">
                            <p className="text-[13px] text-ink-3" aria-live="polite">
                                {t('cert.att.summary', { p: counts.present, a: counts.absent, l: counts.leave + counts.late, n: counts.none })}
                            </p>
                            <div className="flex-1" />
                            <Button variant="tinted" icon={<CheckCheck className="size-4" aria-hidden />} loading={busy} disabled={counts.none === 0} onClick={() => void markAll()}>
                                {t('cert.att.allPresent')}
                            </Button>
                        </div>
                        <ul className="flex flex-col gap-2">
                            {runs.map((r) => {
                                const s = statusOf(r);
                                return (
                                    <li key={r.id} className="rounded-2xl bg-surface p-3 shadow-[var(--shadow-xs)] sm:flex sm:items-center sm:gap-3">
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium text-ink">{r.student}</p>
                                            <p className="truncate text-[12px] text-ink-3"><span className="ltr-iso">{r.admission_no}</span> · {r.course}</p>
                                        </div>
                                        <div className="mt-2 grid grid-cols-4 gap-1.5 sm:mt-0 sm:w-80" role="group" aria-label={r.student}>
                                            {BUTTONS.map(({ status, icon: Icon, on }) => (
                                                <button
                                                    key={status}
                                                    type="button"
                                                    aria-pressed={s === status}
                                                    onClick={() => void mark(r, status)}
                                                    className={cn(
                                                        'flex h-11 flex-col items-center justify-center gap-0.5 rounded-xl text-[11px] font-medium transition active:scale-95',
                                                        s === status ? on : 'bg-active text-ink-2 hover:bg-hover',
                                                    )}
                                                >
                                                    <Icon className="size-4" aria-hidden />
                                                    <span>{t(`cert.att.${status}` as 'cert.att.present')}</span>
                                                </button>
                                            ))}
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
