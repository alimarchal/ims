import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Lock, LockOpen } from 'lucide-react';
import { DateInput, MoneyInput } from '@/components/form';
import { Badge, Button, Card, EmptyState, Modal, StatusPill, Textarea, useDialog } from '@/components/ui';
import { Money, SimpleTable, Totals } from '@/components/billing/parts';
import { PrintMenu } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Day {
    date: string;
    methods: { method: string; label: string; count: number; received: string; refunded: string; net: string }[];
    cashiers: { user: string; count: number; total: string }[];
    payments: { id: string; number: string; student: string | null; admission_no: string | null; method: string; method_label: string; amount: string; status: string; reference: string | null; cashier: string | null; time: string | null }[];
    refunds: { id: string; number: string; receipt: string | null; method: string; amount: string; status: string; reason: string; by: string | null }[];
    totals: { received: string; refunded: string; net: string; expected_cash: string; receipts: number; voided: number };
    closing: { counted_cash: string; expected_cash: string; difference: string; note: string | null; closed_by: string | null; closed_at: string | null } | null;
    reopened: { counted_cash: string; closed_by: string | null; by: string | null; at: string | null; reason: string }[];
    last_closed: string | null;
}
interface Props { date: string; today: string; branch_ready: boolean; day: Day | null; can: { close: boolean; reopen: boolean } }

