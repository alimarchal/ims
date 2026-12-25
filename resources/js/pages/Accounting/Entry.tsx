import { Link, router, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { Badge, Button, Card, CardHeader, EmptyState, IconButton, Input, LinkButton, SegmentedControl, Select, Tabs } from '@/components/ui';
import { DateInput, FileDrop, Form, FormActions, MoneyInput } from '@/components/form';
import { Amount, voucherLabel, type BranchOption, type VoucherRow } from '@/components/accounting/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

type Kind = 'in' | 'out' | 'transfer' | 'journal';
interface Line { account: string; debit: string; credit: string; description: string }
interface Props {
    kind: Kind;
    branches: BranchOption[];
    branch_id: string | null;
    categories: Record<string, string>;
    accounts: { code: string; name: string; type: string }[];
    today: string;
    form_key: string;
    can_journal: boolean;
    can_entries: boolean;
    /** null = the user may not see vouchers. */
    recent: VoucherRow[] | null;
}

const META: Record<Kind, { title: MessageKey; hint: MessageKey; url: string }> = {
    in: { title: 'accounting.moneyIn', hint: 'accounting.moneyIn.hint', url: '/accounting/money-in' },
    out: { title: 'accounting.moneyOut', hint: 'accounting.moneyOut.hint', url: '/accounting/money-out' },
    transfer: { title: 'accounting.transfer', hint: 'accounting.transfer.hint', url: '/accounting/transfers' },
    journal: { title: 'accounting.journal', hint: 'accounting.journal.hint', url: '/accounting/journals' },
};
const BLANK_LINE: Line = { account: '', debit: '', credit: '', description: '' };
const cents = (v: string) => Math.round(Number(v || 0) * 100);

export default function AccountingEntry(props: Props) {
    const { t } = useT();
    const { kind, branches, categories, accounts } = props;
    const meta = META[kind];
    const form = useForm({
        branch_id: props.branch_id ?? '',
        date: props.today,
        amount: '',
        category: '',
        method: 'cash',
        direction: 'cash_to_bank',
        description: '',
        reference: '',
        attachment: null as File | null,
        idempotency_key: props.form_key,
        lines: kind === 'journal' ? [{ ...BLANK_LINE }, { ...BLANK_LINE }] : ([] as Line[]),
    });
    const err = form.errors as Record<string, string | undefined>;
    const setLine = (i: number, patch: Partial<Line>) => form.setData('lines', form.data.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)));
    const debit = form.data.lines.reduce((s, l) => s + cents(l.debit), 0);
    const credit = form.data.lines.reduce((s, l) => s + cents(l.credit), 0);

    const submit = () => {
        form.transform((d) => {
            const base = { branch_id: d.branch_id || null, date: d.date, reference: d.reference || null, idempotency_key: d.idempotency_key, attachment: d.attachment };
            if (kind === 'journal') return { ...base, description: d.description, lines: d.lines.filter((l) => l.account || l.debit || l.credit) };
            if (kind === 'transfer') return { ...base, amount: d.amount, direction: d.direction, description: d.description || null };
            return { ...base, amount: d.amount, category: d.category, method: d.method, description: d.description };
        });
        form.post(meta.url, { forceFormData: true, preserveScroll: true });
    };

    const money = form.data.method === 'bank' ? t('accounting.preview.bank') : t('accounting.preview.cash');
    const other = categories[form.data.category] ?? t('accounting.preview.pick');
    const amount = cents(form.data.amount);
    const pair = (dr: string, cr: string): Posting[] => [{ account: dr, debit: amount, credit: 0 }, { account: cr, debit: 0, credit: amount }];
    const posting: Posting[] = kind === 'in' ? pair(money, other)
        : kind === 'out' ? pair(other, money)
        : kind === 'transfer' ? (form.data.direction === 'cash_to_bank' ? pair(t('accounting.preview.bank'), t('accounting.preview.cash')) : pair(t('accounting.preview.cash'), t('accounting.preview.bank')))
        : form.data.lines.filter((l) => l.account).map((l) => ({ account: accounts.find((a) => a.code === l.account)?.name ?? l.account, debit: cents(l.debit), credit: cents(l.credit) }));

    const accountOptions = accounts.map((a) => ({ value: a.code, label: `${a.code} · ${a.name}` }));

    return (
        <AppLayout title={t(meta.title)} subtitle={t(meta.hint)} backHref="/accounting">
            {props.can_entries ? (
                <Tabs<Kind> label={t('accounting.quick')} value={kind} className="mb-4" onChange={(k) => router.get(`${META[k].url}/create`)}
                    tabs={[{ key: 'in', label: t('accounting.moneyIn') }, { key: 'out', label: t('accounting.moneyOut') }, { key: 'transfer', label: t('accounting.transfer') },
                        ...(props.can_journal ? [{ key: 'journal' as Kind, label: t('accounting.journal') }] : [])]} />
            ) : null}
            <div className="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
            <Form onSubmit={submit}>
                <Card className="flex flex-col gap-5">
                    {kind === 'in' || kind === 'out' ? (
                        <fieldset>
                            <legend className="mb-2 text-[13px] font-medium text-ink-2">{t('accounting.field.category')}</legend>
                            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 2xl:grid-cols-4" role="radiogroup" data-testid="categories">
                                {Object.entries(categories).map(([key, account]) => (
                                    <button
                                        key={key} type="button" role="radio" aria-checked={form.data.category === key} title={account}
                                        onClick={() => form.setData('category', key)}
                                        className={cn('min-h-11 rounded-xl border px-3 py-2.5 text-start text-[14px] font-medium transition', form.data.category === key ? 'border-accent bg-accent/10 text-accent' : 'border-line bg-surface text-ink hover:bg-hover')}
                                    >
                                        {t(`accounting.cat.${key}` as MessageKey)}
                                    </button>
                                ))}
                            </div>
                            {err.category ? <p className="mt-1 text-[12px] text-danger" role="alert">{err.category}</p> : null}
                        </fieldset>
                    ) : null}

                    {kind === 'transfer' ? (
                        <SegmentedControl label={t('accounting.field.direction')} value={form.data.direction} onChange={(v) => form.setData('direction', v)} className="self-start"
                            options={[{ value: 'cash_to_bank', label: t('accounting.direction.cash_to_bank') }, { value: 'bank_to_cash', label: t('accounting.direction.bank_to_cash') }]} />
                    ) : null}

                    <div className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-4">
                        {kind !== 'journal' ? <MoneyInput label={t('accounting.field.amount')} required decimals={2} value={form.data.amount} error={err.amount} onChange={(v) => form.setData('amount', v)} data-autofocus /> : null}
                        <DateInput label={t('accounting.field.date')} required value={form.data.date} error={err.date} onChange={(v) => form.setData('date', v)} />
                        {kind === 'in' || kind === 'out' ? (
                            <div className="flex flex-col gap-1.5">
                                <span className="text-[13px] font-medium text-ink-2">{t('accounting.field.method')}</span>
                                <SegmentedControl label={t('accounting.field.method')} value={form.data.method} onChange={(v) => form.setData('method', v)} className="self-start"
                                    options={[{ value: 'cash', label: t('accounting.method.cash') }, { value: 'bank', label: t('accounting.method.bank') }]} />
                            </div>
                        ) : null}
                        {branches.length > 1 ? (
                            <Select label={t('accounting.field.branch')} value={form.data.branch_id} error={err.branch_id} options={branches.map((b) => ({ value: b.id, label: b.name }))} onChange={(e) => form.setData('branch_id', e.target.value)} />
                        ) : null}
                    </div>

                    <Input label={t('accounting.field.description')} required={kind !== 'transfer'} labelAside={kind === 'transfer' ? t('accounting.optional') : undefined}
                        value={form.data.description} error={err.description} maxLength={500} onChange={(e) => form.setData('description', e.target.value)} />

                    {kind === 'journal' ? (
                        <div className="flex flex-col gap-2" data-testid="journal-lines">
                            {form.data.lines.map((l, i) => (
                                <div key={i} className="grid gap-2 rounded-xl border border-line p-3 sm:grid-cols-[2fr_1fr_1fr_auto] sm:items-end sm:border-0 sm:p-0">
                                    <Select label={t('accounting.field.account')} hideLabel={i > 0} placeholder={t('accounting.pickAccount')} value={l.account} options={accountOptions}
                                        error={err[`lines.${i}.account`]} onChange={(e) => setLine(i, { account: e.target.value })} />
                                    <MoneyInput label={t('accounting.field.debit')} hideLabel={i > 0} decimals={2} value={l.debit} error={err[`lines.${i}.debit`]} onChange={(v) => setLine(i, { debit: v, credit: v ? '' : l.credit })} />
                                    <MoneyInput label={t('accounting.field.credit')} hideLabel={i > 0} decimals={2} value={l.credit} error={err[`lines.${i}.credit`]} onChange={(v) => setLine(i, { credit: v, debit: v ? '' : l.debit })} />
                                    <IconButton label={t('accounting.removeLine')} icon={<Trash2 className="size-4" aria-hidden />} disabled={form.data.lines.length <= 2}
                                        onClick={() => form.setData('lines', form.data.lines.filter((_, j) => j !== i))} />
                                </div>
                            ))}
                            <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <Button variant="ghost" size="sm" icon={<Plus className="size-4" aria-hidden />} disabled={form.data.lines.length >= 30}
                                    onClick={() => form.setData('lines', [...form.data.lines, { ...BLANK_LINE }])}>{t('accounting.addLine')}</Button>
                                <div className="flex gap-4 text-[13px]" data-testid="journal-totals">
                                    <span>{t('accounting.field.debit')}: <Amount value={debit / 100} strong /></span>
                                    <span>{t('accounting.field.credit')}: <Amount value={credit / 100} strong /></span>
                                    <span className={debit === credit && debit > 0 ? 'text-success' : 'text-danger'}>
                                        {debit === credit && debit > 0 ? t('accounting.balanced') : <>{t('accounting.difference')}: <Amount value={(debit - credit) / 100} /></>}
                                    </span>
                                </div>
                            </div>
                            {err.lines ? <p className="text-[12px] text-danger" role="alert">{err.lines}</p> : null}
                        </div>
                    ) : null}

                    <details className="group" open={Boolean(form.data.reference || form.data.attachment || err.reference || err.attachment)}>
                        <summary className="cursor-pointer text-[13px] font-medium text-accent">{t('accounting.field.reference')} · {t('accounting.field.attachment')}</summary>
                        <div className="mt-3 grid gap-4 sm:grid-cols-2">
                            <Input label={t('accounting.field.reference')} labelAside={t('accounting.optional')} dir="ltr" maxLength={100} value={form.data.reference} error={err.reference} onChange={(e) => form.setData('reference', e.target.value)} />
                            <FileDrop label={t('accounting.field.attachment')} accept="image/*,application/pdf" maxSizeMb={5} files={form.data.attachment ? [form.data.attachment] : []}
                                error={err.attachment} onChange={(files) => form.setData('attachment', files[0] ?? null)} />
                        </div>
                    </details>
                </Card>

                <FormActions>
                    <LinkButton href="/accounting" variant="ghost">{t('accounting.cancel')}</LinkButton>
                    <Button type="submit" variant="primary" loading={form.processing} disabled={kind === 'journal' && (debit !== credit || debit === 0)} data-testid="save-entry">{t('accounting.save')}</Button>
                </FormActions>
            </Form>
            <aside className="grid grid-cols-1 gap-5 md:grid-cols-2 xl:sticky xl:top-20 xl:grid-cols-1">
                <VoucherPreview posting={posting} date={form.data.date} description={form.data.description} branch={branches.find((b) => b.id === form.data.branch_id)?.name ?? null} />
                {props.recent ? <RecentEntries rows={props.recent} today={props.today} /> : null}
            </aside>
            </div>
        </AppLayout>
    );
}

