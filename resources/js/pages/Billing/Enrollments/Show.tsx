import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { CalendarClock, CheckCircle2, HandCoins, Lock, ScrollText } from 'lucide-react';
import { DateInput } from '@/components/form';
import { PdfPreview, PrintMenu } from '@/components/print';
import { Badge, Button, Card, DescriptionList, LinkButton, Modal, StatusPill, Textarea } from '@/components/ui';
import { DateText, InvoiceStatus, Money, SimpleTable, Totals, type StudentRef } from '@/components/billing/parts';
import { discountText } from '@/components/billing/plan';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Item { id: string; sequence: number; course: string; course_ur: string | null; code: string; starts_on: string; ends_on: string; status: string; room: string | null; time: string | null; hours: number; teacher: string | null; co_teachers?: string[]; moved_reason?: string | null }
interface InvoiceRow { id: string; number: string | null; status: string; issue_date: string; due_date: string; for: string; amount: string; discount: string; total: string; paid: string; balance: string; remaining_after: string; overdue: boolean }
interface Props {
    enrollment: {
        id: string; student: StudentRef; status: string;
        program: { name: string; name_ur: string | null; code: string }; pace: { name: string; name_ur: string | null; hours_per_day: string };
        enrolled_on: string; joining_date: string; price_locked_as_of: string | null; teacher: string | null; created_by: string | null;
        discounts: { name: string | null; manual: boolean; scope: string | null; type: string; value: string; note: string | null }[]; items: Item[];
    };
    invoices: InvoiceRow[];
    totals: { amount: string; discount: string; paid: string; balance: string; overdue: string } | null;
    created: boolean;
    last_payment: string | null;
    can: { shift: boolean; money: boolean; collect: boolean; statement: boolean };
}

