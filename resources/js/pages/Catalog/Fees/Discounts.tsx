import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Badge, Button, Checkbox, Input, Select, Switch } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { DateInput, MoneyInput, PercentInput } from '@/components/form';
import { FormModal, Money, activeAction, kindKey, statusFilter, useActivator } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Scheme { id: string; code: string; name: string; type: string; value: string; valid_from: string | null; valid_to: string | null; coupon_code: string | null; max_redemptions: number | null; redemptions: number; requires_approval: boolean; is_active: boolean; fee_kinds: string[] }
interface Props { schemes: { data: Scheme[]; meta: PageMeta }; kinds: string[]; can: { manage: boolean } }
const BLANK = { code: '', name: '', type: 'percent', value: '', valid_from: '', valid_to: '', coupon_code: '', max_redemptions: '', requires_approval: false, is_active: true, fee_kinds: ['tuition'] as string[] };

export default function Discounts({ schemes, kinds, can }: Props) {
    const { t } = useT();
    const list = useInertiaList({ only: ['schemes'], defaults: { sort: 'name' } });
    const toggle = useActivator();
    const [editing, setEditing] = useState<Scheme | 'new' | null>(null);
    const form = useForm(BLANK);
    const open = (s: Scheme | 'new') => {
        form.clearErrors();
        form.setData(s === 'new' ? BLANK : { code: s.code, name: s.name, type: s.type, value: String(Number(s.value)), valid_from: s.valid_from ?? '', valid_to: s.valid_to ?? '', coupon_code: s.coupon_code ?? '', max_redemptions: s.max_redemptions ? String(s.max_redemptions) : '', requires_approval: s.requires_approval, is_active: s.is_active, fee_kinds: s.fee_kinds });
        setEditing(s);
    };
    const save = () => {
        form.transform((d) => ({ ...d, valid_from: d.valid_from || null, valid_to: d.valid_to || null, coupon_code: d.coupon_code || null, max_redemptions: d.max_redemptions || null }));
        const o = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') form.post('/fees/discounts', o); else if (editing) form.put(`/fees/discounts/${editing.id}`, o);
    };
    const filters: FilterDef[] = [
        { key: 'q', label: t('catalog.search'), type: 'text' },
        { key: 'type', label: t('catalog.disc.type'), type: 'multiselect', options: ['percent', 'flat'].map((v) => ({ value: v, label: t(kindKey('catalog.valueType', v)) })) },
        { key: 'kind', label: t('catalog.disc.appliesTo'), type: 'multiselect', options: kinds.map((k) => ({ value: k, label: t(`catalog.feeKind.${k}` as MessageKey) })) },
        { key: 'validity', label: t('catalog.disc.valid'), type: 'select', options: [{ value: 'running', label: t('catalog.disc.running') }, { value: 'upcoming', label: t('catalog.disc.upcoming') }, { value: 'expired', label: t('catalog.disc.expired') }] },
        statusFilter(),
        { key: 'coupon', label: t('catalog.disc.onlyCoupon'), type: 'boolean' },
        { key: 'approval', label: t('catalog.disc.approval'), type: 'boolean' },
    ];
    const columns: DataListColumn<Scheme>[] = [
        { key: 'name', header: t('catalog.disc.name'), sortKey: 'name', card: 'title', required: true, cell: (s) => <span className="font-medium text-ink">{s.name}</span>, value: (s) => s.name },
        { key: 'value', header: t('catalog.disc.value'), sortKey: 'value', card: 'subtitle', cell: (s) => (s.type === 'percent' ? <span className="tabular-nums">{Number(s.value)}%</span> : <Money value={s.value} />), value: (s) => (s.type === 'percent' ? `${Number(s.value)}%` : s.value) },
        { key: 'coupon', header: t('catalog.disc.coupon'), cell: (s) => (s.coupon_code ? <span className="ltr-iso font-mono text-[13px]">{s.coupon_code}</span> : '—'), value: (s) => s.coupon_code },
        { key: 'valid', header: t('catalog.disc.valid'), sortKey: 'valid_to', show: 'lg', cell: (s) => (s.valid_from || s.valid_to ? `${s.valid_from ? formatDate(s.valid_from) : '…'} → ${s.valid_to ? formatDate(s.valid_to) : '…'}` : t('catalog.disc.always')), value: (s) => `${s.valid_from ?? ''} ${s.valid_to ?? ''}` },
        { key: 'used', header: t('catalog.disc.used'), align: 'end', cell: (s) => <span className="tabular-nums">{s.redemptions}{s.max_redemptions ? ` / ${s.max_redemptions}` : ''}</span>, value: (s) => s.redemptions },
        { key: 'flags', header: t('catalog.status'), card: 'badge', cell: (s) => <span className="flex flex-wrap gap-1"><Badge tone={s.is_active ? 'success' : 'neutral'}>{s.is_active ? t('catalog.active') : t('catalog.inactive')}</Badge>{s.requires_approval ? <Badge tone="warning">{t('catalog.disc.approval')}</Badge> : null}</span> },
    ];
    const toggleKind = (k: string, on: boolean) => form.setData('fee_kinds', on ? [...form.data.fee_kinds, k] : form.data.fee_kinds.filter((x) => x !== k));

    return (
        <AppLayout title={t('catalog.discounts')} subtitle={t('catalog.discounts.hint')} actions={can.manage ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => open('new')} data-testid="new-discount">{t('catalog.disc.new')}</Button> : null}>
            <DataList
                id="catalog-discounts" title={t('catalog.discounts')} list={list} rows={schemes.data} meta={schemes.meta} rowKey={(s) => s.id}
                searchKey="q" searchPlaceholder={t('catalog.disc.searchHint')} filters={filters} columns={columns}
                onRowClick={can.manage ? (s) => open(s) : undefined}
                rowActions={can.manage ? (s) => [{ key: 'edit', label: t('common.edit'), onClick: () => open(s) }, activeAction(s.is_active, () => void toggle(`/fees/discounts/${s.id}`, s.name, s.is_active))] : undefined}
                emptyTitle={t('catalog.disc.empty')} emptyDescription={t('catalog.disc.emptyHint')}
                emptyAction={can.manage ? <Button variant="primary" onClick={() => open('new')}>{t('catalog.disc.new')}</Button> : null}
            />
            <FormModal open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? t('catalog.disc.new') : t('catalog.disc.edit')} onSubmit={save} busy={form.processing} size="lg">
                <div className="grid gap-3 sm:grid-cols-2">
                    <Input label={t('catalog.disc.name')} required data-autofocus value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <Input label={t('catalog.code')} required dir="ltr" value={form.data.code} error={form.errors.code} hint={t('catalog.codeHintLower')} onChange={(e) => form.setData('code', e.target.value.toLowerCase())} />
                    <Select label={t('catalog.disc.type')} value={form.data.type} options={['percent', 'flat'].map((v) => ({ value: v, label: t(kindKey('catalog.valueType', v)) }))} onChange={(e) => form.setData('type', e.target.value)} />
                    {form.data.type === 'percent'
                        ? <PercentInput label={t('catalog.disc.value')} required value={form.data.value} error={form.errors.value} onChange={(v) => form.setData('value', v)} />
                        : <MoneyInput label={t('catalog.disc.value')} required value={form.data.value} error={form.errors.value} onChange={(v) => form.setData('value', v)} />}
                    <DateInput label={t('catalog.disc.from')} value={form.data.valid_from} error={form.errors.valid_from} labelAside={t('catalog.optional')} onChange={(v) => form.setData('valid_from', v)} />
                    <DateInput label={t('catalog.disc.to')} value={form.data.valid_to} error={form.errors.valid_to} labelAside={t('catalog.optional')} onChange={(v) => form.setData('valid_to', v)} />
                    <Input label={t('catalog.disc.coupon')} dir="ltr" value={form.data.coupon_code} error={form.errors.coupon_code} labelAside={t('catalog.optional')} onChange={(e) => form.setData('coupon_code', e.target.value.toUpperCase())} />
                    <Input label={t('catalog.disc.cap')} type="number" min={1} value={form.data.max_redemptions} error={form.errors.max_redemptions} labelAside={t('catalog.optional')} onChange={(e) => form.setData('max_redemptions', e.target.value)} />
                </div>
                <fieldset>
                    <legend className="mb-1 text-[13px] font-medium text-ink-2">{t('catalog.disc.appliesTo')}</legend>
                    <div className="grid grid-cols-2 gap-x-3 sm:grid-cols-3">{kinds.map((k) => <Checkbox key={k} label={t(`catalog.feeKind.${k}` as MessageKey)} checked={form.data.fee_kinds.includes(k)} onChange={(e) => toggleKind(k, e.target.checked)} />)}</div>
                    {form.errors.fee_kinds ? <p className="text-[12px] text-danger" role="alert">{form.errors.fee_kinds}</p> : null}
                </fieldset>
                <Switch label={t('catalog.disc.approval')} description={t('catalog.disc.approvalHint')} checked={form.data.requires_approval} onChange={(v) => form.setData('requires_approval', v)} />
                <Switch label={t('catalog.active')} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
            </FormModal>
        </AppLayout>
    );
}
