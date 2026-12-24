import { useEffect, useMemo, useState } from 'react';
import { AlertTriangle, ArrowRight, CalendarClock, CheckCircle2, Lock, PauseCircle, PlayCircle, Undo2, XCircle } from 'lucide-react';
import { Badge, Button, Checkbox, Modal, Select, StatusPill, Textarea, useDialog, useToast } from '@/components/ui';
import { DateInput, MoneyInput } from '@/components/form';
import { RejoinSeatPicker, useRejoinSeat, type RejoinSeats } from '@/components/lifecycle/RejoinSeat';
import { api, HttpError } from '@/lib/http';
import { formatDate, formatMoney, isoDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

export type LifecycleAction = 'freeze' | 'inactive' | 'rejoin' | 'drop' | 'complete';

interface InvoiceRow {
    id: string;
    number: string | null;
    status: string;
    held: boolean;
    issue_date: string;
    due_date: string;
    total: string;
    paid: string;
    balance: string;
    kind: 'course' | 'opening' | 'closing';
    default: 'keep' | 'hold' | 'release' | 'void';
    forced: boolean;
    options: string[];
}

interface Preview {
    action: LifecycleAction;
    from: string;
    to: string;
    effective_on: string;
    items: { id: string; course: string | null; room: string | null; slot: string | null; teacher: string | null; starts_on: string; ends_on: string; status: string; new_status: string | null }[];
    seats_released: number;
    invoices: InvoiceRow[];
    credit: string;
    credit_after_default: string;
    can: { void: boolean; refund: boolean };
    blocked: { reason: string; message: string } | null;
    rebooked: { id: string; course: string | null; room: string | null; time: string | null; starts_on: string; ends_on: string }[];
    /** re-join: rooms x hours to choose another seat */
    seats?: RejoinSeats | null;
}

export const ACTION_ICONS: Record<LifecycleAction, typeof PauseCircle> = { freeze: PauseCircle, inactive: Undo2, rejoin: PlayCircle, drop: XCircle, complete: CheckCircle2 };

interface Props {
    open: boolean;
    onClose: () => void;
    onDone: () => void;
    action: LifecycleAction | null;
    enrollment: { id: string; program: string | null; status: string } | null;
}

/**
 * Freeze / mark inactive / re-join / drop / complete one enrolment. Step 1: date + reason; the server preview shows the course
 * runs, seats, every invoice (held, voided, released, kept) and the credit; the user may tick optional cancellations and a refund.
 * Confirm posts once (the button locks; the server re-checks the status, so a double submit is refused).
 */
export function LifecycleModal({ open, onClose, onDone, action, enrollment }: Props) {
    const { t } = useT();
    const toast = useToast();
    const dialog = useDialog();
    const today = isoDate();
    const [date, setDate] = useState(today);
    const [returnOn, setReturnOn] = useState('');
    const [reason, setReason] = useState('');
    const [preview, setPreview] = useState<Preview | null>(null);
    const [loading, setLoading] = useState(false);
    const [busy, setBusy] = useState(false);
    const [voids, setVoids] = useState<Set<string>>(new Set());
    const [refund, setRefund] = useState('');
    const [method, setMethod] = useState('cash');
    const [error, setError] = useState<string | null>(null);

    const seat = useRejoinSeat(open && action === 'rejoin' ? (enrollment?.id ?? '') : '', preview?.seats ?? null, preview?.blocked ?? null);
    const seatKey = JSON.stringify(seat.sent ?? null);

    useEffect(() => {
        if (!open) return;
        setDate(today);
        setReturnOn('');
        setReason('');
        setRefund('');
        setPreview(null);
        setError(null);
    }, [open, action, enrollment?.id, today]);

    useEffect(() => {
        if (!open || !action || !enrollment) return;
        const ctl = new AbortController();
        setLoading(true);
        setError(null);
        api.post<Preview>(`/lifecycle/enrollments/${enrollment.id}/preview`, { action, effective_on: date, ...seat.sent }, ctl.signal)
            .then((p) => {
                setPreview(p);
                setVoids(new Set(p.invoices.filter((i) => !i.forced && i.default === 'void').map((i) => i.id)));
            })
            .catch((e: unknown) => { if (!(e instanceof DOMException)) setError(e instanceof HttpError ? e.message : t('common.error')); })
            .finally(() => { if (!ctl.signal.aborted) setLoading(false); });
        return () => ctl.abort();
        // seatKey stands for seat.sent
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, action, enrollment, date, seatKey, t]);

    const projectedCredit = useMemo(() => {
        if (!preview) return 0;
        const released = preview.invoices.filter((i) => (i.forced ? i.default === 'void' : voids.has(i.id))).reduce((s, i) => s + Number(i.paid), 0);
        return Number(preview.credit) + released;
    }, [preview, voids]);

    if (!action || !enrollment) return null;
    // settled rows that nothing touches are summarised, the rest is listed
    const relevant = preview ? preview.invoices.filter((i) => !(i.forced && i.default === 'keep')) : [];
    const untouched = preview ? preview.invoices.length - relevant.length : 0;
    const Icon = ACTION_ICONS[action];
    const danger = action === 'drop';
    const canSave = reason.trim().length >= 3 && preview !== null && !preview.blocked && !loading && seat.ready;

    const submit = async () => {
        if (!preview) return;
        if (danger) {
            const r = await dialog.confirm({ title: t('life.confirmDropTitle'), description: t('life.confirmDropBody'), danger: true, confirmLabel: t('life.action.drop') });
            if (!r.confirmed) return;
        }
        setBusy(true);
        try {
            const res = await api.post<{ message: string }>(`/lifecycle/enrollments/${enrollment.id}/${action}`, {
                effective_on: date,
                return_on: action === 'freeze' && returnOn ? returnOn : null,
                reason: reason.trim(),
                expected_status: enrollment.status,
                void_invoice_ids: [...voids],
                refund_amount: preview.can.refund && Number(refund) > 0 ? refund : null,
                refund_method: method,
                ...seat.sent,
            });
            toast.success(res.message);
            onDone();
        } catch (e) {
            await dialog.alert({ title: t('life.failed'), message: e instanceof HttpError ? e.message : t('common.error'), tone: 'danger', code: e instanceof HttpError ? e.reason : null });
        } finally {
            setBusy(false);
        }
    };

    const treatment = (i: InvoiceRow): { label: string; tone: 'neutral' | 'warning' | 'danger' | 'success' | 'info' } => {
        const effective = i.forced ? i.default : voids.has(i.id) ? 'void' : 'keep';
        const map = { keep: 'neutral', hold: 'warning', release: 'success', void: 'danger' } as const;
        return { label: t(`life.inv.${effective}` as MessageKey), tone: map[effective] };
    };

    return (
        <Modal
            open={open}
            onClose={busy ? () => undefined : onClose}
            size="lg"
            icon={<span className={`grid size-11 place-items-center rounded-full ${danger ? 'bg-danger-soft text-danger' : 'bg-accent-soft text-accent'}`}><Icon className="size-6" aria-hidden /></span>}
            title={t(`life.title.${action}` as MessageKey, { program: enrollment.program ?? '' })}
            description={t(`life.help.${action}` as MessageKey)}
            data-testid="lifecycle-modal"
            footer={
                <>
                    <Button onClick={onClose} disabled={busy}>{t('common.cancel')}</Button>
                    <Button variant={danger ? 'danger' : 'primary'} loading={busy} disabled={!canSave || busy} onClick={() => void submit()} data-testid="lifecycle-confirm">
                        {t(`life.action.${action}` as MessageKey)}
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                <div className="grid gap-3 sm:grid-cols-2">
                    <DateInput label={t(action === 'rejoin' ? 'life.returnDate' : 'life.date')} value={date} onChange={setDate} min={action === 'rejoin' ? today : undefined} max={action === 'rejoin' ? undefined : today} required />
                    {action === 'freeze' ? <DateInput label={t('life.expectedReturn')} labelAside={t('common.optional')} value={returnOn} onChange={setReturnOn} min={date} /> : null}
                </div>
                <Textarea label={t('life.reason')} value={reason} rows={2} maxLength={255} placeholder={t(`life.reasonHint.${action}` as MessageKey)} onChange={(e) => setReason(e.target.value)} required data-autofocus />

                {error ? <p className="rounded-xl bg-danger-soft px-3 py-2 text-[13px] text-danger">{error}</p> : null}
                {loading && !preview ? <p className="text-[13px] text-ink-3">{t('life.previewLoading')}</p> : null}

                {preview ? (
                    <>
                        {preview.blocked && seat.ready ? (
                            <div className="flex gap-2 rounded-xl bg-danger-soft px-3 py-2.5 text-[13px] text-danger" role="alert">
                                <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden />
                                <span>{preview.blocked.message}</span>
                            </div>
                        ) : null}
                        {action === 'rejoin' ? <RejoinSeatPicker choice={seat} /> : null}

                        <section aria-label={t('life.runs')}>
                            <h3 className="mb-1.5 flex items-center gap-2 text-[13px] font-semibold text-ink-2">
                                <CalendarClock className="size-4" aria-hidden />{t('life.runs')}
                                {preview.seats_released > 0 ? <Badge tone="info">{t('life.seatsReleased', { n: preview.seats_released })}</Badge> : null}
                            </h3>
                            <ul className="divide-y divide-line rounded-xl border border-line">
                                {preview.items.filter((i) => i.new_status !== null).map((i) => {
                                    const moved = preview.rebooked.find((r) => r.id === i.id);
                                    return (
                                        <li key={i.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-[13px]">
                                            <span className="min-w-0 flex-1 font-medium text-ink">{i.course ?? '—'}<span className="block text-[12px] font-normal text-ink-3">{[moved?.time ?? i.slot, moved?.room ?? i.room, i.teacher].filter(Boolean).join(' · ')}</span></span>
                                            <span className="text-ink-3">{moved ? <>{formatDate(i.starts_on)} <ArrowRight className="inline size-3 rtl:rotate-180" aria-hidden /> <b className="text-ink">{formatDate(moved.starts_on)} – {formatDate(moved.ends_on)}</b></> : `${formatDate(i.starts_on)} – ${formatDate(i.ends_on)}`}</span>
                                            <StatusPill status={i.status} label={t(`life.item.${i.status}` as MessageKey)} />
                                            {i.new_status ? <><ArrowRight className="size-3.5 text-ink-3 rtl:rotate-180" aria-hidden /><StatusPill status={i.new_status} label={t(`life.item.${i.new_status}` as MessageKey)} /></> : null}
                                        </li>
                                    );
                                })}
                                {preview.items.every((i) => i.new_status === null) ? <li className="px-3 py-2 text-[13px] text-ink-3">{t('life.runsNone')}</li> : null}
                            </ul>
                            {preview.items.some((i) => i.new_status === null) ? (
                                <p className="mt-1 text-[12px] text-ink-3">{t('life.runsUnchanged', { n: preview.items.filter((i) => i.new_status === null).length })}</p>
                            ) : null}
                        </section>

                        <section aria-label={t('life.invoices')}>
                            <h3 className="mb-1.5 text-[13px] font-semibold text-ink-2">{t('life.invoices')}</h3>
                            {relevant.length === 0 ? <p className="text-[13px] text-ink-3">{t('life.noInvoices')}</p> : (
                                <ul className="divide-y divide-line rounded-xl border border-line">
                                    {relevant.map((i) => {
                                        const tr = treatment(i);
                                        return (
                                            <li key={i.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-[13px]" data-testid="lifecycle-invoice">
                                                <span className="min-w-0 flex-1">
                                                    <span className="ltr-iso font-medium text-ink">{i.number ?? t('life.inv.scheduled')}</span>
                                                    <span className="block text-[12px] text-ink-3">{t(`life.kind.${i.kind}` as MessageKey)} · {t('life.due', { date: formatDate(i.due_date) })}{i.held ? ` · ${t('life.inv.onHold')}` : ''}</span>
                                                </span>
                                                <span className="text-end tabular-nums">{formatMoney(i.total)}<span className="block text-[12px] text-ink-3">{t('life.paid', { amount: formatMoney(i.paid) })}</span></span>
                                                {i.forced ? (
                                                    <Badge tone={tr.tone} icon={<Lock className="size-3" aria-hidden />}>{tr.label}</Badge>
                                                ) : (
                                                    <Checkbox
                                                        label={t('life.inv.cancelThis')}
                                                        checked={voids.has(i.id)}
                                                        onChange={(e) => setVoids((s) => { const n = new Set(s); if (e.target.checked) n.add(i.id); else n.delete(i.id); return n; })}
                                                    />
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                            {untouched > 0 ? <p className="mt-1 text-[12px] text-ink-3">{t('life.invUnchanged', { n: untouched })}</p> : null}
                            <p className="mt-1.5 text-[12px] text-ink-3">{t('life.invHint')}</p>
                        </section>

                        {preview.can.refund ? (
                            <section className="grid gap-3 rounded-xl bg-surface-2 p-3 sm:grid-cols-[1fr_1fr]" aria-label={t('life.refund')}>
                                <p className="text-[13px] text-ink-2 sm:col-span-2">{t('life.creditAfter', { amount: formatMoney(projectedCredit) })}</p>
                                <MoneyInput label={t('life.refund')} labelAside={t('common.optional')} value={refund} onChange={setRefund} />
                                <Select label={t('life.refundMethod')} value={method} onChange={(e) => setMethod(e.target.value)}
                                    options={['cash', 'bank', 'cheque', 'jazzcash', 'easypaisa'].map((m) => ({ value: m, label: t(`life.method.${m}` as MessageKey) }))} />
                            </section>
                        ) : projectedCredit > 0 ? <p className="text-[13px] text-ink-2">{t('life.creditAfter', { amount: formatMoney(projectedCredit) })}</p> : null}
                    </>
                ) : null}
            </div>
        </Modal>
    );
}
