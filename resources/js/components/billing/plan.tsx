import { AlertTriangle } from 'lucide-react';
import { Badge, Card } from '@/components/ui';
import { DateText, Money, SimpleTable, Totals } from '@/components/billing/parts';
import { formatDate, formatMoney } from '@/lib/format';
import { useT } from '@/lib/i18n';

export interface PlanLine { fee_type_id: string; fee_kind: string; description: string; qty: number; unit_amount: string; discount_amount: string; amount: string }
export interface PlanInvoice { key: string; kind: string; title: string; issue_date: string; due_date: string; item_sequence: number | null; lines: PlanLine[]; subtotal: string; discount: string; total: string; balance_after: string }
export interface PlanItem { sequence: number; course_id: string; course_code: string; course: string; course_ur: string | null; credit_hours: number; days: number; starts_on: string; ends_on: string; room_id: string | null; room: string | null; /** Placed in another room than the chosen one because that room does not suit this course. */ room_moved: boolean; slot_id: string | null; time: string | null; free_seats: number | null }
export interface Suggestion { room_id: string; room: string; slot_id: string; slot: string; starts_on: string; ends_on: string; free: number; kind: 'slot' | 'room' | 'date' }
export interface Plan {
    program: { id: string; code: string; name: string; name_ur: string | null };
    pace: { id: string; code: string; name: string; name_ur: string | null; hours_per_day: string };
    slot_count: number; enrolled_on: string; joining_date: string; ends_on: string | null; price_locked_as_of: string | null;
    items: PlanItem[]; invoices: PlanInvoice[];
    discounts: { scheme_id: string | null; manual: boolean; scope: 'course' | 'plan' | null; note: string | null; code: string; name: string; type: string; value: string; coupon_code: string | null; requires_approval: boolean; total: string }[];
    optional_fees: { fee_type_id: string; name: string; name_ur: string | null; kind: string; amount: string; selected: boolean }[];
    totals: { gross: string; discount: string; net: string };
    full: boolean; suggestion: Suggestion | null; warnings: string[];
}

/** "Sibling discount · 10%" / "Manual discount · Rs 500 per course". */
export function discountText(t: ReturnType<typeof useT>['t'], d: { name: string | null; manual: boolean; scope: string | null; type: string; value: string }): string {
    const value = d.type === 'percent' ? `${Number(d.value)}%` : formatMoney(d.value, { decimals: 'auto' });
    return `${d.manual ? t('billing.manual') : d.name ?? ''} · ${value}${d.scope === 'course' ? ` ${t('billing.manual.perCourse')}` : ''}`;
}

/** The amortization-style preview: course runs, then one row per fee event with the running balance. */
export function PlanView({ plan }: { plan: Plan }) {
    const { t, locale } = useT();
    return (
        <div className="flex flex-col gap-4">
            <Totals items={[
                { label: t('billing.plan.starts'), value: <DateText value={plan.joining_date} /> },
                { label: t('billing.plan.ends'), value: <DateText value={plan.ends_on} /> },
                { label: t('billing.plan.discount'), value: <Money value={plan.totals.discount} />, tone: 'success' },
                { label: t('billing.plan.net'), value: <Money value={plan.totals.net} /> },
            ]} />
            {plan.warnings.length > 0 || plan.full ? (
                <div className="flex flex-col gap-1.5 rounded-[14px] bg-warning-soft px-3.5 py-2.5 text-[13px] text-ink">
                    {plan.full ? <p className="flex items-center gap-2 font-medium"><AlertTriangle className="size-4 text-warning" aria-hidden />{t('billing.plan.full')}</p> : null}
                    {plan.warnings.map((w) => <p key={w}>{w}</p>)}
                </div>
            ) : null}
            <Card>
                <h3 className="mb-2 text-[15px] font-semibold">{t('billing.plan.courses')}</h3>
                <SimpleTable head={<tr><th>#</th><th>{t('billing.col.course')}</th><th>{t('billing.col.from')}</th><th>{t('billing.col.to')}</th><th>{t('billing.col.days')}</th><th>{t('billing.col.time')}</th><th>{t('billing.col.room')}</th><th>{t('billing.col.seats')}</th></tr>}>
                    {plan.items.map((i) => (
                        <tr key={i.sequence}>
                            <td className="tabular-nums text-ink-3">{i.sequence}</td>
                            <td><span className="font-medium">{locale === 'ur' && i.course_ur ? i.course_ur : i.course}</span> <span className="ltr-iso text-[12px] text-ink-3">{i.course_code}</span></td>
                            <td><DateText value={i.starts_on} /></td>
                            <td><DateText value={i.ends_on} /></td>
                            <td className="tabular-nums">{i.days}</td>
                            <td className="ltr-iso tabular-nums">{i.time ?? '—'}</td>
                            <td>{i.room ?? '—'}{i.room_moved ? <span className="block text-[12px] text-ink-3" data-testid="room-note">{t('billing.plan.otherRoom')}</span> : null}</td>
                            <td>{i.free_seats === null ? '—' : i.free_seats === 0 ? <Badge tone="danger">{t('billing.seats.full')}</Badge> : <span className="tabular-nums">{i.free_seats}</span>}</td>
                        </tr>
                    ))}
                </SimpleTable>
            </Card>
            <Card>
                <h3 className="mb-2 text-[15px] font-semibold">{t('billing.plan.fees')}</h3>
                <SimpleTable
                    head={<tr><th>{t('billing.col.due')}</th><th>{t('billing.col.for')}</th><th className="!text-end">{t('billing.col.amount')}</th><th className="!text-end">{t('billing.col.discount')}</th><th className="!text-end">{t('billing.col.payable')}</th><th className="!text-end">{t('billing.col.remaining')}</th></tr>}
                    foot={<tr><td colSpan={2}>{t('billing.total')}</td><td className="text-end"><Money value={plan.totals.gross} /></td><td className="text-end"><Money value={plan.totals.discount} /></td><td className="text-end"><Money value={plan.totals.net} /></td><td /></tr>}
                >
                    {plan.invoices.map((inv) => (
                        <tr key={inv.key}>
                            <td><DateText value={inv.due_date} />{inv.issue_date !== inv.due_date ? <span className="block text-[11.5px] text-ink-3">{t('billing.plan.issued', { date: formatDate(inv.issue_date) })}</span> : null}</td>
                            <td>{inv.lines.map((l) => <span key={l.description + l.fee_type_id} className="block">{l.description}</span>)}</td>
                            <td className="text-end"><Money value={inv.subtotal} /></td>
                            <td className="text-end">{inv.discount !== '0.00' ? <Money value={inv.discount} className="text-success" /> : <span className="text-ink-3">—</span>}</td>
                            <td className="text-end"><Money value={inv.total} strong /></td>
                            <td className="text-end text-ink-2"><Money value={inv.balance_after} /></td>
                        </tr>
                    ))}
                </SimpleTable>
                {plan.discounts.length > 0 ? (
                    <ul className="mt-3 flex flex-wrap gap-2" aria-label={t('billing.discounts')}>
                        {plan.discounts.map((d) => (
                            <li key={d.scheme_id ?? 'manual'} className="rounded-[12px] bg-surface-2 px-3 py-1.5 text-[13px]">
                                {discountText(t, d)} <Money value={d.total} strong className="text-success" />
                            </li>
                        ))}
                    </ul>
                ) : null}
                {plan.price_locked_as_of ? <p className="mt-2 text-[12.5px] text-ink-3">{t('billing.plan.locked', { date: formatDate(plan.price_locked_as_of) })}</p> : null}
            </Card>
        </div>
    );
}
