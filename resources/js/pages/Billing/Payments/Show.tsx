import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Ban, Undo2 } from 'lucide-react';
import { MoneyInput } from '@/components/form';
import { Button, Card, DescriptionList, Modal, Select, StatusPill, Textarea, useDialog } from '@/components/ui';
import { DateText, InvoiceStatus, Money, PrintMenu, SimpleTable, type Option, type StudentRef } from '@/components/billing/parts';
import { SendMenu } from '@/components/documents/SendMenu';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Payment {
    id: string; number: string; student: StudentRef; received_on: string; method: string; amount: string; reference: string | null; status: string;
    cashier: string | null; created_at: string | null; void_reason: string | null; voided_by: string | null; unallocated: string;
    allocations: { invoice_id: string; number: string | null; due_date: string | null; status: string | null; amount: string }[];
    refunds: { id: string; number: string; date: string; method: string; amount: string; reason: string; status: string; by: string | null }[];
}
interface Props { payment: Payment; methods: Option[]; can: { void: boolean; refund: boolean } }

export default function PaymentShow({ payment: p, methods, can }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const [refund, setRefund] = useState(false);
    const label = (m: string) => methods.find((x) => x.value === m)?.label ?? m;

    const voidIt = async () => {
        const r = await dialog.confirm({ title: t('billing.receipt.voidTitle', { number: p.number }), description: t('billing.receipt.voidHint'), confirmLabel: t('billing.void'), danger: true, reason: { label: t('billing.reason'), required: true, minLength: 3 } });
        if (r.confirmed) router.post(`/payments/${p.id}/void`, { reason: r.reason }, { preserveScroll: true });
    };

    const actions = (
        <div className="flex flex-wrap gap-2">
            <PrintMenu url={`/payments/${p.id}/pdf`} title={p.number} thermal variant="primary" />
            <SendMenu type="receipt" id={p.id} />
            {can.refund ? <Button variant="secondary" icon={<Undo2 className="size-4" aria-hidden />} onClick={() => setRefund(true)}>{t('billing.refund')}</Button> : null}
            {can.void ? <Button variant="danger-ghost" icon={<Ban className="size-4" aria-hidden />} onClick={() => void voidIt()}>{t('billing.void')}</Button> : null}
        </div>
    );

    return (
        <AppLayout title={p.number} subtitle={`${p.student.name} · ${p.student.admission_no}`} backHref="/payments" actions={actions}>
            <div className="flex flex-col gap-4">
                {p.status === 'void' ? (
                    <div className="rounded-[14px] bg-danger-soft px-4 py-3 text-[14px]">
                        <p className="font-semibold text-danger">{t('billing.receipt.voided')}</p>
                        <p>{p.void_reason} <span className="text-ink-3">· {p.voided_by}</span></p>
                    </div>
                ) : null}
                <Card>
                    <DescriptionList columns={3} items={[
                        { label: t('billing.student'), value: <Link href={`/billing/students/${p.student.id}/statement`} className="font-medium hover:underline">{p.student.name}</Link> },
                        { label: t('billing.col.amount'), value: <Money value={p.amount} strong /> },
                        { label: t('billing.col.status'), value: <StatusPill status={p.status} /> },
                        { label: t('billing.col.date'), value: <DateText value={p.received_on} /> },
                        { label: t('billing.method'), value: `${label(p.method)}${p.reference ? ` · ${p.reference}` : ''}` },
                        { label: t('billing.cashier'), value: `${p.cashier ?? '—'}${p.created_at ? ` · ${formatDate(p.created_at, true)}` : ''}` },
                        { label: t('billing.credit'), value: <Money value={p.unallocated} /> },
                    ]} />
                </Card>
                <Card>
                    <h2 className="mb-2 text-[15px] font-semibold">{t('billing.receipt.appliedTo')}</h2>
                    {p.allocations.length === 0 ? <p className="text-[13.5px] text-ink-3">{t('billing.receipt.noAllocations')}</p> : (
                        <SimpleTable head={<tr><th>{t('billing.invoice')}</th><th>{t('billing.col.due')}</th><th>{t('billing.col.status')}</th><th className="!text-end">{t('billing.col.amount')}</th></tr>}>
                            {p.allocations.map((a) => (
                                <tr key={a.invoice_id}>
                                    <td><Link href={`/invoices/${a.invoice_id}`} className="ltr-iso font-medium text-accent hover:underline">{a.number ?? t('billing.invoice.unissued')}</Link></td>
                                    <td><DateText value={a.due_date} /></td>
                                    <td><InvoiceStatus status={a.status ?? ''} /></td>
                                    <td className="text-end"><Money value={a.amount} /></td>
                                </tr>
                            ))}
                        </SimpleTable>
                    )}
                </Card>
                {p.refunds.length > 0 ? (
                    <Card>
                        <h2 className="mb-2 text-[15px] font-semibold">{t('billing.refunds')}</h2>
                        <SimpleTable head={<tr><th>{t('billing.col.number')}</th><th>{t('billing.col.date')}</th><th>{t('billing.method')}</th><th>{t('billing.reason')}</th><th className="!text-end">{t('billing.col.amount')}</th></tr>}>
                            {p.refunds.map((r) => (
                                <tr key={r.id}>
                                    <td className="ltr-iso">{r.number}</td>
                                    <td><DateText value={r.date} /></td>
                                    <td>{label(r.method)}</td>
                                    <td>{r.reason}<span className="block text-[12px] text-ink-3">{r.by}</span></td>
                                    <td className="text-end"><Money value={r.amount} /></td>
                                </tr>
                            ))}
                        </SimpleTable>
                    </Card>
                ) : null}
            </div>
            {can.refund ? <RefundModal open={refund} onClose={() => setRefund(false)} payment={p} methods={methods} /> : null}
        </AppLayout>
    );
}

function RefundModal({ open, onClose, payment, methods }: { open: boolean; onClose: () => void; payment: Payment; methods: Option[] }) {
    const { t } = useT();
    const [amount, setAmount] = useState(String(Number(payment.unallocated)));
    const [method, setMethod] = useState('cash');
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const submit = () => {
        setBusy(true);
        router.post(`/payments/${payment.id}/refund`, { amount, method, reason }, { preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    return (
        <Modal open={open} onClose={onClose} title={t('billing.refund')} description={t('billing.refund.hint', { amount: Number(payment.unallocated).toLocaleString() })} size="sm"
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="danger" loading={busy} disabled={reason.trim().length < 3 || Number(amount) <= 0} onClick={submit}>{t('billing.refund.do')}</Button></>}>
            <div className="flex flex-col gap-3">
                <MoneyInput label={t('billing.amount')} value={amount} onChange={setAmount} error={errors.amount} />
                <Select label={t('billing.method')} value={method} onChange={(e) => setMethod(e.target.value)} options={methods} error={errors.method} />
                <Textarea label={t('billing.reason')} rows={3} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} error={errors.reason} required />
            </div>
        </Modal>
    );
}
