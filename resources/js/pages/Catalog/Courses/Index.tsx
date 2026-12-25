import { useState, type ReactNode } from 'react';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Button, Input, Select, Switch } from '@/components/ui';
import { MoneyInput } from '@/components/form';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { ActiveBadge, FormModal, activeAction, nm, nvqfOptions, statusFilter, useActivator } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Teacher { id: string; name?: string | null; role: string | null }
interface Course {
    id: string; code: string; name: string; name_ur: string | null; credit_hours: number; is_active: boolean; programs_count: number;
    category: string; duration_value: number | null; duration_unit: string | null; hours_per_day: string | null; room_kind: string | null; nvqf_level: number | null; software_version: string | null; teachers: Teacher[];
}
interface Opt { value: string; label: string }
interface Props { courses: { data: Course[]; meta: PageMeta }; options: { categories: Opt[]; units: Opt[]; room_kinds: Opt[]; teachers: Opt[]; programs: Opt[] }; can: { manage: boolean } }
const BLANK = {
    code: '', name: '', name_ur: '', credit_hours: '40', is_active: true, category: 'computer', length: 'hours' as 'hours' | 'fixed',
    duration_value: '', duration_unit: 'days', hours_per_day: '', room_kind: '', nvqf_level: '', software_version: '', teachers: [] as { id: string; role: string }[], tuition_amount: '',
};

