import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { ChevronDown, Info, Loader2 } from 'lucide-react';
import { Button, Checkbox, Input, Modal, RadioGroup, Select, Skeleton, StatusPill, Textarea, useDialog, useToast } from '@/components/ui';
import { DateInput } from '@/components/form';
import { ACTION_ICONS, type LifecycleAction } from '@/components/lifecycle/LifecycleModal';
import { RejoinSeatPicker, useRejoinSeat, type Blocked, type RejoinSeats } from '@/components/lifecycle/RejoinSeat';
import { cn } from '@/lib/cn';
import { formatDate, formatMoney, isoDate } from '@/lib/format';
import { api } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

/** Who to change: given students, or every student matching the list filters (the server finds them). */
export type StatusTarget = { ids: string[]; enrollmentId?: string } | { filters: Record<string, string>; total: number };

interface Row { id: string; name: string | null; admission_no: string | null; reason: string; message: string }
interface Info {
    total: number;
    student_ids: string[];
    choices: { action: LifecycleAction; n: number }[];
    student: {
        id: string; name: string; status: { code: string; en: string; ur: string } | null;
        enrolments: { id: string; program: string | null; branch: string | null; status: string; actions: LifecycleAction[] }[];
        others: { value: string; code: string; en: string; ur: string }[];
    } | null;
    result: { action: LifecycleAction; ready: string[]; skipped: Row[]; seats: number; held: number; released: number; cancelled: number; open: number; open_amount: string; credit: string;
        /** one student, one enrolment, re-join: the new dates, or why not, and the seats to choose from */
        rejoin?: { blocked: Blocked | null; seats: RejoinSeats | null; rebooked: { id: string; course: string | null; room: string | null; time: string | null; starts_on: string; ends_on: string }[] } | null;
    } | null;
}
interface Outcome { done: number; skipped: number; failed: number; rows: Row[]; /** not reached: stopped, or the connection failed */ left?: number }
type Choice = LifecycleAction | 'other' | '';

/** Students per request when many are changed: the bar moves about every 10 s, and colleagues get one bell line per request, not dozens. */
const CHUNK = 50;

/**
 * One small dialog to change the status of one or many students: pick what happened, date and reason, read one short summary, confirm.
 * It goes through the enrolments (seats, schedule, fees). Cancelling issued invoices and refunds stay in the profile's full dialog.
 */
