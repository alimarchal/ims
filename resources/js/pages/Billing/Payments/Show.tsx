import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Ban, Download, FileText, Paperclip, Undo2 } from 'lucide-react';
import { MoneyInput } from '@/components/form';
import { Button, Card, DescriptionList, Modal, Select, StatusPill, Textarea, useDialog } from '@/components/ui';
import { AttachmentField, uploadAttachment } from '@/components/billing/Attachment';
import { DateText, InvoiceStatus, Money, SimpleTable, type Option, type StudentRef } from '@/components/billing/parts';
import { PrintMenu } from '@/components/print';
import { SendMenu } from '@/components/documents/SendMenu';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Payment {
    id: string; number: string; student: StudentRef; received_on: string; method: string; method_label: string; amount: string; reference: string | null; status: string;
    cashier: string | null; created_at: string | null; void_reason: string | null; voided_by: string | null; unallocated: string;
    allocations: { invoice_id: string; number: string | null; due_date: string | null; status: string | null; amount: string }[];
    attachments: { id: string; name: string; mime: string; size: number; at: string | null; by: string | null; url: string }[];
    refunds: { id: string; number: string; date: string; method_label: string; amount: string; reason: string; status: string; by: string | null; void_reason: string | null; voided_by: string | null; can_void: boolean }[];
}
interface Props { payment: Payment; methods: Option[]; can: { attach: boolean; void: boolean; refund: boolean } }

export default function PaymentShow({ payment: p, methods, can }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const [refund, setRefund] = useState(false);
    const [attach, setAttach] = useState(false);

    const voidIt = async () => {
        const r = await dialog.confirm({ title: t('billing.receipt.voidTitle', { number: p.number }), description: p.method === 'transfer' ? t('billing.receipt.voidMovedHint') : t('billing.receipt.voidHint'), confirmLabel: t('billing.void'), danger: true, reason: { label: t('billing.reason'), required: true, minLength: 3 } });
        if (r.confirmed) router.post(`/payments/${p.id}/void`, { reason: r.reason }, { preserveScroll: true });
    };

    const voidRefund = async (r: Payment['refunds'][number]) => {
        const a = await dialog.confirm({ title: t('billing.refund.cancelTitle', { number: r.number }), description: t('billing.refund.cancelHint', { amount: Number(r.amount).toLocaleString() }), confirmLabel: t('billing.refund.cancel'), danger: true, reason: { label: t('billing.reason'), required: true, minLength: 3 } });
        if (a.confirmed) router.post(`/payments/${p.id}/refunds/${r.id}/void`, { reason: a.reason }, { preserveScroll: true });
    };

    const actions = (
        <div className="flex flex-wrap gap-2">
            <PrintMenu url={`/payments/${p.id}/pdf`} title={p.number} variant="primary" />
            <SendMenu type="receipt" id={p.id} />
            {can.refund ? <Button variant="secondary" icon={<Undo2 className="size-4" aria-hidden />} onClick={() => setRefund(true)}>{t('billing.refund')}</Button> : null}
            {can.void ? <Button variant="danger-ghost" icon={<Ban className="size-4" aria-hidden />} onClick={() => void voidIt()}>{t('billing.void')}</Button> : null}
        </div>
    );

    return (
        <AppLayout title={p.number} subtitle={`${p.student.name} · ${p.student.admission_no}`} backHref="/payments" actions={actions}>
            <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="flex min-w-0 flex-col gap-4">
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
                        { label: t('billing.method'), value: `${p.method_label}${p.reference ? ` · ${p.reference}` : ''}` },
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
                        <SimpleTable head={<tr><th>{t('billing.col.number')}</th><th>{t('billing.col.date')}</th><th>{t('billing.method')}</th><th>{t('billing.reason')}</th><th>{t('billing.col.status')}</th><th className="!text-end">{t('billing.col.amount')}</th><th /></tr>}>
                            {p.refunds.map((r) => (
                                <tr key={r.id} className={r.status === 'void' ? 'opacity-60' : undefined}>
                                    <td className="ltr-iso">{r.number}</td>
                                    <td><DateText value={r.date} /></td>
                                    <td>{r.method_label}</td>
                                    <td>{r.reason}<span className="block text-[12px] text-ink-3">{r.by}</span>{r.void_reason ? <span className="block text-[12px] text-danger">{t('billing.refund.cancelled')}: {r.void_reason} · {r.voided_by}</span> : null}</td>
                                    <td><StatusPill status={r.status} /></td>
                                    <td className="text-end"><Money value={r.amount} /></td>
                                    <td className="text-end">{r.can_void ? <Button size="sm" variant="danger-ghost" onClick={() => void voidRefund(r)}>{t('billing.refund.cancel')}</Button> : null}</td>
                                </tr>
                            ))}
                        </SimpleTable>
                    </Card>
                ) : null}
                </div>
                <Card className="flex h-fit flex-col gap-3" data-testid="attachments">
                    <h2 className="text-[15px] font-semibold">{t('billing.attachments')}</h2>
                    {p.attachments.length === 0 ? <p className="text-[13.5px] text-ink-3">{t('billing.attach.none')}</p> : (
                        <ul className="flex flex-col gap-3">
                            {p.attachments.map((a) => (
                                <li key={a.id} className="flex flex-col gap-2">
                                    {a.mime.startsWith('image/') ? (
                                        <a href={a.url} target="_blank" rel="noopener" className="overflow-hidden rounded-[12px] bg-surface-2"><img src={a.url} alt={a.name} loading="lazy" className="max-h-56 w-full object-contain" /></a>
                                    ) : null}
                                    <div className="flex items-center gap-2 text-[13px]">
                                        <FileText className="size-4 shrink-0 text-ink-3" aria-hidden />
                                        <a href={a.url} target="_blank" rel="noopener" className="min-w-0 flex-1 truncate font-medium text-accent hover:underline">{a.name}</a>
                                        <a href={`${a.url}?download=1`} aria-label={t('billing.attach.download', { name: a.name })} className="grid size-9 shrink-0 place-items-center rounded-full text-ink-2 hover:bg-hover"><Download className="size-4" aria-hidden /></a>
                                    </div>
                                    <p className="text-[12px] text-ink-3">{a.by ?? ''}{a.at ? ` · ${formatDate(a.at, true)}` : ''}</p>
                                </li>
                            ))}
                        </ul>
                    )}
                    {can.attach ? <Button variant="secondary" icon={<Paperclip className="size-4" aria-hidden />} onClick={() => setAttach(true)}>{t('billing.attach.add')}</Button> : null}
                </Card>
            </div>
            {can.attach ? <AttachModal open={attach} onClose={() => setAttach(false)} id={p.id} /> : null}
            {can.refund && refund ? <RefundModal open onClose={() => setRefund(false)} payment={p} methods={methods} /> : null}
        </AppLayout>
    );
}

function AttachModal({ open, onClose, id }: { open: boolean; onClose: () => void; id: string }) {
    const { t } = useT();
    const dialog = useDialog();
    const [file, setFile] = useState<File | null>(null);
    const [busy, setBusy] = useState(false);
    const save = async () => {
        if (!file) return;
        setBusy(true);
        try {
            await uploadAttachment(id, file);
            setFile(null);
            onClose();
            router.reload({ only: ['payment'] });
        } catch (e) {
            await dialog.error(e);
        } finally {
            setBusy(false);
        }
    };
    return (
        <Modal open={open} onClose={onClose} title={t('billing.attach.add')} size="sm"
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={!file} onClick={() => void save()}>{t('common.save')}</Button></>}>
            <AttachmentField file={file} onChange={setFile} />
        </Modal>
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