export default function EnrollmentShow({ enrollment: e, invoices, totals, created, last_payment, can }: Props) {
    const { t, locale } = useT();
    const [shiftOpen, setShiftOpen] = useState(false);
    const [done, setDone] = useState(created);
    const [pdf, setPdf] = useState<{ title: string; src: string } | null>(null);
    const nm = (o: { name: string; name_ur: string | null }) => (locale === 'ur' && o.name_ur ? o.name_ur : o.name);
    const firstPlanned = e.items.find((i) => i.status === 'planned');

    const actions = (
        <div className="flex flex-wrap gap-2">
            {can.collect && totals && Number(totals.balance) > 0 ? <LinkButton href={`/payments/collect?student=${e.student.id}`} variant="primary" icon={<HandCoins className="size-4" aria-hidden />}>{t('billing.collect')}</LinkButton> : null}
            <PrintMenu url={`/enrollments/${e.id}/schedule.pdf`} title={t('billing.schedule.print')} label={t('billing.schedule.print')} />
            {can.shift && firstPlanned ? <Button variant="secondary" icon={<CalendarClock className="size-4" aria-hidden />} onClick={() => setShiftOpen(true)}>{t('billing.shift')}</Button> : null}
            {can.statement ? <LinkButton href={`/billing/students/${e.student.id}/statement`} variant="ghost" icon={<ScrollText className="size-4" aria-hidden />}>{t('billing.statement')}</LinkButton> : null}
        </div>
    );

    return (
        <AppLayout title={`${e.student.name} · ${e.program.code}`} subtitle={`${nm(e.program)} · ${nm(e.pace)}`} backHref="/enrollments" actions={actions}>
            <div className="flex flex-col gap-4">
                <Card>
                    <DescriptionList columns={3} items={[
                        { label: t('billing.student'), value: <Link href={`/students/${e.student.id}`} className="font-medium hover:underline">{e.student.name} <span className="ltr-iso text-ink-3">{e.student.admission_no}</span></Link> },
                        { label: t('billing.col.status'), value: <StatusPill status={e.status} /> },
                        { label: t('billing.col.enrolledOn'), value: <DateText value={e.enrolled_on} /> },
                        { label: t('billing.col.starts'), value: <DateText value={e.joining_date} /> },
                        { label: t('billing.priceLock'), value: e.price_locked_as_of ? <Badge tone="info" icon={<Lock className="size-3" aria-hidden />}>{t('billing.lockedAsOf', { date: formatDate(e.price_locked_as_of) })}</Badge> : t('billing.priceLockOff') },
                        { label: t('billing.discounts'), value: e.discounts.length ? <ul>{e.discounts.map((d, k) => <li key={k}>{discountText(t, d)}{d.note ? <span className="block text-[12.5px] text-ink-3">{d.note}</span> : null}</li>)}</ul> : '—' },
                    ]} />
                </Card>

                <Card>
                    <h2 className="mb-2 text-[15px] font-semibold">{t('billing.plan.courses')}</h2>
                    <SimpleTable head={<tr><th>#</th><th>{t('billing.col.course')}</th><th>{t('billing.col.from')}</th><th>{t('billing.col.to')}</th><th>{t('billing.col.time')}</th><th>{t('billing.col.room')}</th><th>{t('billing.teacher')}</th><th>{t('billing.col.status')}</th></tr>}>
                        {e.items.map((i) => (
                            <tr key={i.id}>
                                <td className="text-ink-3 tabular-nums">{i.sequence}</td>
                                <td><span className="font-medium">{locale === 'ur' && i.course_ur ? i.course_ur : i.course}</span> <span className="ltr-iso text-[12px] text-ink-3">{i.code}</span></td>
                                <td><DateText value={i.starts_on} />{i.moved_reason ? <div className="text-[11px] text-warning" data-testid="moved-hint">{t('billing.movedBy')}: {i.moved_reason.replace(/^holiday: /, '')}</div> : null}</td>
                                <td><DateText value={i.ends_on} /></td>
                                <td className="ltr-iso tabular-nums">{i.time ?? '—'}</td>
                                <td>{i.room ?? <span className="text-ink-3">{t('billing.seats.unassigned')}</span>}</td>
                                <td>{i.teacher ?? '—'}{i.co_teachers?.length ? <div className="text-[12px] text-ink-3">+ {i.co_teachers.join(', ')}</div> : null}</td>
                                <td><StatusPill status={i.status} /></td>
                            </tr>
                        ))}
                    </SimpleTable>
                </Card>

                {totals ? (
                    <Card className="flex flex-col gap-3">
                        <h2 className="text-[15px] font-semibold">{t('billing.plan.fees')}</h2>
                        <Totals items={[
                            { label: t('billing.total'), value: <Money value={Number(totals.amount) - Number(totals.discount)} /> },
                            { label: t('billing.paid'), value: <Money value={totals.paid} />, tone: 'success' },
                            { label: t('billing.balance'), value: <Money value={totals.balance} /> },
                            { label: t('billing.overdue'), value: <Money value={totals.overdue} />, tone: Number(totals.overdue) > 0 ? 'danger' : 'muted' },
                        ]} />
                        <SimpleTable head={<tr><th>{t('billing.col.due')}</th><th>{t('billing.col.number')}</th><th>{t('billing.col.for')}</th><th className="!text-end">{t('billing.col.discount')}</th><th className="!text-end">{t('billing.col.payable')}</th><th className="!text-end">{t('billing.paid')}</th><th className="!text-end">{t('billing.balance')}</th><th className="!text-end">{t('billing.col.remaining')}</th><th>{t('billing.col.status')}</th></tr>}>
                            {invoices.map((i) => (
                                <tr key={i.id} className={i.status === 'void' ? 'opacity-50' : undefined}>
                                    <td><DateText value={i.due_date} /></td>
                                    <td><Link href={`/invoices/${i.id}`} className="ltr-iso font-medium text-accent hover:underline">{i.number ?? t('billing.invoice.unissued')}</Link></td>
                                    <td className="max-w-64">{i.for}</td>
                                    <td className="text-end">{Number(i.discount) > 0 ? <Money value={i.discount} className="text-success" /> : <span className="text-ink-3">—</span>}</td>
                                    <td className="text-end"><Money value={i.total} /></td>
                                    <td className="text-end"><Money value={i.paid} /></td>
                                    <td className="text-end"><Money value={i.balance} strong danger={i.overdue} /></td>
                                    <td className="text-end text-ink-2"><Money value={i.remaining_after} /></td>
                                    <td><InvoiceStatus status={i.status} overdue={i.overdue} /></td>
                                </tr>
                            ))}
                        </SimpleTable>
                    </Card>
                ) : null}
            </div>

            {firstPlanned ? <ShiftModal open={shiftOpen} onClose={() => setShiftOpen(false)} id={e.id} from={firstPlanned.starts_on} /> : null}

            <Modal open={done} onClose={() => setDone(false)} title={t('billing.enrol.done')} icon={<CheckCircle2 className="size-6 text-success" aria-hidden />} size="sm"
                description={t('billing.enrol.doneHint', { name: e.student.name })}
                footer={<Button variant="primary" onClick={() => setDone(false)}>{t('common.close')}</Button>}>
                <div className="flex flex-col gap-2">
                    {last_payment ? (
                        <>
                            <Button block variant="tinted" onClick={() => setPdf({ title: t('billing.receipt'), src: `/payments/${last_payment}/pdf?format=80mm&bw=1` })}>{t('billing.print80')}</Button>
                            <Button block variant="tinted" onClick={() => setPdf({ title: t('billing.receipt'), src: `/payments/${last_payment}/pdf` })}>{t('billing.receiptA4')}</Button>
                        </>
                    ) : null}
                    <Button block variant="tinted" onClick={() => setPdf({ title: t('billing.schedule.print'), src: `/enrollments/${e.id}/schedule.pdf` })}>{t('billing.schedule.print')}</Button>
                </div>
            </Modal>
            <PdfPreview open={pdf !== null} onClose={() => setPdf(null)} title={pdf?.title ?? ''} src={pdf?.src ?? null} />
        </AppLayout>
    );
}

function ShiftModal({ open, onClose, id, from }: { open: boolean; onClose: () => void; id: string; from: string }) {
    const { t } = useT();
    const [date, setDate] = useState(from);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const submit = () => {
        setBusy(true);
        router.post(`/enrollments/${id}/shift`, { from: date, reason }, {
            preserveScroll: true,
            onError: (e) => setErrors(e as Record<string, string>),
            onSuccess: () => { setReason(''); onClose(); },
            onFinish: () => setBusy(false),
        });
    };
    return (
        <Modal open={open} onClose={onClose} title={t('billing.shift')} description={t('billing.shift.hint')} size="sm"
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={reason.trim().length < 3} onClick={submit}>{t('billing.shift.do')}</Button></>}>
            <div className="flex flex-col gap-3">
                <DateInput label={t('billing.shift.from')} value={date} onChange={setDate} error={errors.from} />
                <Textarea label={t('billing.reason')} rows={3} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} error={errors.reason} required />
            </div>
        </Modal>
    );
}
