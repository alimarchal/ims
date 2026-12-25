import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Ban, CalendarClock, HandCoins, HeartHandshake, MoreHorizontal, Pencil, Plus, Send, Trash2 } from 'lucide-react';
import { DateInput, MoneyInput } from '@/components/form';
import { Button, Card, DescriptionList, IconButton, Input, LinkButton, MenuItem, Modal, Popover, Select, Textarea, useDialog } from '@/components/ui';
import { DateText, InvoiceStatus, Money, SimpleTable, type Option, type StudentRef } from '@/components/billing/parts';
import { PrintMenu } from '@/components/print';
import { discountText } from '@/components/billing/plan';
import { SendMenu } from '@/components/documents/SendMenu';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Line { id: string; fee_type_id: string; fee_type: string | null; kind: string | null; description: string; qty: number; unit_amount: string; discount_amount: string; amount: string; discount: { manual: boolean; name: string | null; type: string; value: string } | null }
interface Invoice {
    id: string; number: string | null; status: string; student: StudentRef; issue_date: string; due_date: string; total: string; paid: string; balance: string; overdue: boolean;
    subtotal: string; discount_total: string; fine_total: string; program: string | null; enrollment_id: string | null;
    void_reason: string | null; voided_by: string | null; voided_at: string | null; created_by: string | null;
    lines: Line[]; payments: { id: string; number: string | null; date: string | null; method: string | null; status: string | null; amount: string }[];
}
interface Props { invoice: Invoice; fee_types: Option[]; can: { edit: boolean; issue: boolean; void: boolean; collect: boolean; due_date: boolean; waive: string } }

