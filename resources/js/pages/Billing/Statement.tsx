import { Link } from '@inertiajs/react';
import { HandCoins, Plus } from 'lucide-react';
import { Card, EmptyState, LinkButton } from '@/components/ui';
import { DateText, Money, SimpleTable, Totals, type StudentRef } from '@/components/billing/parts';
import { PrintMenu } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Row { date: string; kind: 'invoice' | 'payment' | 'refund'; id: string; number: string | null; text: string; debit: string; credit: string; status: string; balance: string }
interface Upcoming { id: string; issue_date: string; due_date: string; total: string; paid: string; balance: string }
interface Props {
    student: StudentRef;
    statement: { rows: Row[]; upcoming: Upcoming[]; totals: { debit: string; credit: string; balance: string; upcoming: string; overdue: string } };
    credit: string;
    can: { collect: boolean; enrol: boolean };
}

export default function Statement({ student, statement, credit, can }: Props) {
    const { t } = useT();
    const href = (r: Row) => (r.kind === 'invoice' ? `/invoices/${r.id}` : r.kind === 'payment' ? `/payments/${r.id}` : null);
    const actions = (
        <div className="flex flex-wrap gap-2">
            {can.collect ? <LinkButton href={`/payments/collect?student=${student.id}`} variant="primary" icon={<HandCoins className="size-4" aria-hidden />}>{t('billing.collect')}</LinkButton> : null}
            <PrintMenu url={`/billing/students/${student.id}/statement.pdf`} title={t('billing.statement')} />
            {can.enrol ? <LinkButton href={`/enrollments/create?student=${student.id}`} variant="ghost" icon={<Plus className="size-4" aria-hidden />}>{t('billing.enrol.new')}</LinkButton> : null}
        </div>
    );
    return (
        <AppLayout title={t('billing.statement')} subtitle={`${student.name} · ${student.admission_no}`} actions={actions} backHref={`/students/${student.id}`}>
            <div className="flex flex-col gap-4">
                <Totals items={[
                    { label: t('billing.balance'), value: <Money value={statement.totals.balance} /> },
                    { label: t('billing.overdue'), value: <Money value={statement.totals.overdue} />, tone: Number(statement.totals.overdue) > 0 ? 'danger' : 'muted' },
                    { label: t('billing.upcoming'), value: <Money value={statement.totals.upcoming} />, tone: 'muted' },
                    { label: t('billing.credit'), value: <Money value={credit} />, tone: Number(credit) > 0 ? 'success' : 'muted' },
                ]} />
                <Card>
                    {statement.rows.length === 0 ? <EmptyState title={t('billing.statement.empty')} /> : (
                        <SimpleTable
                            head={<tr><th>{t('billing.col.date')}</th><th>{t('billing.col.number')}</th><th>{t('billing.col.for')}</th><th className="!text-end">{t('billing.debit')}</th><th className="!text-end">{t('billing.creditCol')}</th><th className="!text-end">{t('billing.balance')}</th></tr>}
                            foot={<tr><td colSpan={3}>{t('billing.total')}</td><td className="text-end"><Money value={statement.totals.debit} /></td><td className="text-end"><Money value={statement.totals.credit} /></td><td className="text-end"><Money value={statement.totals.balance} /></td></tr>}
                        >
                            {statement.rows.map((r) => {
                                const h = href(r);
                                return (
                                    <tr key={`${r.kind}-${r.id}`}>
                                        <td><DateText value={r.date} /></td>
                                        <td>{h ? <Link href={h} className="ltr-iso font-medium text-accent hover:underline">{r.number}</Link> : <span className="ltr-iso">{r.number}</span>}</td>
                                        <td>{t(`billing.kind.${r.kind}` as MessageKey)}<span className="block text-[12px] text-ink-3">{r.text}</span></td>
                                        <td className="text-end">{r.debit !== '0.00' ? <Money value={r.debit} /> : ''}</td>
                                        <td className="text-end">{r.credit !== '0.00' ? <Money value={r.credit} className="text-success" /> : ''}</td>
                                        <td className="text-end"><Money value={r.balance} strong /></td>
                                    </tr>
                                );
                            })}
                        </SimpleTable>
                    )}
                </Card>
                {statement.upcoming.length > 0 ? (
                    <Card>
                        <h2 className="mb-2 text-[15px] font-semibold">{t('billing.upcoming')}</h2>
                        <SimpleTable head={<tr><th>{t('billing.col.due')}</th><th>{t('billing.col.issued')}</th><th className="!text-end">{t('billing.total')}</th><th className="!text-end">{t('billing.paid')}</th><th className="!text-end">{t('billing.balance')}</th></tr>}>
                            {statement.upcoming.map((u) => (
                                <tr key={u.id}>
                                    <td><Link href={`/invoices/${u.id}`} className="hover:underline"><DateText value={u.due_date} /></Link></td>
                                    <td><DateText value={u.issue_date} /></td>
                                    <td className="text-end"><Money value={u.total} /></td>
                                    <td className="text-end"><Money value={u.paid} /></td>
                                    <td className="text-end"><Money value={u.balance} strong /></td>
                                </tr>
                            ))}
                        </SimpleTable>
                    </Card>
                ) : null}
            </div>
        </AppLayout>
    );
}