export function StatusDialog({ target, onClose, onDone, onMore }: { target: StatusTarget | null; onClose: () => void; onDone: () => void; onMore?: () => void }) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const toast = useToast();
    const today = isoDate();
    const [info, setInfo] = useState<Info | null>(null);
    const [result, setResult] = useState<Info['result']>(null);
    const [loading, setLoading] = useState(false);
    const [choice, setChoice] = useState<Choice>('');
    const [picked, setPicked] = useState<string[]>([]);
    const [date, setDate] = useState(today);
    const [returnOn, setReturnOn] = useState('');
    const [reason, setReason] = useState('');
    const [other, setOther] = useState('');
    const [typed, setTyped] = useState('');
    const [busy, setBusy] = useState(false);
    const [outcome, setOutcome] = useState<Outcome | null>(null);
    const [progress, setProgress] = useState<{ done: number; total: number; stopping: boolean } | null>(null);
    const stop = useRef(false);
    const open = target !== null;
    const only = target && 'ids' in target ? target.enrollmentId : undefined;

    useEffect(() => {
        if (!target) return;
        setInfo(null); setResult(null); setChoice(''); setPicked([]); setDate(today); setReturnOn(''); setReason(''); setOther(''); setTyped(''); setOutcome(null); setProgress(null); setLoading(false);
        const ctl = new AbortController();
        api.post<Info>('/lifecycle/students/preview', 'ids' in target ? { student_ids: target.ids } : { all: true, filters: target.filters }, ctl.signal)
            .then(setInfo)
            .catch((e: unknown) => { if (!ctl.signal.aborted) { onClose(); void dialog.error(e); } });
        return () => ctl.abort();
        // a new target object = the dialog was opened again
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [target]);

    const one = info?.student ?? null;
    const action = choice === '' || choice === 'other' ? null : choice;
    const enrolments = useMemo(() => (one?.enrolments ?? []).filter((e) => only === undefined || e.id === only), [one, only]);
    const fitting = useMemo(() => (action ? enrolments.filter((e) => e.actions.includes(action)) : []), [enrolments, action]);
    const choices = (info?.choices ?? []).filter((c) => only === undefined || enrolments.some((e) => e.actions.includes(c.action)));
    const pickedKey = picked.join(',');
    const seat = useRejoinSeat(action === 'rejoin' ? pickedKey : '', result?.rejoin?.seats ?? null, result?.rejoin?.blocked ?? null);
    const seatKey = JSON.stringify(seat.sent ?? null);

    const choose = (c: Choice) => {
        setChoice(c);
        setResult(null);
        setLoading(false);
        setTyped('');
        setDate(today); // re-join looks ahead, everything else looks back: today fits both
        setPicked(c === 'other' || c === '' ? [] : enrolments.filter((e) => e.actions.includes(c)).map((e) => e.id));
    };

    useEffect(() => {
        if (!info || !action) return;
        if (fitting.length > 0 && picked.length === 0) { setResult(null); return; }
        const ctl = new AbortController();
        setLoading(true);
        api.post<Info>('/lifecycle/students/preview', { student_ids: info.student_ids, action, effective_on: date, enrollment_ids: picked.length ? picked : null, ...seat.sent }, ctl.signal)
            .then((r) => { setResult(r.result); setLoading(false); })
            .catch((e: unknown) => { if (!ctl.signal.aborted) { setResult(null); setLoading(false); void dialog.error(e); } });
        return () => ctl.abort();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [info, action, date, pickedKey, seatKey]);

    const many = one === null;
    const ready = result?.ready.length ?? 0;
    const typedOk = !(many && action === 'drop') || typed.trim() === String(ready);
    const canSave = reason.trim().length >= 3 && !busy && (choice === 'other' ? other !== '' : ready > 0 && !loading && typedOk && (action !== 'rejoin' || seat.ready));

    const submit = async () => {
        if (!info || !canSave) return;
        if (choice === 'other' && one) {
            router.post(`/students/${one.id}/status`, { status_id: other, reason: reason.trim() }, {
                preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false),
                // a refused rule comes back as a flash: the app shows it, the dialog stays closed either way
                onSuccess: onDone,
            });
            return;
        }
        if (!action || !result) return;
        if (action === 'drop' && !many) {
            const r = await dialog.confirm({ title: t('life.confirmDropTitle'), description: t('life.confirmDropBody'), danger: true, confirmLabel: t('life.action.drop') });
            if (!r.confirmed) return;
        }
        const body = { action, reason: reason.trim(), effective_on: date, return_on: action === 'freeze' && returnOn ? returnOn : null };
        setBusy(true);
        try {
            if (many) { await applyMany(result.ready, body); return; }
            const r = await api.post<Outcome>('/lifecycle/students/apply', { ...body, student_ids: result.ready, enrollment_ids: picked.length ? picked : null, ...seat.sent });
            if (r.rows.length > 0) setOutcome(r);
            else { toast.success(t('life.done')); onDone(); }
        } catch (e) {
            await dialog.error(e, t('life.failed'));
        } finally {
            setBusy(false);
        }
    };

    /** In small groups, so the person sees how far it is and can stop after the current group. What is saved stays saved. */
    const applyMany = async (ids: string[], body: Record<string, unknown>) => {
        const sum: Outcome = { done: 0, skipped: 0, failed: 0, rows: [], left: 0 };
        let at = 0;
        let failure: unknown = null;
        stop.current = false;
        setProgress({ done: 0, total: ids.length, stopping: false });
        while (at < ids.length && !stop.current) {
            const group = ids.slice(at, at + CHUNK);
            try {
                const r = await api.post<Outcome>('/lifecycle/students/apply', { ...body, student_ids: group, confirm_count: group.length });
                sum.done += r.done; sum.skipped += r.skipped; sum.failed += r.failed; sum.rows.push(...r.rows);
            } catch (e) { failure = e; break; }
            at += group.length;
            setProgress((p) => ({ done: at, total: ids.length, stopping: p?.stopping ?? false }));
        }
        sum.left = ids.length - at;
        setProgress(null);
        if (failure !== null) await dialog.error(failure, t('life.failed'));
        if (failure !== null && at === 0) return;
        if (sum.rows.length > 0 || sum.left > 0) setOutcome(sum);
        else { toast.success(t('life.quick.done', { n: sum.done })); onDone(); }
    };

    if (!open) return null;

    if (outcome) {
        return (
            <Modal open onClose={onDone} size="md" title={t('life.quick.outcome', { done: outcome.done, rest: outcome.skipped + outcome.failed })}
                footer={<Button variant="primary" onClick={onDone}>{t('common.close')}</Button>} data-testid="status-outcome">
                {outcome.left ? <p className="mb-2 text-[13.5px] text-warning" role="alert">{t('life.quick.left', { n: outcome.left })}</p> : null}
                {outcome.rows.length > 0 ? <Rows rows={outcome.rows} link /> : null}
            </Modal>
        );
    }

    const effects = result ? [
        result.seats > 0 ? t('life.quick.seats', { n: result.seats }) : null,
        result.held > 0 ? t('life.quick.held', { n: result.held }) : null,
        result.released > 0 ? t('life.quick.released', { n: result.released }) : null,
        result.cancelled > 0 ? t('life.quick.cancelled', { n: result.cancelled }) : null,
    ].filter(Boolean).join(' · ') : '';
    const waitingFor = 'ids' in target ? target.ids.length : target.total;
    const expelled = one?.others.find((o) => o.value === other)?.code === 'expelled';

    return (
        <Modal open onClose={busy ? () => undefined : onClose} size="md" title={t('students.status.change')} data-testid="status-dialog"
            description={one
                ? <span className="inline-flex flex-wrap items-center gap-2">{one.name}{one.status ? <StatusPill status={one.status.code} label={pick(one.status)} /> : null}</span>
                : info ? t('life.quick.students', { n: info.total }) : undefined}
            footer={progress ? (
                <Button disabled={progress.stopping} onClick={() => { stop.current = true; setProgress((p) => (p ? { ...p, stopping: true } : p)); }} data-testid="status-stop">{t(progress.stopping ? 'life.quick.stopping' : 'life.quick.stop')}</Button>
            ) : <>
                <Button onClick={onClose} disabled={busy}>{t('common.cancel')}</Button>
                <Button variant={action === 'drop' ? 'danger' : 'primary'} loading={busy} disabled={!canSave} onClick={() => void submit()} data-testid="status-confirm">
                    {action ? (many ? t('life.quick.confirm', { action: t(`life.quick.name.${action}` as MessageKey), n: ready }) : t(`life.quick.name.${action}` as MessageKey)) : t('common.save')}
                </Button>
            </>}>
            {progress ? (
                <div className="flex flex-col gap-3 py-2" role="status" data-testid="status-progress">
                    <p className="flex items-center gap-2.5 text-[15px] font-medium text-ink tabular-nums"><Loader2 className="size-5 shrink-0 animate-spin text-accent" aria-hidden />{t('life.quick.progress', { done: progress.done, n: progress.total })}</p>
                    <div className="h-2 overflow-hidden rounded-full bg-active" role="progressbar" aria-valuemin={0} aria-valuemax={progress.total} aria-valuenow={progress.done} aria-label={t('students.status.change')}>
                        <div className="h-full rounded-full bg-accent-solid transition-[width] duration-300" style={{ width: `${Math.max(3, (progress.done / progress.total) * 100)}%` }} />
                    </div>
                    <p className="text-[13px] text-ink-3">{t('life.quick.progressHint')}</p>
                </div>
            ) : !info ? (waitingFor > 1 ? <Checking n={waitingFor} onCancel={onClose} /> : <div className="flex flex-col gap-2.5"><Skeleton className="h-16" /><Skeleton className="h-16" /></div>) : (
                <div className="flex flex-col gap-4">
                    {choices.length > 0 ? (
                        <RadioGroup label={t('life.quick.what')} variant="cards" columns={2} value={choice} onChange={(v) => choose(v as Choice)}
                            options={choices.map((c) => {
                                const Icon = ACTION_ICONS[c.action];
                                return { value: c.action, label: t(`life.quick.name.${c.action}` as MessageKey), description: t(`life.quick.${c.action}` as MessageKey), icon: <Icon className="size-4" aria-hidden /> };
                            })} />
                    ) : <p className="text-[14px] text-ink-2">{t(one?.others.length ? 'life.quick.noneButOther' : 'life.quick.none')}</p>}

                    {one && only === undefined && one.others.length > 0 && choice !== 'other' ? (
                        <Button size="sm" variant="ghost" className="self-start" onClick={() => choose('other')} data-testid="status-other">{t('life.quick.other')}</Button>
                    ) : null}
                    {choice === 'other' && one ? (
                        <div className="flex flex-col gap-2">
                            <Select label={t('students.status.new')} value={other} required placeholder={t('students.choose')} onChange={(e) => setOther(e.target.value)}
                                options={one.others.map((o) => ({ value: o.value, label: pick(o) }))} />
                            {expelled && one.enrolments.length > 0 ? <p className="text-[13px] text-warning">{t('life.quick.expelHint')}</p> : null}
                        </div>
                    ) : null}

                    {action && only === undefined && fitting.length > 1 ? (
                        <fieldset className="flex flex-col gap-1">
                            <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('life.quick.which')}</legend>
                            {fitting.map((e) => (
                                <Checkbox key={e.id} label={[e.program ?? '—', t(`life.st.${e.status}` as MessageKey)].join(' · ')} checked={picked.includes(e.id)}
                                    onChange={(ev) => setPicked((c) => (ev.target.checked ? [...c, e.id] : c.filter((x) => x !== e.id)))} />
                            ))}
                        </fieldset>
                    ) : null}

                    {action && (many || fitting.length > 0) ? (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <DateInput label={t(action === 'rejoin' ? 'life.returnDate' : 'life.date')} value={date} onChange={(v) => setDate(v || today)} required
                                min={action === 'rejoin' ? today : undefined} max={action === 'rejoin' ? undefined : today} />
                            {action === 'freeze' ? <DateInput label={t('life.expectedReturn')} labelAside={t('common.optional')} value={returnOn} onChange={setReturnOn} min={date} /> : null}
                        </div>
                    ) : null}
                    {choice !== '' ? (
                        <Textarea label={t('life.reason')} value={reason} rows={2} maxLength={255} required onChange={(e) => setReason(e.target.value)}
                            placeholder={action ? t(`life.reasonHint.${action}` as MessageKey) : undefined} />
                    ) : null}

                    {action === 'rejoin' && one ? <RejoinSeatPicker choice={seat} /> : null}
                    {action && loading && many ? <Checking n={info.total} onCancel={() => { choose(''); setLoading(false); }} /> : null}
                    {action && loading && !many && !result ? <Skeleton className="h-14" /> : null}
                    {action && result && !(many && loading) && (many || seat.ready) ? (
                        <div className={cn('flex flex-col gap-1.5 rounded-[12px] bg-surface-2 px-3.5 py-3 text-[13.5px]', loading && 'opacity-60')} aria-live="polite" data-testid="status-summary">
                            {many ? (
                                <p className="font-semibold text-ink">{t(`life.quick.will.${action}` as MessageKey, { n: ready, total: info.total })}{result.skipped.length > 0 ? ` ${t('life.quick.skipped', { n: result.skipped.length })}` : ''}</p>
                            ) : result.skipped[0] ? <p className="font-medium text-danger" role="alert">{result.skipped[0].message}</p> : null}
                            {ready > 0 && result.rejoin?.rebooked.map((r) => (
                                <p key={r.id} className="flex flex-wrap justify-between gap-x-3 text-ink-2"><span className="font-medium text-ink">{r.course ?? '—'}<span className="font-normal text-ink-3">{[r.room, r.time].filter(Boolean).map((x) => ` · ${x}`).join('')}</span></span><span className="tabular-nums">{formatDate(r.starts_on)} – {formatDate(r.ends_on)}</span></p>
                            ))}
                            {ready > 0 && (effects || !many) ? <p className="text-ink-2">{effects || t('life.quick.statusOnly')}</p> : null}
                            {ready > 0 && (result.open > 0 || Number(result.credit) > 0) && (action === 'drop' || action === 'complete') ? (
                                <p className="flex flex-wrap items-center gap-x-2 text-ink-2">
                                    <Info className="size-3.5 shrink-0" aria-hidden />
                                    {result.open > 0 ? <span>{t('life.quick.openStays', { n: result.open, amount: formatMoney(result.open_amount) })}</span> : null}
                                    {Number(result.credit) > 0 ? <span>{t('life.quick.credit', { amount: formatMoney(result.credit) })}</span> : null}
                                    {one ? <button type="button" className="font-medium text-accent hover:underline" onClick={() => { onClose(); if (onMore) onMore(); else router.visit(`/students/${one.id}?tab=progress`); }}>{t('life.quick.more')}</button> : null}
                                </p>
                            ) : null}
                            {many && result.skipped.length > 0 ? (
                                <details className="group">
                                    <summary className="flex min-h-8 cursor-pointer list-none items-center gap-1 font-medium text-accent">{t('life.quick.whySkipped')}<ChevronDown className="size-3.5 transition group-open:rotate-180" aria-hidden /></summary>
                                    <Rows rows={result.skipped} link />
                                </details>
                            ) : null}
                        </div>
                    ) : null}
                    {many && action === 'drop' && ready > 0 ? (
                        <Input label={t('life.quick.typeCount', { n: ready })} value={typed} inputMode="numeric" autoComplete="off" dir="ltr" onChange={(e) => setTyped(e.target.value)} hint={t('life.confirmDropBody')} />
                    ) : null}
                </div>
            )}
        </Modal>
    );
}