export default function InvoiceShow({ invoice: i, fee_types, can }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const [edit, setEdit] = useState(false);
    const [fix, setFix] = useState<'due' | 'waive' | null>(null);

    const issue = async () => {
        const r = await dialog.confirm({ title: t('billing.invoice.issueNow'), description: t('billing.invoice.issueHint'), confirmLabel: t('billing.invoice.issue') });
        if (r.confirmed) router.post(`/invoices/${i.id}/issue`, {}, { preserveScroll: true });
    };
    const voidIt = async () => {
        const r = await dialog.confirm({
            title: t('billing.invoice.voidTitle'), description: Number(i.paid) > 0 ? t('billing.invoice.voidPaid') : t('billing.invoice.voidHint'),
            confirmLabel: t('billing.void'), danger: true, reason: { label: t('billing.reason'), required: true, minLength: 3 },
        });
        if (r.confirmed) router.post(`/invoices/${i.id}/void`, { reason: r.reason }, { preserveScroll: true });
    };

    const actions = (
        <div className="flex flex-wrap gap-2">
            {can.collect && Number(i.balance) > 0 ? <LinkButton href={`/payments/collect?student=${i.student.id}`} variant="primary" icon={<HandCoins className="size-4" aria-hidden />}>{t('billing.collect')}</LinkButton> : null}
            <PrintMenu url={`/invoices/${i.id}/pdf`} title={i.number ?? t('billing.invoice')} />
            {i.number ? <SendMenu type="invoice" id={i.id} /> : null}
            {can.edit ? <Button variant="secondary" icon={<Pencil className="size-4" aria-hidden />} onClick={() => setEdit(true)}>{t('common.edit')}</Button> : null}
            {can.issue ? <Button variant="tinted" icon={<Send className="size-4" aria-hidden />} onClick={() => void issue()}>{t('billing.invoice.issue')}</Button> : null}
            {can.due_date ? (
                <Popover label={t('billing.more')} role="menu" align="end" trigger={(p) => <Button {...p} variant="secondary" icon={<MoreHorizontal className="size-4" aria-hidden />}>{t('billing.more')}</Button>}>
                    {({ close }) => (
                        <>
                            <MenuItem icon={<CalendarClock className="size-4" aria-hidden />} onClick={() => { close(); setFix('due'); }}>{t('billing.due.change')}</MenuItem>
                            {Number(can.waive) > 0 ? <MenuItem icon={<HeartHandshake className="size-4" aria-hidden />} onClick={() => { close(); setFix('waive'); }}>{t('billing.waive')}</MenuItem> : null}
                        </>
                    )}
                </Popover>
            ) : null}
            {can.void ? <Button variant="danger-ghost" icon={<Ban className="size-4" aria-hidden />} onClick={() => void voidIt()}>{t('billing.void')}</Button> : null}
        </div>
    );

    return (
        <AppLayout title={i.number ?? t('billing.invoice.unissued')} subtitle={`${i.student.name} · ${i.student.admission_no}`} backHref="/invoices" actions={actions}>
            <div className="flex flex-col gap-4">
                {i.status === 'void' ? (
                    <div className="rounded-[14px] bg-danger-soft px-4 py-3 text-[14px]">
                        <p className="font-semibold text-danger">{t('billing.invoice.voided')}</p>
                        <p>{i.void_reason} <span className="text-ink-3">· {i.voided_by} · {i.voided_at ? formatDate(i.voided_at, true) : ''}</span></p>
                    </div>
                ) : null}
                <Card>
                    <DescriptionList columns={3} items={[
                        { label: t('billing.student'), value: <Link href={`/billing/students/${i.student.id}/statement`} className="font-medium hover:underline">{i.student.name}</Link> },
                        { label: t('billing.col.status'), value: <InvoiceStatus status={i.status} overdue={i.overdue} /> },
                        { label: t('billing.col.program'), value: i.enrollment_id ? <Link href={`/enrollments/${i.enrollment_id}`} className="hover:underline">{i.program}</Link> : '—' },
                        { label: t('billing.col.issued'), value: <DateText value={i.issue_date} /> },
                        { label: t('billing.col.due'), value: <DateText value={i.due_date} /> },
                        { label: t('billing.createdBy'), value: i.created_by ?? t('billing.system') },
                    ]} />
                </Card>
                <Card>
                    <SimpleTable
                        head={<tr><th>{t('billing.col.for')}</th><th className="!text-end">{t('billing.col.qty')}</th><th className="!text-end">{t('billing.col.rate')}</th><th className="!text-end">{t('billing.col.discount')}</th><th className="!text-end">{t('billing.col.amount')}</th></tr>}
                        foot={<>
                            <tr><td colSpan={4} className="text-end">{t('billing.total')}</td><td className="text-end"><Money value={i.total} /></td></tr>
                            <tr><td colSpan={4} className="text-end font-normal text-ink-2">{t('billing.paid')}</td><td className="text-end"><Money value={i.paid} /></td></tr>
                            <tr><td colSpan={4} className="text-end">{t('billing.balance')}</td><td className="text-end"><Money value={i.balance} danger={i.overdue} /></td></tr>
                        </>}
                    >
                        {i.lines.map((l) => (
                            <tr key={l.id}>
                                <td>{l.description}{l.fee_type && l.fee_type !== l.description ? <span className="block text-[12px] text-ink-3">{l.fee_type}</span> : null}</td>
                                <td className="text-end tabular-nums">{l.qty}</td>
                                <td className="text-end"><Money value={l.unit_amount} /></td>
                                <td className="text-end">{l.discount_amount !== '0.00' ? <><Money value={l.discount_amount} className="text-success" />{l.discount ? <span className="block text-[12px] text-ink-3">{discountText(t, { ...l.discount, scope: null })}</span> : null}</> : '—'}</td>
                                <td className="text-end"><Money value={l.amount} strong /></td>
                            </tr>
                        ))}
                    </SimpleTable>
                </Card>
                {i.payments.length > 0 ? (
                    <Card>
                        <h2 className="mb-2 text-[15px] font-semibold">{t('billing.receipts')}</h2>
                        <SimpleTable head={<tr><th>{t('billing.col.number')}</th><th>{t('billing.col.date')}</th><th>{t('billing.method')}</th><th>{t('billing.col.status')}</th><th className="!text-end">{t('billing.col.amount')}</th></tr>}>
                            {i.payments.map((p) => (
                                <tr key={p.id} className={p.status === 'void' ? 'opacity-50' : undefined}>
                                    <td><Link href={`/payments/${p.id}`} className="ltr-iso font-medium text-accent hover:underline">{p.number}</Link></td>
                                    <td><DateText value={p.date} /></td>
                                    <td>{p.method}</td>
                                    <td><InvoiceStatus status={p.status ?? ''} /></td>
                                    <td className="text-end"><Money value={p.amount} /></td>
                                </tr>
                            ))}
                        </SimpleTable>
                    </Card>
                ) : null}
            </div>
            {can.edit && edit ? <EditModal open onClose={() => setEdit(false)} invoice={i} feeTypes={fee_types} /> : null}
            {can.due_date && fix === 'due' ? <DueDateModal onClose={() => setFix(null)} invoice={i} fined={Number(can.waive) > 0} /> : null}
            {fix === 'waive' ? <WaiveModal onClose={() => setFix(null)} id={i.id} most={can.waive} /> : null}
        </AppLayout>
    );
}