interface Posting { account: string; debit: number; credit: number }

/** Live debit / credit of what the form will post (accounts of the chosen category and method). */
function VoucherPreview({ posting, date, description, branch }: { posting: Posting[]; date: string; description: string; branch: string | null }) {
    const { t } = useT();
    const debit = posting.reduce((s, l) => s + l.debit, 0);
    const credit = posting.reduce((s, l) => s + l.credit, 0);
    return (
        <Card data-testid="voucher-preview">
            <CardHeader title={t('accounting.preview')} description={t('accounting.preview.hint')} />
            <p className="mt-3 flex flex-wrap gap-x-2 text-[13px] text-ink-3"><span>{formatDate(date)}</span>{branch ? <span>· {branch}</span> : null}</p>
            {description ? <p className="mt-1 text-[14px] break-words text-ink">{description}</p> : null}
            <table className="mt-3 w-full text-[13.5px]">
                <thead>
                    <tr className="border-b border-line text-[12px] text-ink-3">
                        <th className="py-1.5 text-start font-medium">{t('accounting.field.account')}</th>
                        <th className="py-1.5 ps-2 text-end font-medium">{t('accounting.field.debit')}</th>
                        <th className="py-1.5 ps-2 text-end font-medium">{t('accounting.field.credit')}</th>
                    </tr>
                </thead>
                <tbody>
                    {posting.map((l, i) => (
                        <tr key={i} className="border-b border-line">
                            <td className="py-2 pe-2 text-ink">{l.account}</td>
                            <td className="py-2 ps-2 text-end">{l.debit ? <Amount value={l.debit / 100} /> : <span className="text-ink-4">-</span>}</td>
                            <td className="py-2 ps-2 text-end">{l.credit ? <Amount value={l.credit / 100} /> : <span className="text-ink-4">-</span>}</td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    <tr className="font-semibold text-ink">
                        <td className="pt-2">{t('accounting.preview.total')}</td>
                        <td className="pt-2 ps-2 text-end"><Amount value={debit / 100} strong /></td>
                        <td className="pt-2 ps-2 text-end"><Amount value={credit / 100} strong /></td>
                    </tr>
                </tfoot>
            </table>
        </Card>
    );
}

function RecentEntries({ rows, today }: { rows: VoucherRow[]; today: string }) {
    const { t } = useT();
    const n = rows.filter((r) => r.date === today).length;
    return (
        <Card flush data-testid="recent-entries">
            <div className="p-5 pb-3">
                <CardHeader title={t('accounting.recentKind')} description={t('accounting.todayTotal', { n })}
                    actions={<Link href="/accounting/vouchers" className="text-[13px] font-medium text-accent">{t('accounting.viewAll')}</Link>} />
            </div>
            {rows.length === 0 ? <EmptyState compact title={t('accounting.recentKind.empty')} /> : (
                <ul className="divide-y divide-line">
                    {rows.map((v) => (
                        <li key={v.number}>
                            <Link href={`/accounting/vouchers/${v.number}`} className="flex min-h-11 items-center gap-3 px-5 py-2.5 hover:bg-hover">
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-[13.5px] font-medium text-ink">{v.description}</span>
                                    <span className="block text-[12px] text-ink-3"><span className="ltr-iso">{v.number}</span> · {formatDate(v.date)}</span>
                                </span>
                                <span className="text-end">
                                    <Amount value={v.amount} strong />
                                    {v.reversed || v.is_reversal ? <Badge tone="warning">{t(v.reversed ? 'accounting.reversed' : 'accounting.reversal')}</Badge> : <span className="block text-[12px] text-ink-3">{voucherLabel(t, v)}</span>}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}
