import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Badge, Button, Card, EmptyState, Input, Select, Switch, Tabs } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { DateInput, MoneyInput, PercentInput } from '@/components/form';
import { ActiveBadge, FormModal, Money, activeAction, kindKey, nm, statusFilter, useActivator } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, isoDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface FeeType { id: string; code: string; name: string; name_ur: string | null; kind: string; income_account_role: string | null; sort: number; is_active: boolean; rates_count: number }
interface Late { id: string; fee_type: string | null; fee_type_id: string; branch: { id: string; name: string } | null; grace_days: number; type: string; value: string; cap: string | null; effective_from: string; effective_to: string | null; status: 'past' | 'current' | 'scheduled' }
interface Props { types: { data: FeeType[]; meta: PageMeta }; fines: { id: string; name: string }[]; late_rules: Late[]; kinds: string[]; discount_types: string[]; branches: { id: string; name: string }[]; can: { manage: boolean; all_branches: boolean } }
const BLANK_T = { code: '', name: '', name_ur: '', kind: 'other', income_account_role: '', is_active: true };
const BLANK_L = { fee_type_id: '', branch_id: '', grace_days: '5', type: 'flat', value: '', cap: '', effective_from: '' };

export default function FeeTypes({ types, fines, late_rules, kinds, discount_types, branches, can }: Props) {
    const { t, isRtl } = useT();
    const toggle = useActivator();
    const list = useInertiaList({ only: ['types'], defaults: { sort: 'sort' } });
    const [tab, setTab] = useState<'types' | 'late'>('types');
    const [editing, setEditing] = useState<FeeType | 'new' | null>(null);
    const [lateOpen, setLateOpen] = useState(false);
    const tf = useForm(BLANK_T);
    const lf = useForm(BLANK_L);
    const kindOpts = kinds.map((k) => ({ value: k, label: t(`catalog.feeKind.${k}` as MessageKey) }));
    const filters: FilterDef[] = [
        { key: 'q', label: t('catalog.search'), type: 'text' },
        { key: 'kind', label: t('catalog.type.kind'), type: 'multiselect', options: kindOpts },
        statusFilter(),
    ];
    const columns: DataListColumn<FeeType>[] = [
        { key: 'name', header: t('catalog.type.name'), sortKey: 'name', card: 'title', required: true, cell: (x) => <span className="font-medium text-ink">{nm(x, isRtl)}</span>, value: (x) => x.name },
        { key: 'code', header: t('catalog.code'), sortKey: 'code', card: 'subtitle', cell: (x) => <span className="ltr-iso">{x.code}</span>, value: (x) => x.code },
        { key: 'kind', header: t('catalog.type.kind'), sortKey: 'kind', cell: (x) => <Badge>{t(`catalog.feeKind.${x.kind}` as MessageKey)}</Badge>, value: (x) => x.kind },
        { key: 'rates', header: t('catalog.type.rates'), align: 'end', cell: (x) => <span className="tabular-nums">{x.rates_count}</span>, value: (x) => x.rates_count },
        { key: 'status', header: t('catalog.status'), card: 'badge', cell: (x) => <ActiveBadge active={x.is_active} />, value: (x) => (x.is_active ? t('catalog.active') : t('catalog.inactive')) },
    ];

    const openType = (x: FeeType | 'new') => { tf.clearErrors(); tf.setData(x === 'new' ? BLANK_T : { code: x.code, name: x.name, name_ur: x.name_ur ?? '', kind: x.kind, income_account_role: x.income_account_role ?? '', is_active: x.is_active }); setEditing(x); };
    const saveType = () => {
        const o = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') tf.post('/fees/types', o); else if (editing) tf.put(`/fees/types/${editing.id}`, o);
    };
    const saveLate = () => {
        lf.transform((d) => ({ ...d, branch_id: d.branch_id || null, cap: d.cap || null }));
        lf.post('/fees/late-fee-rules', { preserveScroll: true, onSuccess: () => setLateOpen(false) });
    };
    const lateTone = { past: 'neutral', current: 'success', scheduled: 'info' } as const;

    return (
        <AppLayout
            title={t('catalog.types')} subtitle={t('catalog.types.hint')}
            actions={can.manage ? (tab === 'types'
                ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => openType('new')} data-testid="new-type">{t('catalog.type.new')}</Button>
                : <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => { lf.clearErrors(); lf.setData({ ...BLANK_L, fee_type_id: fines[0]?.id ?? '', effective_from: isoDate(new Date()) }); setLateOpen(true); }} data-testid="new-late">{t('catalog.late.new')}</Button>) : null}
        >
            <Tabs label={t('catalog.types')} value={tab} onChange={setTab} className="mb-4" tabs={[{ key: 'types', label: t('catalog.type.tab'), count: types.meta.total }, { key: 'late', label: t('catalog.late.tab'), count: late_rules.length }]} />
            {tab === 'types' ? (
                <DataList
                    id="fee-types" title={t('catalog.types')} list={list} rows={types.data} meta={types.meta} rowKey={(x) => x.id} searchKey="q" searchPlaceholder={t('catalog.type.searchHint')}
                    filters={filters} columns={columns} onRowClick={can.manage ? (x) => openType(x) : undefined}
                    rowActions={can.manage ? (x) => [{ key: 'edit', label: t('common.edit'), onClick: () => openType(x) }, activeAction(x.is_active, () => void toggle(`/fees/types/${x.id}`, x.name, x.is_active, t('catalog.deactivate.feeType')))] : undefined}
                    emptyTitle={t('catalog.type.empty')} emptyDescription={t('catalog.type.emptyHint')} emptyAction={can.manage ? <Button variant="primary" onClick={() => openType('new')}>{t('catalog.type.new')}</Button> : null}
                />
            ) : late_rules.length === 0 ? (
                <Card><EmptyState title={t('catalog.late.empty')} description={t('catalog.late.emptyHint')} /></Card>
            ) : (
                <ul className="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                    {late_rules.map((r) => (
                        <li key={r.id}>
                            <Card className="h-full">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-semibold text-ink">{r.fee_type}</span>
                                    <Badge tone={lateTone[r.status]}>{t(`catalog.rate.${r.status}` as MessageKey)}</Badge>
                                    <Badge>{r.branch?.name ?? t('catalog.cal.allBranches')}</Badge>
                                </div>
                                <p className="mt-1 text-[14px] text-ink-2">
                                    {r.type === 'percent' ? `${Number(r.value)}%` : <Money value={r.value} />} {t('catalog.late.after', { n: r.grace_days })}{r.cap ? <> · {t('catalog.late.cap')} <Money value={r.cap} /></> : null}
                                </p>
                                <p className="text-[13px] text-ink-3">{formatDate(r.effective_from)} → {r.effective_to ? formatDate(r.effective_to) : t('catalog.rate.openEnded')}</p>
                            </Card>
                        </li>
                    ))}
                </ul>
            )}

            <FormModal open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? t('catalog.type.new') : t('catalog.type.edit')} onSubmit={saveType} busy={tf.processing}>
                <Input label={t('catalog.type.name')} required data-autofocus value={tf.data.name} error={tf.errors.name} onChange={(e) => tf.setData('name', e.target.value)} />
                <Input label={t('catalog.nameUr')} dir="rtl" lang="ur" value={tf.data.name_ur} error={tf.errors.name_ur} onChange={(e) => tf.setData('name_ur', e.target.value)} />
                <div className="grid grid-cols-2 gap-3">
                    <Input label={t('catalog.code')} required dir="ltr" value={tf.data.code} error={tf.errors.code} hint={t('catalog.codeHintLower')} onChange={(e) => tf.setData('code', e.target.value.toLowerCase())} />
                    <Select label={t('catalog.type.kind')} value={tf.data.kind} options={kindOpts} onChange={(e) => tf.setData('kind', e.target.value)} />
                </div>
                <Switch label={t('catalog.active')} checked={tf.data.is_active} onChange={(v) => tf.setData('is_active', v)} />
            </FormModal>
            <FormModal open={lateOpen} onClose={() => setLateOpen(false)} title={t('catalog.late.new')} description={t('catalog.late.newHint')} onSubmit={saveLate} busy={lf.processing}>
                {fines.length === 0 ? <p className="rounded-xl bg-warning-soft px-3 py-2 text-[13px] text-warning">{t('catalog.late.needFine')}</p> : null}
                <Select label={t('catalog.late.feeType')} required value={lf.data.fee_type_id} error={lf.errors.fee_type_id} options={fines.map((f) => ({ value: f.id, label: f.name }))} onChange={(e) => lf.setData('fee_type_id', e.target.value)} />
                <div className="grid grid-cols-2 gap-3">
                    <Select label={t('catalog.late.type')} value={lf.data.type} options={discount_types.map((d) => ({ value: d, label: t(kindKey('catalog.valueType', d)) }))} onChange={(e) => lf.setData('type', e.target.value)} />
                    {lf.data.type === 'percent'
                        ? <PercentInput label={t('catalog.late.value')} required value={lf.data.value} error={lf.errors.value} onChange={(v) => lf.setData('value', v)} />
                        : <MoneyInput label={t('catalog.late.value')} required value={lf.data.value} error={lf.errors.value} onChange={(v) => lf.setData('value', v)} />}
                </div>
                <div className="grid grid-cols-2 gap-3">
                    <Input label={t('catalog.late.grace')} required type="number" min={0} max={365} value={lf.data.grace_days} error={lf.errors.grace_days} onChange={(e) => lf.setData('grace_days', e.target.value)} />
                    <MoneyInput label={t('catalog.late.cap')} value={lf.data.cap} error={lf.errors.cap} labelAside={t('catalog.optional')} onChange={(v) => lf.setData('cap', v)} />
                </div>
                <DateInput label={t('catalog.rate.from')} required value={lf.data.effective_from} error={lf.errors.effective_from} onChange={(v) => lf.setData('effective_from', v)} />
                {can.all_branches ? <Select label={t('catalog.rate.branch')} placeholder={t('catalog.cal.allBranches')} value={lf.data.branch_id} options={branches.map((b) => ({ value: b.id, label: b.name }))} onChange={(e) => lf.setData('branch_id', e.target.value)} /> : null}
            </FormModal>
        </AppLayout>
    );
}