export default function CoursesIndex({ courses, options, can }: Props) {
    const { t, isRtl } = useT();
    const list = useInertiaList({ only: ['courses'], defaults: { sort: 'name' } });
    const toggle = useActivator();
    const [editing, setEditing] = useState<Course | 'new' | null>(null);
    const form = useForm(BLANK);
    const open = (c: Course | 'new') => {
        form.clearErrors();
        form.setData(c === 'new' ? BLANK : {
            code: c.code, name: c.name, name_ur: c.name_ur ?? '', credit_hours: String(c.credit_hours), is_active: c.is_active, category: c.category,
            length: c.duration_value ? 'fixed' : 'hours', duration_value: c.duration_value ? String(c.duration_value) : '', duration_unit: c.duration_unit ?? 'days',
            hours_per_day: c.hours_per_day ?? '', room_kind: c.room_kind ?? '', nvqf_level: c.nvqf_level ? String(c.nvqf_level) : '', software_version: c.software_version ?? '', teachers: c.teachers.filter((x) => x.id).map((x) => ({ id: x.id, role: x.role ?? '' })), tuition_amount: '',
        });
        setEditing(c);
    };
    const save = () => {
        form.transform((d) => ({
            ...d, duration_value: d.length === 'fixed' && d.duration_value ? Number(d.duration_value) : null, duration_unit: d.length === 'fixed' && d.duration_value ? d.duration_unit : null,
            hours_per_day: d.hours_per_day || null, room_kind: d.room_kind || null, nvqf_level: d.nvqf_level || null, software_version: d.software_version || null, teachers: d.teachers.filter((x) => x.id), tuition_amount: d.tuition_amount || null,
        }));
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') form.post('/academics/courses', opts);
        else if (editing) form.put(`/academics/courses/${editing.id}`, opts);
    };

    const catLabel = (v: string) => options.categories.find((o) => o.value === v)?.label ?? v;
    const unitLabel = (v: string | null) => options.units.find((o) => o.value === v)?.label ?? '';
    /** Stored as plain words; a role typed before the list existed stays selectable. */
    const roleOptions = (current: string) => {
        const base = [{ value: 'Theory', label: t('catalog.role.theory') }, { value: 'Practical', label: t('catalog.role.practical') }, { value: 'Assistant', label: t('catalog.role.assistant') }];
        return current && !base.some((o) => o.value === current) ? [...base, { value: current, label: current }] : base;
    };
    const filters: FilterDef[] = [
        { key: 'q', label: t('catalog.search'), type: 'text' },
        { key: 'category', label: t('catalog.course.category'), type: 'multiselect', options: options.categories },
        { key: 'program', label: t('catalog.course.inProgram'), type: 'multiselect', options: options.programs },
        { key: 'teacher', label: t('catalog.course.teacher'), type: 'multiselect', options: options.teachers },
        { key: 'room_kind', label: t('catalog.course.roomKind'), type: 'multiselect', options: options.room_kinds },
        { key: 'nvqf', label: t('catalog.nvqf'), type: 'multiselect', options: nvqfOptions() },
        statusFilter(),
    ];
    const columns: DataListColumn<Course>[] = [
        { key: 'name', header: t('catalog.course.name'), sortKey: 'name', card: 'title', required: true, cell: (c) => <span className="font-medium text-ink">{nm(c, isRtl)}</span>, value: (c) => c.name },
        { key: 'code', header: t('catalog.code'), sortKey: 'code', card: 'subtitle', cell: (c) => <span className="ltr-iso">{c.code}</span>, value: (c) => c.code },
        { key: 'category', header: t('catalog.course.category'), show: 'lg', cell: (c) => catLabel(c.category), value: (c) => catLabel(c.category) },
        { key: 'hours', header: t('catalog.course.length'), sortKey: 'credit_hours', align: 'end',
            cell: (c) => <span className="tabular-nums">{c.duration_value ? `${c.duration_value} ${unitLabel(c.duration_unit)}` : t('catalog.hoursN', { n: c.credit_hours })}</span>,
            value: (c) => (c.duration_value ? `${c.duration_value} ${c.duration_unit}` : c.credit_hours) },
        { key: 'teachers', header: t('catalog.course.teachers'), show: 'lg', cell: (c) => <span className="text-ink-2">{c.teachers.map((x) => x.name).join(', ') || '—'}</span>, value: (c) => c.teachers.map((x) => x.name).join(', ') },
        { key: 'room', header: t('catalog.course.roomKind'), show: 'xl', defaultHidden: true, cell: (c) => options.room_kinds.find((o) => o.value === c.room_kind)?.label ?? t('catalog.course.anyRoom'), value: (c) => options.room_kinds.find((o) => o.value === c.room_kind)?.label },
        { key: 'nvqf', header: t('catalog.nvqf'), align: 'end', show: 'xl', defaultHidden: true, cell: (c) => <span className="tabular-nums">{c.nvqf_level ?? '—'}</span>, value: (c) => c.nvqf_level },
        { key: 'software', header: t('catalog.course.software'), show: 'xl', defaultHidden: true, cell: (c) => c.software_version ?? '—', value: (c) => c.software_version },
        { key: 'programs', header: t('catalog.course.programs'), align: 'end', show: 'lg', cell: (c) => <span className="tabular-nums">{c.programs_count}</span>, value: (c) => c.programs_count },
        { key: 'status', header: t('catalog.status'), card: 'badge', cell: (c) => <ActiveBadge active={c.is_active} />, value: (c) => (c.is_active ? t('catalog.active') : t('catalog.inactive')) },
    ];

    return (
        <AppLayout title={t('catalog.courses')} subtitle={t('catalog.courses.hint')} actions={can.manage ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => open('new')} data-testid="new-course">{t('catalog.course.new')}</Button> : null}>
            <DataList
                id="catalog-courses" title={t('catalog.courses')} list={list} rows={courses.data} meta={courses.meta} rowKey={(c) => c.id}
                searchKey="q" searchPlaceholder={t('catalog.course.searchHint')} filters={filters} columns={columns}
                onRowClick={can.manage ? (c) => open(c) : undefined}
                rowActions={can.manage ? (c) => [
                    { key: 'edit', label: t('common.edit'), onClick: () => open(c) },
                    activeAction(c.is_active, () => void toggle(`/academics/courses/${c.id}`, c.name, c.is_active)),
                ] : undefined}
                emptyTitle={t('catalog.course.empty')} emptyDescription={t('catalog.course.emptyHint')}
                emptyAction={can.manage ? <Button variant="primary" onClick={() => open('new')}>{t('catalog.course.new')}</Button> : null}
            />
            <FormModal open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? t('catalog.course.new') : t('catalog.course.edit')} onSubmit={save} busy={form.processing} size="xl">
                <Section title={t('catalog.course.sec.basic')}>
                    <Input label={t('catalog.course.name')} required data-autofocus value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                    <Input label={t('catalog.nameUr')} dir="rtl" lang="ur" labelAside={t('catalog.optional')} value={form.data.name_ur} error={form.errors.name_ur} onChange={(e) => form.setData('name_ur', e.target.value)} />
                    <Input label={t('catalog.code')} required dir="ltr" value={form.data.code} error={form.errors.code} hint={t('catalog.codeHint')} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} />
                    <Select label={t('catalog.course.category')} required value={form.data.category} options={options.categories} error={form.errors.category} onChange={(e) => form.setData('category', e.target.value)} />
                    <Select label={t('catalog.nvqf')} placeholder={t('catalog.none')} hint={t('catalog.nvqf.hint')} value={form.data.nvqf_level} options={nvqfOptions()} error={form.errors.nvqf_level} onChange={(e) => form.setData('nvqf_level', e.target.value)} />
                    <Input label={t('catalog.course.software')} hint={t('catalog.course.softwareHint')} maxLength={80} value={form.data.software_version} error={form.errors.software_version} onChange={(e) => form.setData('software_version', e.target.value)} />
                </Section>
                <Section title={t('catalog.course.sec.length')}>
                    <div className="sm:col-span-2"><SegmentedLength t={t} value={form.data.length} onChange={(v) => form.setData('length', v)} /></div>
                    {form.data.length === 'hours' ? (
                        <Input label={t('catalog.course.hours')} required type="number" min={1} value={form.data.credit_hours} error={form.errors.credit_hours} hint={t('catalog.course.hoursHint')} onChange={(e) => form.setData('credit_hours', e.target.value)} />
                    ) : (
                        <div className="grid grid-cols-2 gap-3" data-testid="fixed-length">
                            <Input label={t('catalog.course.length')} required type="number" min={1} max={400} value={form.data.duration_value} error={form.errors.duration_value} onChange={(e) => form.setData('duration_value', e.target.value)} />
                            <Select label={t('catalog.course.unit')} value={form.data.duration_unit} options={options.units} error={form.errors.duration_unit} onChange={(e) => form.setData('duration_unit', e.target.value)} />
                        </div>
                    )}
                    <Input label={t('catalog.course.dailyHours')} type="number" step="0.5" min={0.5} max={12} value={form.data.hours_per_day} error={form.errors.hours_per_day} hint={t('catalog.course.dailyHoursHint')} onChange={(e) => form.setData('hours_per_day', e.target.value)} />
                    {editing === 'new' ? (
                        <MoneyInput label={t('catalog.course.price')} value={form.data.tuition_amount} error={form.errors.tuition_amount} hint={t('catalog.course.priceHint')} onChange={(v) => form.setData('tuition_amount', v)} />
                    ) : null}
                </Section>
                <Section title={t('catalog.course.sec.class')}>
                    <Select label={t('catalog.course.roomKind')} value={form.data.room_kind} placeholder={t('catalog.course.anyRoom')} options={options.room_kinds} error={form.errors.room_kind} onChange={(e) => form.setData('room_kind', e.target.value)} />
                    <div className="flex flex-col gap-3 sm:col-span-2">
                        {form.data.teachers.length === 0 ? <p className="text-[13px] text-ink-3">{t('catalog.course.noTeachers')}</p> : null}
                        {form.data.teachers.map((tc, i) => (
                            <div key={i} className="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2 sm:grid-cols-[minmax(0,1fr)_12rem_auto]">
                                <Select label={i === 0 ? t('catalog.course.lead') : t('catalog.course.coTeacher')} value={tc.id} placeholder={t('catalog.choose')}
                                    options={options.teachers.filter((o) => o.value === tc.id || !form.data.teachers.some((x) => x.id === o.value))}
                                    onChange={(e) => form.setData('teachers', form.data.teachers.map((x, j) => (j === i ? { ...x, id: e.target.value } : x)))} />
                                <div className="max-sm:order-last max-sm:col-span-2">
                                    <Select label={t('catalog.course.role')} value={tc.role} placeholder={t('catalog.none')} options={roleOptions(tc.role)} onChange={(e) => form.setData('teachers', form.data.teachers.map((x, j) => (j === i ? { ...x, role: e.target.value } : x)))} />
                                </div>
                                <Button variant="ghost" onClick={() => form.setData('teachers', form.data.teachers.filter((_, j) => j !== i))}>{t('common.remove')}</Button>
                            </div>
                        ))}
                        {form.errors.teachers ? <p className="text-[13px] text-danger" role="alert">{form.errors.teachers}</p> : null}
                        {form.data.teachers.length < 5 && options.teachers.length ? (
                            <Button variant="secondary" className="self-start" icon={<Plus className="size-4" aria-hidden />} onClick={() => form.setData('teachers', [...form.data.teachers, { id: '', role: '' }])}>{t('catalog.course.addTeacher')}</Button>
                        ) : null}
                    </div>
                </Section>
                <Switch label={t('catalog.active')} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
            </FormModal>
        </AppLayout>
    );
}

function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="rounded-2xl bg-surface-2 p-4">
            <h3 className="mb-3 text-[15px] font-semibold text-ink">{title}</h3>
            <div className="grid items-start gap-x-4 gap-y-4 sm:grid-cols-2">{children}</div>
        </section>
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
