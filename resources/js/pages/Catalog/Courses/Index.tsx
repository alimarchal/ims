import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Badge, Button, Input, Select, Switch } from '@/components/ui';
import { MoneyInput } from '@/components/form';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { FormModal, nm, useDeleter } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Teacher { id: string; name?: string | null; role: string | null }
interface Course {
    id: string; code: string; name: string; name_ur: string | null; credit_hours: number; is_active: boolean; programs_count: number;
    category: string; duration_value: number | null; duration_unit: string | null; hours_per_day: string | null; room_kind: string | null; teachers: Teacher[];
}
interface Opt { value: string; label: string }
interface Props { courses: { data: Course[]; meta: PageMeta }; options: { categories: Opt[]; units: Opt[]; room_kinds: Opt[]; teachers: Opt[] }; can: { manage: boolean } }
const BLANK = {
    code: '', name: '', name_ur: '', credit_hours: '40', is_active: true, category: 'computer', length: 'hours' as 'hours' | 'fixed',
    duration_value: '', duration_unit: 'days', hours_per_day: '', room_kind: '', teachers: [] as { id: string; role: string }[], tuition_amount: '',
};

export default function CoursesIndex({ courses, options, can }: Props) {
    const { t, isRtl } = useT();
    const list = useInertiaList({ only: ['courses'], defaults: { sort: 'name' } });
    const del = useDeleter();
    const [editing, setEditing] = useState<Course | 'new' | null>(null);
    const form = useForm(BLANK);
    const open = (c: Course | 'new') => {
        form.clearErrors();
        form.setData(c === 'new' ? BLANK : {
            code: c.code, name: c.name, name_ur: c.name_ur ?? '', credit_hours: String(c.credit_hours), is_active: c.is_active, category: c.category,
            length: c.duration_value ? 'fixed' : 'hours', duration_value: c.duration_value ? String(c.duration_value) : '', duration_unit: c.duration_unit ?? 'days',
            hours_per_day: c.hours_per_day ?? '', room_kind: c.room_kind ?? '', teachers: c.teachers.filter((x) => x.id).map((x) => ({ id: x.id, role: x.role ?? '' })), tuition_amount: '',
        });
        setMore(c !== 'new' && Boolean(c.hours_per_day || c.room_kind || c.teachers.length));
        setEditing(c);
    };
    const [more, setMore] = useState(false);
    const save = () => {
        form.transform((d) => ({
            ...d, duration_value: d.length === 'fixed' && d.duration_value ? Number(d.duration_value) : null, duration_unit: d.length === 'fixed' && d.duration_value ? d.duration_unit : null,
            hours_per_day: d.hours_per_day || null, room_kind: d.room_kind || null, tuition_amount: d.tuition_amount || null,
        }));
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') form.post('/academics/courses', opts);
        else if (editing) form.put(`/academics/courses/${editing.id}`, opts);
    };

    const catLabel = (v: string) => options.categories.find((o) => o.value === v)?.label ?? v;
    const unitLabel = (v: string | null) => options.units.find((o) => o.value === v)?.label ?? '';
    const filters: FilterDef[] = [
        { key: 'q', label: t('catalog.search'), type: 'text' },
        { key: 'category', label: t('catalog.course.category'), type: 'select', options: options.categories },
        { key: 'status', label: t('catalog.status'), type: 'select', options: [{ value: 'active', label: t('catalog.active') }, { value: 'inactive', label: t('catalog.inactive') }] },
    ];
    const columns: DataListColumn<Course>[] = [
        { key: 'name', header: t('catalog.course.name'), sortKey: 'name', card: 'title', required: true, cell: (c) => <span className="font-medium text-ink">{nm(c, isRtl)}</span>, value: (c) => c.name },
        { key: 'code', header: t('catalog.code'), sortKey: 'code', card: 'subtitle', cell: (c) => <span className="ltr-iso">{c.code}</span>, value: (c) => c.code },
        { key: 'category', header: t('catalog.course.category'), show: 'lg', cell: (c) => catLabel(c.category), value: (c) => catLabel(c.category) },
        { key: 'hours', header: t('catalog.course.length'), sortKey: 'credit_hours', align: 'end',
            cell: (c) => <span className="tabular-nums">{c.duration_value ? `${c.duration_value} ${unitLabel(c.duration_unit)}` : t('catalog.hoursN', { n: c.credit_hours })}</span>,
            value: (c) => (c.duration_value ? `${c.duration_value} ${c.duration_unit}` : c.credit_hours) },
        { key: 'teachers', header: t('catalog.course.teachers'), show: 'lg', cell: (c) => <span className="text-ink-2">{c.teachers.map((x) => x.name).join(', ') || '—'}</span>, value: (c) => c.teachers.map((x) => x.name).join(', ') },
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
                    <Select label={t('catalog.course.category')} value={form.data.category} options={options.categories} error={form.errors.category} onChange={(e) => form.setData('category', e.target.value)} />
                </div>
                <SegmentedLength t={t} value={form.data.length} onChange={(v) => form.setData('length', v)} />
                {form.data.length === 'hours' ? (
                    <Input label={t('catalog.course.hours')} required type="number" min={1} value={form.data.credit_hours} error={form.errors.credit_hours} hint={t('catalog.course.hoursHint')} onChange={(e) => form.setData('credit_hours', e.target.value)} />
                ) : (
                    <div className="grid grid-cols-2 gap-3" data-testid="fixed-length">
                        <Input label={t('catalog.course.length')} required type="number" min={1} max={400} value={form.data.duration_value} error={form.errors.duration_value} onChange={(e) => form.setData('duration_value', e.target.value)} />
                        <Select label={t('catalog.course.unit')} value={form.data.duration_unit} options={options.units} error={form.errors.duration_unit} onChange={(e) => form.setData('duration_unit', e.target.value)} />
                    </div>
                )}
                {editing === 'new' ? (
                    <MoneyInput label={t('catalog.course.price')} value={form.data.tuition_amount} error={form.errors.tuition_amount} hint={t('catalog.course.priceHint')} onChange={(v) => form.setData('tuition_amount', v)} />
                ) : null}
                {!more ? (
                    <button type="button" className="min-h-11 self-start text-[14px] font-medium text-accent" onClick={() => setMore(true)} data-testid="course-more">{t('catalog.course.more')}</button>
                ) : (
                    <div className="flex flex-col gap-3 rounded-xl border border-line p-3">
                        <div className="grid grid-cols-2 gap-3">
                            <Input label={t('catalog.course.dailyHours')} type="number" step="0.5" min={0.5} max={12} value={form.data.hours_per_day} error={form.errors.hours_per_day} hint={t('catalog.course.dailyHoursHint')} onChange={(e) => form.setData('hours_per_day', e.target.value)} />
                            <Select label={t('catalog.course.roomKind')} value={form.data.room_kind} placeholder={t('catalog.course.anyRoom')} options={options.room_kinds} error={form.errors.room_kind} onChange={(e) => form.setData('room_kind', e.target.value)} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <span className="text-[13px] font-medium text-ink-2">{t('catalog.course.teachers')}</span>
                            {form.data.teachers.map((tc, i) => (
                                <div key={i} className="grid grid-cols-[1fr_8rem_auto] items-end gap-2">
                                    <Select label={i === 0 ? t('catalog.course.lead') : t('catalog.course.coTeacher')} value={tc.id} options={options.teachers} placeholder={t('catalog.choose')}
                                        onChange={(e) => form.setData('teachers', form.data.teachers.map((x, j) => (j === i ? { ...x, id: e.target.value } : x)))} />
                                    <Input label={t('catalog.course.role')} value={tc.role} placeholder={i === 0 ? 'Theory' : 'Practical'} onChange={(e) => form.setData('teachers', form.data.teachers.map((x, j) => (j === i ? { ...x, role: e.target.value } : x)))} />
                                    <Button variant="ghost" onClick={() => form.setData('teachers', form.data.teachers.filter((_, j) => j !== i))}>{t('common.remove')}</Button>
                                </div>
                            ))}
                            {form.errors.teachers ? <p className="text-[13px] text-danger">{form.errors.teachers}</p> : null}
                            {form.data.teachers.length < 5 && options.teachers.length ? (
                                <Button variant="secondary" className="self-start" onClick={() => form.setData('teachers', [...form.data.teachers, { id: '', role: '' }])}>{t('catalog.course.addTeacher')}</Button>
                            ) : null}
                        </div>
                    </div>
                )}
                <Switch label={t('catalog.active')} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
            </FormModal>
        </AppLayout>
    );
}

function SegmentedLength({ t, value, onChange }: { t: ReturnType<typeof useT>['t']; value: 'hours' | 'fixed'; onChange: (v: 'hours' | 'fixed') => void }) {
    return (
        <div role="radiogroup" aria-label={t('catalog.course.lengthMode')} className="grid grid-cols-2 gap-1 rounded-xl bg-active p-1">
            {(['hours', 'fixed'] as const).map((v) => (
                <button key={v} type="button" role="radio" aria-checked={value === v} onClick={() => onChange(v)} data-testid={`length-${v}`}
                    className={`min-h-11 rounded-lg px-3 text-[14px] font-medium ${value === v ? 'bg-surface text-ink shadow-sm' : 'text-ink-2'}`}>
                    {t(v === 'hours' ? 'catalog.course.byHours' : 'catalog.course.fixed')}
                </button>
            ))}
        </div>
    );
}
