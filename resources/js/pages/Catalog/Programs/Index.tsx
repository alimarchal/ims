import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Badge, Button, Input, Select } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { FormModal, activeAction, kindKey, nm, nvqfOptions, statusFilter, useActivator } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Program { id: string; code: string; name: string; name_ur: string | null; kind: string; duration_months: number | null; is_active: boolean; courses_count: number; category: string | null; nvqf_level: number | null }
interface Props { programs: { data: Program[]; meta: PageMeta }; kinds: string[]; categories: { value: string; label: string }[]; can: { manage: boolean } }
const BLANK = { code: '', name: '', name_ur: '', kind: 'diploma', duration_months: '', category: 'computer', nvqf_level: '', note: '' };

export default function ProgramsIndex({ programs, kinds, categories, can }: Props) {
    const { t, isRtl } = useT();
    const list = useInertiaList({ only: ['programs'], defaults: { sort: 'name' } });
    const toggle = useActivator();
    const [open, setOpen] = useState(false);
    const form = useForm(BLANK);
    const kindOpts = kinds.map((k) => ({ value: k, label: t(kindKey('catalog.kind', k)) }));

    const filters: FilterDef[] = [
        { key: 'q', label: t('catalog.search'), type: 'text' },
        { key: 'kind', label: t('catalog.program.kind'), type: 'multiselect', options: kindOpts },
        { key: 'category', label: t('catalog.program.category'), type: 'multiselect', options: categories },
        { key: 'nvqf', label: t('catalog.nvqf'), type: 'multiselect', options: nvqfOptions() },
        statusFilter(),
    ];
    const columns: DataListColumn<Program>[] = [
        { key: 'name', header: t('catalog.program.name'), sortKey: 'name', card: 'title', required: true, cell: (p) => <span className="font-medium text-ink">{nm(p, isRtl)}</span>, value: (p) => p.name },
        { key: 'code', header: t('catalog.code'), sortKey: 'code', card: 'subtitle', cell: (p) => <span className="ltr-iso">{p.code}</span>, value: (p) => p.code },
        { key: 'kind', header: t('catalog.program.kind'), cell: (p) => t(kindKey('catalog.kind', p.kind)), value: (p) => p.kind },
        { key: 'category', header: t('catalog.program.category'), show: 'lg', cell: (p) => categories.find((c) => c.value === p.category)?.label ?? '—', value: (p) => categories.find((c) => c.value === p.category)?.label },
        { key: 'nvqf', header: t('catalog.nvqf'), align: 'end', show: 'xl', cell: (p) => <span className="tabular-nums">{p.nvqf_level ?? '—'}</span>, value: (p) => p.nvqf_level },
        { key: 'courses', header: t('catalog.program.courses'), align: 'end', cell: (p) => <span className="tabular-nums">{p.courses_count}</span>, value: (p) => p.courses_count },
        { key: 'months', header: t('catalog.program.duration'), sortKey: 'duration_months', align: 'end', show: 'lg', cell: (p) => <span className="tabular-nums">{p.duration_months ?? '—'}</span>, value: (p) => p.duration_months },
        { key: 'status', header: t('catalog.status'), card: 'badge', cell: (p) => <Badge tone={p.is_active ? 'success' : 'neutral'}>{p.is_active ? t('catalog.active') : t('catalog.inactive')}</Badge> },
    ];
    const create = () => {
        form.transform((d) => ({ ...d, duration_months: d.duration_months || null, nvqf_level: d.nvqf_level || null, note: d.note || null }));
        form.post('/academics/programs', { onSuccess: () => setOpen(false) });
    };

    return (
        <AppLayout title={t('catalog.programs')} subtitle={t('catalog.programs.hint')} actions={can.manage ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => { form.reset(); form.clearErrors(); setOpen(true); }} data-testid="new-program">{t('catalog.program.new')}</Button> : null}>
            <DataList
                id="catalog-programs" title={t('catalog.programs')} list={list} rows={programs.data} meta={programs.meta} rowKey={(p) => p.id} rowHref={(p) => `/academics/programs/${p.id}`}
                searchKey="q" searchPlaceholder={t('catalog.program.searchHint')} filters={filters} columns={columns}
                rowActions={(p) => [
                    { key: 'open', label: t('catalog.program.openOrder'), href: `/academics/programs/${p.id}` },
                    { ...activeAction(p.is_active, () => void toggle(`/academics/programs/${p.id}`, p.name, p.is_active)), hidden: !can.manage },
                ]}
                emptyTitle={t('catalog.program.empty')} emptyDescription={t('catalog.program.emptyHint')}
                emptyAction={can.manage ? <Button variant="primary" onClick={() => setOpen(true)}>{t('catalog.program.new')}</Button> : null}
            />
            <FormModal open={open} onClose={() => setOpen(false)} title={t('catalog.program.new')} description={t('catalog.program.newHint')} onSubmit={create} busy={form.processing} size="lg">
                <Input label={t('catalog.program.name')} required data-autofocus value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                <Input label={t('catalog.nameUr')} dir="rtl" lang="ur" value={form.data.name_ur} error={form.errors.name_ur} onChange={(e) => form.setData('name_ur', e.target.value)} />
                <div className="grid grid-cols-2 gap-3">
                    <Input label={t('catalog.code')} required dir="ltr" value={form.data.code} error={form.errors.code} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} />
                    <Input label={t('catalog.program.duration')} type="number" min={1} max={60} value={form.data.duration_months} error={form.errors.duration_months} onChange={(e) => form.setData('duration_months', e.target.value)} />
                </div>
                <div className="grid gap-3 sm:grid-cols-3">
                    <Select label={t('catalog.program.kind')} required value={form.data.kind} options={kindOpts} error={form.errors.kind} onChange={(e) => form.setData('kind', e.target.value)} />
                    <Select label={t('catalog.program.category')} value={form.data.category} options={categories} error={form.errors.category} onChange={(e) => form.setData('category', e.target.value)} />
                    <Select label={t('catalog.nvqf')} placeholder={t('catalog.none')} value={form.data.nvqf_level} options={nvqfOptions()} error={form.errors.nvqf_level} onChange={(e) => form.setData('nvqf_level', e.target.value)} />
                </div>
                <Input label={t('catalog.program.note')} labelAside={t('catalog.optional')} maxLength={255} value={form.data.note} error={form.errors.note} onChange={(e) => form.setData('note', e.target.value)} />
            </FormModal>
        </AppLayout>
    );
}
