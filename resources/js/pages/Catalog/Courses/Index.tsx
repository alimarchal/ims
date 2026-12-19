import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Badge, Button, Input, Switch } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { FormModal, nm, useDeleter } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Course { id: string; code: string; name: string; name_ur: string | null; credit_hours: number; is_active: boolean; programs_count: number }
interface Props { courses: { data: Course[]; meta: PageMeta }; can: { manage: boolean } }
const BLANK = { code: '', name: '', name_ur: '', credit_hours: '40', is_active: true };

export default function CoursesIndex({ courses, can }: Props) {
    const { t, isRtl } = useT();
    const list = useInertiaList({ only: ['courses'], defaults: { sort: 'name' } });
    const del = useDeleter();
    const [editing, setEditing] = useState<Course | 'new' | null>(null);
    const form = useForm(BLANK);
    const open = (c: Course | 'new') => {
        form.clearErrors();
        form.setData(c === 'new' ? BLANK : { code: c.code, name: c.name, name_ur: c.name_ur ?? '', credit_hours: String(c.credit_hours), is_active: c.is_active });
        setEditing(c);
    };
    const save = () => {
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') form.post('/academics/courses', opts);
        else if (editing) form.put(`/academics/courses/${editing.id}`, opts);
    };

    const filters: FilterDef[] = [
        { key: 'q', label: t('catalog.search'), type: 'text' },
        { key: 'status', label: t('catalog.status'), type: 'select', options: [{ value: 'active', label: t('catalog.active') }, { value: 'inactive', label: t('catalog.inactive') }] },
    ];
    const columns: DataListColumn<Course>[] = [
        { key: 'name', header: t('catalog.course.name'), sortKey: 'name', card: 'title', required: true, cell: (c) => <span className="font-medium text-ink">{nm(c, isRtl)}</span>, value: (c) => c.name },
        { key: 'code', header: t('catalog.code'), sortKey: 'code', card: 'subtitle', cell: (c) => <span className="ltr-iso">{c.code}</span>, value: (c) => c.code },
        { key: 'hours', header: t('catalog.course.hours'), sortKey: 'credit_hours', align: 'end', cell: (c) => <span className="tabular-nums">{c.credit_hours}</span>, value: (c) => c.credit_hours },
        { key: 'programs', header: t('catalog.course.programs'), align: 'end', show: 'lg', cell: (c) => <span className="tabular-nums">{c.programs_count}</span>, value: (c) => c.programs_count },
        { key: 'status', header: t('catalog.status'), card: 'badge', cell: (c) => <Badge tone={c.is_active ? 'success' : 'neutral'}>{c.is_active ? t('catalog.active') : t('catalog.inactive')}</Badge> },
    ];

    return (
        <AppLayout title={t('catalog.courses')} subtitle={t('catalog.courses.hint')} actions={can.manage ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => open('new')} data-testid="new-course">{t('catalog.course.new')}</Button> : null}>
            <DataList
                id="catalog-courses" title={t('catalog.courses')} list={list} rows={courses.data} meta={courses.meta} rowKey={(c) => c.id}
                searchKey="q" searchPlaceholder={t('catalog.course.searchHint')} filters={filters} columns={columns}
                onRowClick={can.manage ? (c) => open(c) : undefined}
                rowActions={can.manage ? (c) => [
                    { key: 'edit', label: t('common.edit'), onClick: () => open(c) },
                    { key: 'del', label: t('common.delete'), danger: true, onClick: () => void del(`/academics/courses/${c.id}`, c.name) },
                ] : undefined}
                emptyTitle={t('catalog.course.empty')} emptyDescription={t('catalog.course.emptyHint')}
                emptyAction={can.manage ? <Button variant="primary" onClick={() => open('new')}>{t('catalog.course.new')}</Button> : null}
            />
            <FormModal open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? t('catalog.course.new') : t('catalog.course.edit')} onSubmit={save} busy={form.processing}>
                <Input label={t('catalog.course.name')} required data-autofocus value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                <Input label={t('catalog.nameUr')} dir="rtl" lang="ur" value={form.data.name_ur} error={form.errors.name_ur} onChange={(e) => form.setData('name_ur', e.target.value)} />
                <div className="grid grid-cols-2 gap-3">
                    <Input label={t('catalog.code')} required dir="ltr" value={form.data.code} error={form.errors.code} hint={t('catalog.codeHint')} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} />
                    <Input label={t('catalog.course.hours')} required type="number" min={1} value={form.data.credit_hours} error={form.errors.credit_hours} onChange={(e) => form.setData('credit_hours', e.target.value)} />
                </div>
                <Switch label={t('catalog.active')} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
            </FormModal>
        </AppLayout>
    );
}
