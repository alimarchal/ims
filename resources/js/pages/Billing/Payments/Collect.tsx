import { useEffect, useMemo, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { CheckCircle2, ScrollText, Wallet } from 'lucide-react';
import { MoneyInput } from '@/components/form';
import { PdfPreview } from '@/components/print';
import { Badge, Button, Card, Checkbox, EmptyState, Input, Modal, SegmentedControl, Select, Skeleton, Switch, useDialog } from '@/components/ui';
import { AttachmentField, uploadAttachment } from '@/components/billing/Attachment';
import { DateText, InvoiceStatus, Money, StudentPicker, Totals, type Option, type StudentRef } from '@/components/billing/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { api } from '@/lib/http';
import { useT } from '@/lib/i18n';

interface Due { id: string; number: string | null; status: string; issue_date: string; due_date: string; for: string; total: string; paid: string; balance: string; overdue: boolean }
interface Dues { student: StudentRef; credit: string; invoices: Due[]; totals: { due: string; overdue: string; upcoming: string } }
interface Props { initial: Dues | null; branch_ready: boolean; methods: Option[]; today: string }

const n = (v: string | number | null | undefined) => Math.round(Number(v || 0) * 100) / 100;

export default function Collect({ initial, branch_ready, methods, today }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const [student, setStudent] = useState<StudentRef | null>(initial?.student ?? null);
    const [dues, setDues] = useState<Dues | null>(initial);
    const [loading, setLoading] = useState(false);
    const [upcoming, setUpcoming] = useState(false);
    const [picked, setPicked] = useState<string[]>([]);
    const [mode, setMode] = useState<'auto' | 'manual'>('auto');
    const [amount, setAmount] = useState('');
    const [alloc, setAlloc] = useState<Record<string, string>>({});
    const [method, setMethod] = useState('cash');
    const [reference, setReference] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [busy, setBusy] = useState(false);
    const [done, setDone] = useState<{ id: string; number: string } | null>(null);
    const [pdf, setPdf] = useState<string | null>(null);

    const load = (s: StudentRef | null) => {
        setStudent(s);
        setDues(null);
        if (!s) return;
        setLoading(true);
        api.get<Dues>(`/payments/dues/${s.id}`).then((d) => { setDues(d); setLoading(false); }).catch((e: unknown) => { setLoading(false); void dialog.error(e); });
    };
    useEffect(() => {
        if (!dues) return;
        const ids = dues.invoices.filter((i) => i.status !== 'scheduled').map((i) => i.id);
        setUpcoming(ids.length === 0 && dues.invoices.length > 0);
        setPicked(ids.length > 0 ? ids : dues.invoices.slice(0, 1).map((i) => i.id));
        setAlloc({});
        setAmount('');
    }, [dues]);

    const visible = useMemo(() => (dues?.invoices ?? []).filter((i) => upcoming || i.status !== 'scheduled'), [dues, upcoming]);
    const selected = visible.filter((i) => picked.includes(i.id));
    const selectedDue = n(selected.reduce((s, i) => s + Number(i.balance), 0));
    const manualTotal = n(selected.reduce((s, i) => s + Number(alloc[i.id] || 0), 0));
    const paying = mode === 'manual' ? manualTotal : n(amount);
    const credit = mode === 'auto' ? Math.max(0, n(paying - selectedDue)) : 0;

    const toggle = (id: string, on: boolean) => setPicked((c) => (on ? [...new Set([...c, id])] : c.filter((x) => x !== id)));

    const submit = async () => {
        if (!dues) return;
        if (paying <= 0) { await dialog.alert({ title: t('billing.pay.needAmount') }); return; }
        if ((method === 'cheque' || method === 'bank') && !reference.trim()) { await dialog.alert({ title: t('billing.pay.needReference') }); return; }
        if (mode === 'manual' && selected.some((i) => n(alloc[i.id]) > n(i.balance))) { await dialog.alert({ title: t('billing.pay.overInvoice') }); return; }
        const ok = await dialog.confirm({
            title: t('billing.pay.confirm', { amount: paying.toLocaleString() }),
            description: credit > 0 ? t('billing.pay.creditNote', { amount: credit.toLocaleString() }) : t('billing.pay.confirmHint', { name: dues.student.name }),
            confirmLabel: t('billing.pay.post'),
        });
        if (!ok.confirmed) return;
        setBusy(true);
        try {
            const r = await api.post<{ payment_id: string; number: string }>('/payments', {
                student_id: dues.student.id, amount: String(paying), method, reference: reference.trim() || null, mode,
                invoice_ids: mode === 'auto' ? selected.map((i) => i.id) : [], include_scheduled: upcoming,
                allocations: mode === 'manual' ? selected.filter((i) => n(alloc[i.id]) > 0).map((i) => ({ invoice_id: i.id, amount: alloc[i.id] })) : [],
            });
            // the receipt is posted: a file that cannot be stored is reported and can be added on the receipt later
            if (file) {
                try { await uploadAttachment(r.payment_id, file); }
                catch (e) { await dialog.alert({ title: t('billing.attach.failedTitle'), message: `${t('billing.attach.failed')} ${e instanceof Error ? e.message : ''}`, tone: 'warning' }); }
            }
            setDone({ id: r.payment_id, number: r.number });
        } catch (e) {
            await dialog.error(e, t('billing.pay.failed'));
        } finally {
            setBusy(false);
        }
    };
    const applyCredit = () => {
        if (!dues) return;
        router.post(`/payments/apply-credit/${dues.student.id}`, {}, { preserveScroll: true, preserveState: true, onSuccess: () => load(dues.student) });
    };
    const again = () => { setDone(null); setReference(''); setFile(null); load(null); };

    if (!branch_ready) {
        return <AppLayout title={t('billing.collect')}><EmptyState title={t('billing.branchRequired')} description={t('billing.branchRequiredHint')} /></AppLayout>;
    }

    return (
        <AppLayout title={t('billing.collect')} subtitle={t('billing.collect.subtitle')}>
            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="flex min-w-0 flex-col gap-4">
                    <Card><StudentPicker value={student} onChange={load} autoFocus /></Card>
                    {loading ? <Skeleton className="h-48 w-full" /> : dues ? (
                        <>
                            <Totals items={[
                                { label: t('billing.dueNow'), value: <Money value={dues.totals.due} /> },
                                { label: t('billing.overdue'), value: <Money value={dues.totals.overdue} />, tone: Number(dues.totals.overdue) > 0 ? 'danger' : 'muted' },
                                { label: t('billing.upcoming'), value: <Money value={dues.totals.upcoming} />, tone: 'muted' },
                                { label: t('billing.credit'), value: <Money value={dues.credit} />, tone: Number(dues.credit) > 0 ? 'success' : 'muted' },
                            ]} />
                            {Number(dues.credit) > 0 && dues.invoices.some((i) => i.status !== 'scheduled') ? (
                                <div className="flex flex-wrap items-center gap-3 rounded-[14px] bg-success-soft px-3.5 py-2.5 text-[13.5px]">
                                    <Wallet className="size-4 text-success" aria-hidden />
                                    <span className="flex-1">{t('billing.credit.available', { amount: Number(dues.credit).toLocaleString() })}</span>
                                    <Button size="sm" variant="tinted" onClick={applyCredit}>{t('billing.credit.apply')}</Button>
                                </div>
                            ) : null}
                            <Card flush>
                                <div className="flex flex-wrap items-center gap-3 border-b border-line px-4 py-3">
                                    <h2 className="text-[15px] font-semibold">{t('billing.dues')}</h2>
                                    <div className="flex-1" />
                                    <Switch label={t('billing.pay.includeUpcoming')} checked={upcoming} onChange={setUpcoming} />
                                    <Link href={`/billing/students/${dues.student.id}/statement`} className="flex items-center gap-1 text-[13px] text-accent hover:underline"><ScrollText className="size-4" aria-hidden />{t('billing.statement')}</Link>
                                </div>
                                {visible.length === 0 ? <EmptyState title={t('billing.dues.none')} description={t('billing.dues.noneHint')} /> : (
                                    <ul className="divide-y divide-line">
                                        {visible.map((i) => (
                                            <li key={i.id} className={cn('flex flex-wrap items-start gap-3 px-4 py-2.5', picked.includes(i.id) && 'bg-accent-soft/40')}>
                                                <Checkbox label={<span className="sr-only">{i.number ?? i.for}</span>} checked={picked.includes(i.id)} onChange={(e) => toggle(i.id, e.target.checked)} />
                                                <div className="min-w-0 flex-1">
                                                    <p className="line-clamp-2 text-[14px] font-medium">{i.for}</p>
                                                    <p className="text-[12px] text-ink-3"><span className="ltr-iso">{i.number ?? t('billing.invoice.unissued')}</span> · {t('billing.col.due')} <DateText value={i.due_date} /></p>
                                                </div>
                                                <div className="flex flex-col items-end gap-1">
                                                    <Money value={i.balance} strong danger={i.overdue} />
                                                    <InvoiceStatus status={i.status} overdue={i.overdue} />
                                                </div>
                                                {mode === 'manual' && picked.includes(i.id) ? (
                                                    <MoneyInput label={t('billing.amount')} hideLabel value={alloc[i.id] ?? ''} onChange={(v) => setAlloc((c) => ({ ...c, [i.id]: v }))} fieldClassName="basis-full sm:basis-36" placeholder={String(n(i.balance))} />
                                                ) : null}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </Card>
                        </>
                    ) : <EmptyState title={t('billing.collect.pick')} description={t('billing.collect.pickHint')} />}
                </div>

                <Card className="flex h-fit flex-col gap-4 lg:sticky lg:top-20">
                    <SegmentedControl label={t('billing.pay.mode')} value={mode} onChange={setMode} options={[{ value: 'auto', label: t('billing.pay.auto') }, { value: 'manual', label: t('billing.pay.manual') }]} />
                    {mode === 'auto' ? (
                        <>
                            <MoneyInput label={t('billing.amount')} value={amount} onChange={setAmount} disabled={!dues} />
                            <div className="flex flex-wrap gap-1.5">
                                <Button size="sm" variant="tinted" disabled={!dues || selectedDue <= 0} onClick={() => setAmount(String(selectedDue))}>{t('billing.pay.selected', { amount: selectedDue.toLocaleString() })}</Button>
                                {dues && selected[0] ? <Button size="sm" variant="ghost" onClick={() => setAmount(String(n(selected[0]!.balance)))}>{t('billing.pay.oldest')}</Button> : null}
                            </div>
                            <p className="text-[12.5px] text-ink-3">{t('billing.pay.oldestFirst')}</p>
                        </>
                    ) : <p className="text-[13px] text-ink-2">{t('billing.pay.manualHint')}</p>}
                    <Select label={t('billing.method')} value={method} onChange={(e) => setMethod(e.target.value)} options={methods} />
                    {method !== 'cash' ? <Input label={t('billing.reference')} value={reference} maxLength={60} onChange={(e) => setReference(e.target.value)} /> : null}
                    <AttachmentField file={file} onChange={setFile} />
                    <div className="flex flex-col gap-1.5 rounded-[14px] bg-surface-2 px-3.5 py-3 text-[14px]">
                        <div className="flex justify-between"><span className="text-ink-2">{t('billing.pay.paying')}</span><Money value={paying} strong /></div>
                        {credit > 0 ? <div className="flex justify-between"><span className="text-ink-2">{t('billing.pay.toCredit')}</span><Badge tone="success">{credit.toLocaleString()}</Badge></div> : null}
                        <div className="flex justify-between text-[12.5px] text-ink-3"><span>{t('billing.col.date')}</span><DateText value={today} /></div>
                    </div>
                    <Button variant="primary" block loading={busy} disabled={!dues || paying <= 0} onClick={() => void submit()} data-testid="collect-submit">{t('billing.pay.post')}</Button>
                </Card>
            </div>

            <Modal open={done !== null} onClose={again} title={t('billing.pay.done')} icon={<CheckCircle2 className="size-6 text-success" aria-hidden />} size="sm"
                description={done ? t('billing.pay.doneHint', { number: done.number }) : undefined}
                footer={<><Button variant="ghost" onClick={() => done && router.visit(`/payments/${done.id}`)}>{t('billing.pay.open')}</Button><Button variant="primary" onClick={again}>{t('billing.pay.another')}</Button></>}>
                <div className="flex flex-col gap-2">
                    <Button block variant="tinted" onClick={() => done && setPdf(`/payments/${done.id}/pdf?format=80mm&bw=1`)}>{t('billing.print80')}</Button>
                    <Button block variant="tinted" onClick={() => done && setPdf(`/payments/${done.id}/pdf`)}>{t('billing.receiptA4')}</Button>
                </div>
            </Modal>
            <PdfPreview open={pdf !== null} onClose={() => setPdf(null)} title={done?.number ?? ''} src={pdf} />
        </AppLayout>
    );
}