/** Visible while the server looks at many students; the request is dropped on cancel (nothing is written by a check). */
function Checking({ n, onCancel }: { n: number; onCancel: () => void }) {
    const { t } = useT();
    return (
        <div className="flex flex-wrap items-center gap-3 rounded-[12px] bg-surface-2 px-3.5 py-3" role="status" data-testid="status-checking">
            <Loader2 className="size-5 shrink-0 animate-spin text-accent" aria-hidden />
            <span className="min-w-0 flex-1 text-[14px] font-medium text-ink">{t('life.quick.checking', { n })}</span>
            <Button size="sm" variant="ghost" onClick={onCancel}>{t('life.quick.cancelCheck')}</Button>
        </div>
    );
}

function Rows({ rows, link = false }: { rows: Row[]; link?: boolean }) {
    const { t } = useT();
    return (
        <ul className="max-h-56 divide-y divide-line overflow-y-auto">
            {rows.map((r) => (
                <li key={r.id} className="py-2 text-[13px]"><span className="font-medium text-ink">{r.name ?? '—'}</span> <span className="ltr-iso text-ink-3">{r.admission_no}</span><span className="block text-ink-2">{r.message}</span>
                    {link && r.name !== null ? <Link href={`/students/${r.id}?tab=progress`} className="inline-flex min-h-8 items-center font-medium text-accent hover:underline">{t('life.quick.openProfile')}</Link> : null}</li>
            ))}
        </ul>
    );
}