function DueDateModal({ onClose, invoice, fined }: { onClose: () => void; invoice: Invoice; fined: boolean }) {
    const { t } = useT();
    const [date, setDate] = useState(invoice.due_date);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const save = () => {
        setBusy(true);
        router.post(`/invoices/${invoice.id}/due-date`, { due_date: date, reason }, { preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    return (
        <Modal open onClose={onClose} title={t('billing.due.change')} description={t('billing.due.hint')} size="sm"
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={!date || date === invoice.due_date || reason.trim().length < 3} onClick={save}>{t('common.save')}</Button></>}>
            <div className="flex flex-col gap-3">
                <DateInput label={t('billing.due.new')} value={date} min={invoice.issue_date} onChange={setDate} error={errors.due_date} />
                <Textarea label={t('billing.reason')} rows={2} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} error={errors.reason} required />
                {fined ? <p className="rounded-[12px] bg-warning-soft px-3 py-2 text-[13px] text-warning">{t('billing.due.fined')}</p> : null}
            </div>
        </Modal>
    );
}

function WaiveModal({ onClose, id, most }: { onClose: () => void; id: string; most: string }) {
    const { t } = useT();
    const [amount, setAmount] = useState(String(Number(most)));
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const save = () => {
        setBusy(true);
        router.post(`/invoices/${id}/waive-fine`, { amount, reason }, { preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    return (
        <Modal open onClose={onClose} title={t('billing.waive')} description={t('billing.waive.hint', { amount: Number(most).toLocaleString() })} size="sm"
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={Number(amount) <= 0 || Number(amount) > Number(most) || reason.trim().length < 3} onClick={save}>{t('billing.waive.do')}</Button></>}>
            <div className="flex flex-col gap-3">
                <MoneyInput label={t('billing.amount')} value={amount} onChange={setAmount} error={errors.amount} />
                <Textarea label={t('billing.reason')} rows={2} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} error={errors.reason} required />
            </div>
        </Modal>
    );
}

interface EditLine { id?: string; fee_type_id?: string; description: string; qty: number; unit_amount: string; discount_amount: string }

function EditModal({ open, onClose, invoice, feeTypes }: { open: boolean; onClose: () => void; invoice: Invoice; feeTypes: Option[] }) {
    const { t } = useT();
    const [issue, setIssue] = useState(invoice.issue_date);
    const [due, setDue] = useState(invoice.due_date);
    const [lines, setLines] = useState<EditLine[]>(() => invoice.lines.filter((l) => l.kind !== 'fine').map((l) => ({ id: l.id, description: l.description, qty: l.qty, unit_amount: String(Number(l.unit_amount)), discount_amount: String(Number(l.discount_amount)) })));
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (k: number, patch: Partial<EditLine>) => setLines((c) => c.map((l, i) => (i === k ? { ...l, ...patch } : l)));
    const total = lines.reduce((s, l) => s + l.qty * Number(l.unit_amount || 0) - Number(l.discount_amount || 0), 0);
    const save = () => {
        setBusy(true);
        router.put(`/invoices/${invoice.id}`, { issue_date: issue, due_date: due, lines: lines.map((l) => ({ ...l, unit_amount: l.unit_amount || '0', discount_amount: l.discount_amount || '0' })) }, {
            preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onSuccess: onClose, onFinish: () => setBusy(false),
        });
    };
    return (
        <Modal open={open} onClose={onClose} title={t('billing.invoice.edit')} description={t('billing.invoice.editHint')} size="lg"
            footer={<><span className="me-auto text-[14px]">{t('billing.total')}: <Money value={total} strong /></span><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={save}>{t('common.save')}</Button></>}>
            <div className="flex flex-col gap-3">
                <div className="grid gap-3 sm:grid-cols-2">
                    <DateInput label={t('billing.col.issued')} value={issue} onChange={setIssue} error={errors.issue_date} />
                    <DateInput label={t('billing.col.due')} value={due} onChange={setDue} error={errors.due_date} />
                </div>
                {lines.map((l, k) => (
                    <div key={l.id ?? `n${k}`} className="grid grid-cols-[1fr_auto] items-end gap-2 rounded-[14px] bg-surface-2 p-3 sm:grid-cols-[1fr_6rem_6rem_auto]">
                        {l.id ? <Input label={t('billing.col.for')} value={l.description} maxLength={160} onChange={(e) => set(k, { description: e.target.value })} error={errors[`lines.${k}.description`]} fieldClassName="col-span-2 sm:col-span-1" />
                            : <Select label={t('billing.feeType')} value={l.fee_type_id ?? ''} fieldClassName="col-span-2 sm:col-span-1" options={[{ value: '', label: '—' }, ...feeTypes]}
                                onChange={(e) => set(k, { fee_type_id: e.target.value, description: feeTypes.find((f) => f.value === e.target.value)?.label ?? '' })} error={errors[`lines.${k}.fee_type_id`]} />}
                        <MoneyInput label={t('billing.col.rate')} value={l.unit_amount} onChange={(v) => set(k, { unit_amount: v })} error={errors[`lines.${k}.unit_amount`]} />
                        <MoneyInput label={t('billing.col.discount')} value={l.discount_amount} onChange={(v) => set(k, { discount_amount: v })} error={errors[`lines.${k}.discount_amount`]} />
                        <IconButton label={t('common.remove')} icon={<Trash2 className="size-4" aria-hidden />} disabled={lines.length === 1} onClick={() => setLines((c) => c.filter((_, i) => i !== k))} />
                    </div>
                ))}
                <Button variant="ghost" size="sm" icon={<Plus className="size-4" aria-hidden />} onClick={() => setLines((c) => [...c, { description: '', qty: 1, unit_amount: '0', discount_amount: '0' }])} className="self-start">{t('billing.invoice.addLine')}</Button>
                {errors.lines ? <p className="text-[13px] text-danger">{errors.lines}</p> : null}
            </div>
        </Modal>
    );
}
