import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Plus, TrendingUp } from 'lucide-react';
import { Badge, Button, Card, EmptyState, Input, Pagination, Select, useDialog, type Tone } from '@/components/ui';
import { DateInput, MoneyInput } from '@/components/form';
import { useInertiaList, type FilterDef } from '@/components/datalist';
import { FormModal, Money, nm, statusFilter } from '@/components/catalog/parts';
import { Toolbar } from '@/components/catalog/Toolbar';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate, formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Rate { id: string; amount: string; effective_from: string; effective_to: string | null; reason: string | null; revision_id: string | null; used: boolean; status: 'past' | 'current' | 'scheduled' }
interface Group {
    key: string;
    is_active: boolean;
    fee_type: { id: string; name: string; name_ur: string | null; kind: string };
    target: { type: 'course' | 'program' | 'global'; id: string | null; name: string | null };
    pace: { id: string; name: string } | null;
    branch: { id: string; name: string } | null;
    rates: Rate[];
}
interface Opt { id: string; name: string; code?: string }
interface Props {
    groups: Group[]; meta: PageMeta; filters: Record<string, string>;
    options: { fee_types: (Opt & { kind: string })[]; courses: Opt[]; programs: Opt[]; paces: Opt[]; branches: Opt[] };
    today: string; can: { manage: boolean; revise: boolean; all_branches: boolean };
}
const tone: Record<Rate['status'], Tone> = { past: 'neutral', current: 'success', scheduled: 'info' };
const dot: Record<Rate['status'], string> = { past: 'bg-ink-3', current: 'bg-success-solid', scheduled: 'bg-accent-solid' };
const BLANK = { fee_type_id: '', target: 'global', course_id: '', program_id: '', pace_plan_id: '', branch_id: '', amount: '', effective_from: '', effective_to: '', reason: '' };