export default function CashBook({ date, today, branch_ready, day, can }: Props) {
    const { t } = useT();
    const [closeOpen, setCloseOpen] = useState(false);
    const dialog = useDialog();
    const go = (d: string) => router.get('/cashbook', { date: d }, { preserveScroll: true, preserveState: true });

    if (!branch_ready || !day) {
        return <AppLayout title={t('billing.cashbook')}><EmptyState title={t('billing.branchRequired')} description={t('billing.branchRequiredHint')} /></AppLayout>;
    }
    const reopen = async () => {
        const r = await dialog.confirm({ title: t('billing.cashbook.reopenTitle', { date: formatDate(date) }), description: t('billing.cashbook.reopenHint'), confirmLabel: t('billing.cashbook.reopen'), danger: true, reason: { label: t('billing.reason'), required: true, minLength: 3 } });
        if (r.confirmed) router.post('/cashbook/reopen', { date, reason: r.reason }, { preserveScroll: true });
    };
    const actions = (
        <div className="flex flex-wrap items-end gap-2">
            <DateInput label={t('billing.col.date')} hideLabel value={date} max={today} onChange={(v) => v && go(v)} fieldClassName="w-44" />
            <PrintMenu url={`/cashbook/pdf?date=${date}`} title={t('billing.cashbook')} />
            {can.close && !day.closing ? <Button variant="primary" icon={<Lock className="size-4" aria-hidden />} onClick={() => setCloseOpen(true)}>{t('billing.cashbook.close')}</Button> : null}
            {can.reopen && day.closing ? <Button variant="secondary" icon={<LockOpen className="size-4" aria-hidden />} onClick={() => void reopen()}>{t('billing.cashbook.reopen')}</Button> : null}
        </div>
    );

    return (
        <AppLayout title={t('billing.cashbook')} subtitle={formatDate(date)} actions={actions}>
            <div className="flex flex-col gap-4">
                {day.closing ? (
                    <div className="flex flex-wrap items-center gap-3 rounded-[14px] bg-surface-2 px-4 py-3 text-[14px]">
                        <Badge tone="success" icon={<Lock className="size-3" aria-hidden />}>{t('billing.cashbook.closed')}</Badge>
                        <span>{t('billing.cashbook.counted')}: <Money value={day.closing.counted_cash} strong /></span>
                        <span>{t('billing.cashbook.difference')}: <Money value={day.closing.difference} danger={Number(day.closing.difference) !== 0} /></span>
                        <span className="text-ink-3">{day.closing.closed_by}{day.closing.note ? ` · ${day.closing.note}` : ''}</span>
                    </div>
                ) : day.last_closed ? <p className="text-[13px] text-ink-3">{t('billing.cashbook.lastClosed', { date: formatDate(day.last_closed) })}</p> : null}
                {day.reopened.length > 0 ? (
                    <ul className="flex flex-col gap-1 rounded-[14px] bg-warning-soft px-4 py-3 text-[13.5px]">
                        {day.reopened.map((r) => (
                            <li key={r.at}>{t('billing.cashbook.reopened', { by: r.by ?? '—', at: r.at ? formatDate(r.at, true) : '' })}: {r.reason} <span className="text-ink-3">· {t('billing.cashbook.counted')}: <Money value={r.counted_cash} /> ({r.closed_by})</span></li>
                        ))}
                    </ul>
                ) : null}
                <Totals items={[
                    { label: t('billing.cashbook.received'), value: <Money value={day.totals.received} /> },
                    { label: t('billing.refunds'), value: <Money value={day.totals.refunded} />, tone: 'muted' },
                    { label: t('billing.cashbook.net'), value: <Money value={day.totals.net} /> },
                    { label: t('billing.cashbook.expectedCash'), value: <Money value={day.totals.expected_cash} />, tone: 'success' },
                ]} />
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <h2 className="mb-2 text-[15px] font-semibold">{t('billing.cashbook.byMethod')}</h2>
                        <SimpleTable className="[&_table]:min-w-0" head={<tr><th>{t('billing.method')}</th><th className="!text-end">#</th><th className="!text-end">{t('billing.cashbook.received')}</th><th className="!text-end">{t('billing.refunds')}</th><th className="!text-end">{t('billing.cashbook.net')}</th></tr>}>
                            {day.methods.map((m) => (
                                <tr key={m.method}><td>{m.label}</td><td className="text-end tabular-nums">{m.count}</td><td className="text-end"><Money value={m.received} /></td><td className="text-end"><Money value={m.refunded} /></td><td className="text-end"><Money value={m.net} strong /></td></tr>
                            ))}
                        </SimpleTable>
                    </Card>
                    <Card>
                        <h2 className="mb-2 text-[15px] font-semibold">{t('billing.cashbook.byCashier')}</h2>
                        {day.cashiers.length === 0 ? <p className="text-[13.5px] text-ink-3">{t('billing.cashbook.none')}</p> : (
                            <SimpleTable className="[&_table]:min-w-0" head={<tr><th>{t('billing.cashier')}</th><th className="!text-end">#</th><th className="!text-end">{t('billing.total')}</th></tr>}>
                                {day.cashiers.map((c) => <tr key={c.user}><td>{c.user}</td><td className="text-end tabular-nums">{c.count}</td><td className="text-end"><Money value={c.total} strong /></td></tr>)}
                            </SimpleTable>
                        )}
                    </Card>
                </div>
                <Card>
                    <h2 className="mb-2 text-[15px] font-semibold">{t('billing.receipts')} <span className="text-[13px] font-normal text-ink-3">({day.totals.receipts}{day.totals.voided ? ` · ${t('billing.cashbook.voided', { n: day.totals.voided })}` : ''})</span></h2>
                    {day.payments.length === 0 ? <p className="text-[13.5px] text-ink-3">{t('billing.cashbook.none')}</p> : (
                        <SimpleTable head={<tr><th>{t('billing.col.number')}</th><th>{t('billing.col.time')}</th><th>{t('billing.student')}</th><th>{t('billing.method')}</th><th>{t('billing.cashier')}</th><th>{t('billing.col.status')}</th><th className="!text-end">{t('billing.col.amount')}</th></tr>}>
                            {day.payments.map((p) => (
                                <tr key={p.id} className={p.status === 'void' ? 'opacity-50' : undefined}>
                                    <td><Link href={`/payments/${p.id}`} className="ltr-iso font-medium text-accent hover:underline">{p.number}</Link></td>
                                    <td className="tabular-nums">{p.time}</td>
                                    <td>{p.student}<span className="ltr-iso block text-[12px] text-ink-3">{p.admission_no}</span></td>
                                    <td>{p.method_label}{p.reference ? <span className="block text-[12px] text-ink-3">{p.reference}</span> : null}</td>
                                    <td>{p.cashier}</td>
                                    <td><StatusPill status={p.status} /></td>
                                    <td className="text-end"><Money value={p.amount} /></td>
                                </tr>
                            ))}
                        </SimpleTable>
                    )}
                </Card>
                {day.refunds.length > 0 ? (
                    <Card>
                        <h2 className="mb-2 text-[15px] font-semibold">{t('billing.refunds')}</h2>
                        <SimpleTable head={<tr><th>{t('billing.col.number')}</th><th>{t('billing.receipt')}</th><th>{t('billing.reason')}</th><th className="!text-end">{t('billing.col.amount')}</th></tr>}>
                            {day.refunds.map((r) => <tr key={r.id} className={r.status === 'void' ? 'opacity-50' : undefined}><td className="ltr-iso">{r.number}</td><td className="ltr-iso">{r.receipt}</td><td>{r.reason}{r.status === 'void' ? ` (${t('billing.refund.cancelled')})` : ''}<span className="block text-[12px] text-ink-3">{r.by}</span></td><td className="text-end"><Money value={r.amount} /></td></tr>)}
                        </SimpleTable>
                    </Card>
                ) : null}
            </div>
            {can.close && !day.closing && closeOpen ? <CloseModal open onClose={() => setCloseOpen(false)} date={date} expected={day.totals.expected_cash} /> : null}
        </AppLayout>
    );
}

function CloseModal({ open, onClose, date, expected }: { open: boolean; onClose: () => void; date: string; expected: string }) {
    const { t } = useT();
    const [counted, setCounted] = useState(String(Number(expected)));
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const diff = Number(counted || 0) - Number(expected);
    const submit = () => {
        setBusy(true);
        router.post('/cashbook/close', { date, counted_cash: counted || '0', note: note || null }, { preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    return (
        <Modal open={open} onClose={onClose} title={t('billing.cashbook.closeTitle', { date: formatDate(date) })} description={t('billing.cashbook.closeHint')} size="sm"
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={diff !== 0 && note.trim().length < 3} onClick={submit}>{t('billing.cashbook.close')}</Button></>}>
            <div className="flex flex-col gap-3">
                <div className="flex justify-between rounded-[12px] bg-surface-2 px-3 py-2 text-[14px]"><span>{t('billing.cashbook.expectedCash')}</span><Money value={expected} strong /></div>
                <MoneyInput label={t('billing.cashbook.counted')} value={counted} onChange={setCounted} error={errors.counted_cash} />
                <div className="flex justify-between px-1 text-[14px]"><span>{t('billing.cashbook.difference')}</span><Money value={diff} danger={diff !== 0} strong /></div>
                <Textarea label={t('billing.cashbook.note')} hint={diff !== 0 ? t('billing.cashbook.noteNeeded') : undefined} rows={2} value={note} maxLength={255} onChange={(e) => setNote(e.target.value)} error={errors.note} />
            </div>
        </Modal>
    );
}