export default function FeeRates({ groups, meta, options, today, can }: Props) {
    const { t, isRtl } = useT();
    const dialog = useDialog();
    const [adding, setAdding] = useState(false);
    const [correct, setCorrect] = useState<Rate | null>(null);
    const list = useInertiaList({ only: ['groups', 'meta', 'filters'] });
    const form = useForm(BLANK);
    const fix = useForm({ amount: '', reason: '' });

    const targets = [{ value: 'global', label: t('catalog.rate.global') }, { value: 'course', label: t('catalog.rate.course') }, { value: 'program', label: t('catalog.rate.program') }];
    const filterDefs: FilterDef[] = [
        { key: 'q', label: t('catalog.search'), type: 'text' },
        { key: 'fee_type', label: t('catalog.rate.feeType'), type: 'select', options: options.fee_types.map((f) => ({ value: f.id, label: f.name })) },
        { key: 'target', label: t('catalog.rate.appliesTo'), type: 'select', options: targets },
        { key: 'pace', label: t('catalog.rate.pace'), type: 'select', options: [{ value: 'any', label: t('catalog.rate.anyPace') }, ...options.paces.map((f) => ({ value: f.id, label: f.name }))] },
        { key: 'branch', label: t('catalog.rate.branch'), type: 'select', options: [{ value: 'all', label: t('catalog.cal.allBranches') }, ...options.branches.map((f) => ({ value: f.id, label: f.name }))] },
        statusFilter(),
        { key: 'scheduled', label: t('catalog.rate.onlyScheduled'), type: 'boolean' },
    ];

    const openNew = (g?: Group) => {
        form.clearErrors();
        form.setData(g ? {
            ...BLANK, fee_type_id: g.fee_type.id, target: g.target.type, course_id: g.target.type === 'course' ? g.target.id ?? '' : '', program_id: g.target.type === 'program' ? g.target.id ?? '' : '',
            pace_plan_id: g.pace?.id ?? '', branch_id: g.branch?.id ?? '', effective_from: today,
        } : { ...BLANK, effective_from: today, fee_type_id: options.fee_types[0]?.id ?? '' });
        setAdding(true);
    };
    const saveNew = () => {
        form.transform((d) => ({ ...d, course_id: d.target === 'course' ? d.course_id : undefined, program_id: d.target === 'program' ? d.program_id : undefined,
            pace_plan_id: d.pace_plan_id || null, branch_id: d.branch_id || null, effective_to: d.effective_to || null }));
        form.post('/fees/rates', { preserveScroll: true, onSuccess: () => setAdding(false) });
    };
    const remove = async (r: Rate) => {
        const res = await dialog.confirm({ title: t('catalog.rate.removeTitle'), description: t('catalog.rate.removeBody', { date: formatDate(r.effective_from) }), danger: true, confirmLabel: t('common.remove') });
        if (res.confirmed) router.delete(`/fees/rates/${r.id}`, { preserveScroll: true });
    };

    const targetName = (g: Group) => (g.target.type === 'global' ? t('catalog.rate.allCourses') : g.target.name ?? '');
    const monthsAhead = (g: Group) => g.rates.some((r) => r.status === 'scheduled');

    return (
        <AppLayout
            title={t('catalog.rates')} subtitle={t('catalog.rates.hint')}
            actions={
                <>
                    <PagePrint title={t('catalog.rates')} filters={filterDefs} values={list.query.filters} disabled={groups.length === 0} sections={async () => {
                        const all = (await list.fetchAll?.(groups, meta, 3000)) ?? groups;
                        return [section(all.flatMap((g) => g.rates.map((r) => ({ g, r }))), [
                            { header: t('catalog.rate.feeType'), text: ({ g }) => nm(g.fee_type, isRtl) }, { header: t('catalog.rate.appliesTo'), text: ({ g }) => targetName(g) }, { header: t('catalog.rate.pace'), text: ({ g }) => g.pace?.name },
                            { header: t('catalog.rate.branch'), text: ({ g }) => g.branch?.name ?? t('catalog.cal.allBranches') }, { header: t('catalog.status'), text: ({ r }) => t(`catalog.rate.${r.status}`) },
                            { header: t('catalog.rate.from'), text: ({ r }) => formatDate(r.effective_from) }, { header: t('catalog.slot.to'), text: ({ r }) => (r.effective_to ? formatDate(r.effective_to) : '') },
                            { header: t('catalog.rate.amount'), end: true, text: ({ r }) => formatMoney(r.amount) },
                        ])];
                    }} />
                    {can.revise ? <Link href="/fees/revisions/new" className="inline-flex"><Button icon={<TrendingUp className="size-4" aria-hidden />} data-testid="revise-fees">{t('catalog.rev.start')}</Button></Link> : null}
                    {can.manage ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => openNew()} data-testid="new-rate">{t('catalog.rate.new')}</Button> : null}
                </>
            }
        >
            <Toolbar id="fee-rates" filters={filterDefs} value={list.query.filters} onChange={list.setFilters} searchKey="q" searchPlaceholder={t('catalog.rate.searchHint')} />

            {groups.length === 0 ? (
                <Card><EmptyState title={t('catalog.rate.empty')} description={t('catalog.rate.emptyHint')} action={can.manage ? <Button variant="primary" onClick={() => openNew()}>{t('catalog.rate.new')}</Button> : null} /></Card>
            ) : (
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 2xl:grid-cols-3">
                    {groups.map((g) => (
                        <Card key={g.key} className="!p-4 sm:!p-5" data-testid="rate-card">
                            <div className="mb-3 flex items-start gap-3">
                                <div className="min-w-0 flex-1">
                                    <h2 className="truncate text-[16px] font-semibold text-ink">{nm(g.fee_type, isRtl)} · {targetName(g)}</h2>
                                    <div className="mt-1 flex flex-wrap gap-1.5">
                                        <Badge>{t(`catalog.feeKind.${g.fee_type.kind}` as MessageKey)}</Badge>
                                        {g.pace ? <Badge tone="info">{g.pace.name}</Badge> : null}
                                        {g.branch ? <Badge tone="accent">{g.branch.name}</Badge> : <Badge>{t('catalog.cal.allBranches')}</Badge>}
                                        {g.is_active ? null : <Badge>{t('catalog.inactive')}</Badge>}
                                        {monthsAhead(g) ? <Badge tone="warning">{t('catalog.rate.hasScheduled')}</Badge> : null}
                                    </div>
                                </div>
                                {can.manage && g.is_active ? <Button size="sm" variant="tinted" icon={<Plus className="size-3.5" aria-hidden />} onClick={() => openNew(g)}>{t('catalog.rate.change')}</Button> : null}
                            </div>
                            <ol className="relative ms-2 border-s-2 border-line ps-5">
                                {[...g.rates].reverse().map((r) => (
                                    <li key={r.id} className="relative pb-4 last:pb-0" data-testid={`rate-${r.status}`}>
                                        <span className={cn('absolute -start-[27px] top-1.5 size-3 rounded-full ring-4 ring-surface', dot[r.status])} aria-hidden />
                                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <span className="text-[18px] font-semibold text-ink"><Money value={r.amount} /></span>
                                            <Badge tone={tone[r.status]}>{t(`catalog.rate.${r.status}` as MessageKey)}</Badge>
                                            {r.revision_id ? <Link href={`/fees/revisions/${r.revision_id}`} className="text-[12px] text-accent underline-offset-2 hover:underline">{t('catalog.rate.fromRevision')}</Link> : null}
                                        </div>
                                        <p className="text-[13px] text-ink-3">
                                            {formatDate(r.effective_from)} → {r.effective_to ? formatDate(r.effective_to) : t('catalog.rate.openEnded')}
                                            {r.reason ? ` · ${r.reason}` : ''}
                                        </p>
                                        {can.manage ? (
                                            <div className="mt-1 flex gap-1">
                                                {!r.used ? <Button size="sm" variant="ghost" onClick={() => { fix.clearErrors(); fix.setData({ amount: String(Number(r.amount)), reason: '' }); setCorrect(r); }}>{t('catalog.rate.correct')}</Button> : <span className="text-[12px] text-ink-3">{t('catalog.rate.used')}</span>}
                                                {r.status === 'scheduled' && !r.used ? <Button size="sm" variant="danger-ghost" onClick={() => void remove(r)}>{t('common.remove')}</Button> : null}
                                            </div>
                                        ) : null}
                                    </li>
                                ))}
                            </ol>
                        </Card>
                    ))}
                </div>
            )}
            {meta.last_page > 1 ? <Card flush className="mt-4"><Pagination meta={meta} onPage={list.setPage} /></Card> : null}

            <FormModal open={adding} onClose={() => setAdding(false)} title={t('catalog.rate.new')} description={t('catalog.rate.newHint')} onSubmit={saveNew} busy={form.processing} size="md">
                <Select label={t('catalog.rate.feeType')} required value={form.data.fee_type_id} error={form.errors.fee_type_id} options={options.fee_types.map((f) => ({ value: f.id, label: f.name }))} onChange={(e) => form.setData('fee_type_id', e.target.value)} />
                <Select label={t('catalog.rate.appliesTo')} required value={form.data.target} options={targets} onChange={(e) => form.setData('target', e.target.value)} />
                {form.data.target === 'course' ? <Select label={t('catalog.rate.course')} required placeholder={t('catalog.choose')} value={form.data.course_id} error={form.errors.course_id} options={options.courses.map((c) => ({ value: c.id, label: c.name }))} onChange={(e) => form.setData('course_id', e.target.value)} /> : null}
                {form.data.target === 'program' ? <Select label={t('catalog.rate.program')} required placeholder={t('catalog.choose')} value={form.data.program_id} error={form.errors.program_id} options={options.programs.map((c) => ({ value: c.id, label: c.name }))} onChange={(e) => form.setData('program_id', e.target.value)} /> : null}
                <div className="grid grid-cols-2 gap-3">
                    <Select label={t('catalog.rate.pace')} placeholder={t('catalog.rate.anyPace')} value={form.data.pace_plan_id} options={options.paces.map((c) => ({ value: c.id, label: c.name }))} onChange={(e) => form.setData('pace_plan_id', e.target.value)} />
                    <Select label={t('catalog.rate.branch')} placeholder={t('catalog.cal.allBranches')} value={form.data.branch_id} error={form.errors.branch_id} options={options.branches.map((c) => ({ value: c.id, label: c.name }))} onChange={(e) => form.setData('branch_id', e.target.value)} />
                </div>
                <div className="grid grid-cols-2 gap-3">
                    <MoneyInput label={t('catalog.rate.amount')} required value={form.data.amount} error={form.errors.amount} onChange={(v) => form.setData('amount', v)} />
                    <DateInput label={t('catalog.rate.from')} required value={form.data.effective_from} error={form.errors.effective_from} onChange={(v) => form.setData('effective_from', v)} />
                </div>
                <Input label={t('catalog.rate.reason')} value={form.data.reason} error={form.errors.reason} onChange={(e) => form.setData('reason', e.target.value)} labelAside={t('catalog.optional')} />
                <p className="rounded-xl bg-accent-soft px-3 py-2 text-[13px] text-accent">{t('catalog.rate.autoClose')}</p>
            </FormModal>

            <FormModal open={correct !== null} onClose={() => setCorrect(null)} title={t('catalog.rate.correct')} description={t('catalog.rate.correctHint')} busy={fix.processing}
                onSubmit={() => correct && fix.put(`/fees/rates/${correct.id}`, { preserveScroll: true, onSuccess: () => setCorrect(null) })}>
                <MoneyInput label={t('catalog.rate.amount')} required value={fix.data.amount} error={fix.errors.amount} onChange={(v) => fix.setData('amount', v)} />
                <Input label={t('catalog.rate.reason')} value={fix.data.reason} error={fix.errors.reason} onChange={(e) => fix.setData('reason', e.target.value)} labelAside={t('catalog.optional')} />
            </FormModal>
        </AppLayout>
    );
}
