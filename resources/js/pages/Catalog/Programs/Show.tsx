import { useEffect, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, GripVertical, Pencil, Plus, X } from 'lucide-react';
import { Badge, Button, Card, CardHeader, EmptyState, IconButton, Input, MenuItem, Popover, Select, Switch } from '@/components/ui';
import { FormModal, kindKey, nm, nvqfOptions, useActivator } from '@/components/catalog/parts';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';

interface C { id: string; code: string; name: string; name_ur: string | null; credit_hours: number }
interface Opt { value: string; label: string }
interface Group { key: string; name: string; min: number; max: number }
type PC = C & { is_active: boolean; group?: string | null; duration_value?: number | null; duration_unit?: string | null };
interface Props {
    program: { id: string; code: string; name: string; name_ur: string | null; kind: string; duration_months: number | null; is_active: boolean; category: string; billing_mode: string; course_mode?: string; nvqf_level: number | null; note: string | null };
    courses: PC[];
    groups: Group[];
    categories: Opt[];
    billing_modes: Opt[];
    units: Opt[];
    course_modes?: Opt[];
    available: C[];
    paces: { id: string; name: string; name_ur: string | null; hours_per_day: string }[];
    kinds: string[];
    can: { manage: boolean };
}

export default function ProgramShow({ program, courses, groups, categories, billing_modes, units, available, kinds, can }: Props) {
    const { t, isRtl } = useT();
    const [order, setOrder] = useState<C[]>(courses);
    const [dragging, setDragging] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);
    const [edit, setEdit] = useState(false);
    useEffect(() => setOrder(courses), [courses]);
    const dirty = order.map((c) => c.id).join() !== courses.map((c) => c.id).join();
    const values = () => ({ code: program.code, name: program.name, name_ur: program.name_ur ?? '', kind: program.kind, duration_months: program.duration_months ? String(program.duration_months) : '', is_active: program.is_active, category: program.category, billing_mode: program.billing_mode, course_mode: program.course_mode ?? 'sequential', nvqf_level: program.nvqf_level ? String(program.nvqf_level) : '', note: program.note ?? '' });
    const form = useForm(values());
    // the form starts from the saved programme each time: it may have been switched off or changed since the page was opened
    const openEdit = () => { form.clearErrors(); form.setData(values()); setEdit(true); };
    const toggle = useActivator();

    const move = (from: number, to: number) => {
        if (to < 0 || to >= order.length || from === to) return;
        const next = [...order];
        const [item] = next.splice(from, 1);
        next.splice(to, 0, item!);
        setOrder(next);
    };
    const save = () => {
        setSaving(true);
        router.put(`/academics/programs/${program.id}/courses`, { course_ids: order.map((c) => c.id) }, { preserveScroll: true, onFinish: () => setSaving(false) });
    };
    const total = order.reduce((s, c) => s + c.credit_hours, 0);

    return (
        <AppLayout
            title={nm(program, isRtl)} backHref="/academics/programs"
            subtitle={<span className="inline-flex flex-wrap items-center gap-2"><span className="ltr-iso">{program.code}</span><Badge>{t(kindKey('catalog.kind', program.kind))}</Badge>{program.nvqf_level ? <Badge>NVQF {program.nvqf_level}</Badge> : null}{program.is_active ? null : <Badge>{t('catalog.inactive')}</Badge>}</span>}
            actions={<>
                <PagePrint title={nm(program, isRtl)} period={program.code} disabled={order.length === 0} sections={() => [{
                    ...section(order, [{ header: t('catalog.program.courses'), text: (c) => nm(c, isRtl) }, { header: t('catalog.code'), text: (c) => c.code }, { header: t('catalog.course.hours'), end: true, text: (c) => c.credit_hours }]),
                    totals: [t('print.total'), '', String(total)],
                }]} />
                {can.manage ? <><Button variant="ghost" onClick={() => void toggle(`/academics/programs/${program.id}`, program.name, program.is_active)}>{program.is_active ? t('catalog.deactivate') : t('catalog.activate')}</Button><Button icon={<Pencil className="size-4" aria-hidden />} onClick={openEdit}>{t('catalog.program.edit')}</Button></> : null}
            </>}
        >
            <Card flush>
                <div className="p-5 pb-0 sm:p-6 sm:pb-0">
                    <CardHeader title={t('catalog.program.order')} description={t('catalog.program.orderHint', { n: order.length, hours: total })}
                        actions={can.manage ? (
                            <Popover label={t('catalog.program.addCourse')} align="end" trigger={(p) => <Button {...p} icon={<Plus className="size-4" aria-hidden />} disabled={available.length === 0}>{t('catalog.program.addCourse')}</Button>}>
                                {({ close }) => (
                                    <div className="max-h-72 w-72 overflow-y-auto" role="menu">
                                        {available.filter((a) => !order.some((o) => o.id === a.id)).map((a) => (
                                            <MenuItem key={a.id} onClick={() => { setOrder((o) => [...o, a]); close(); }}>{nm(a, isRtl)} <span className="ltr-iso text-ink-3">{a.code}</span></MenuItem>
                                        ))}
                                    </div>
                                )}
                            </Popover>
                        ) : null} />
                </div>
                {order.length === 0 ? (
                    <EmptyState title={t('catalog.program.noCourses')} description={t('catalog.program.noCoursesHint')} />
                ) : (
                    <ol className="divide-y divide-line">
                        {order.map((c, i) => (
                            <li
                                key={c.id}
                                draggable={can.manage}
                                onDragStart={() => setDragging(i)}
                                onDragOver={(e) => e.preventDefault()}
                                onDrop={() => { if (dragging !== null) move(dragging, i); setDragging(null); }}
                                className={cn('flex items-center gap-3 px-4 py-3 sm:px-6', dragging === i && 'opacity-50')}
                                data-testid="program-course"
                            >
                                {can.manage ? <GripVertical className="size-4 shrink-0 cursor-grab text-ink-3 max-sm:hidden" aria-hidden /> : null}
                                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-active text-[13px] font-semibold tabular-nums text-ink-2">{i + 1}</span>
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate font-medium text-ink">{nm(c, isRtl)}</span>
                                    <span className="ltr-iso block text-[12px] text-ink-3">{c.code} · {t('catalog.hoursN', { n: c.credit_hours })}</span>
                                </span>
                                {can.manage ? (
                                    <span className="flex shrink-0 items-center">
                                        <IconButton label={t('catalog.moveUp')} disabled={i === 0} onClick={() => move(i, i - 1)} icon={<ArrowUp className="size-4" aria-hidden />} />
                                        <IconButton label={t('catalog.moveDown')} disabled={i === order.length - 1} onClick={() => move(i, i + 1)} icon={<ArrowDown className="size-4" aria-hidden />} />
                                        <IconButton label={t('common.remove')} onClick={() => setOrder(order.filter((x) => x.id !== c.id))} icon={<X className="size-4" aria-hidden />} />
                                    </span>
                                ) : null}
                            </li>
                        ))}
                    </ol>
                )}
                {can.manage && dirty ? (
                    <div className="sticky bottom-0 flex items-center justify-between gap-3 rounded-b-2xl border-t border-line bg-surface/90 p-4 backdrop-blur">
                        <p className="text-[13px] text-ink-2">{t('catalog.program.unsaved')}</p>
                        <div className="flex gap-2">
                            <Button variant="ghost" onClick={() => setOrder(courses)}>{t('common.cancel')}</Button>
                            <Button variant="primary" loading={saving} onClick={save} data-testid="save-order">{t('catalog.program.saveOrder')}</Button>
                        </div>
                    </div>
                ) : null}
            </Card>

            {can.manage && courses.length > 0 ? <Choices programId={program.id} courses={courses} groups={groups} units={units} isRtl={isRtl} /> : null}

            <FormModal open={edit} onClose={() => setEdit(false)} title={t('catalog.program.edit')} onSubmit={() => form.put(`/academics/programs/${program.id}`, { preserveScroll: true, onSuccess: () => setEdit(false) })} busy={form.processing}>
                <Input label={t('catalog.program.name')} required value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                <Input label={t('catalog.nameUr')} dir="rtl" lang="ur" value={form.data.name_ur} error={form.errors.name_ur} onChange={(e) => form.setData('name_ur', e.target.value)} />
                <div className="grid grid-cols-2 gap-3">
                    <Input label={t('catalog.code')} required dir="ltr" value={form.data.code} error={form.errors.code} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} />
                    <Input label={t('catalog.program.duration')} type="number" min={1} max={60} value={form.data.duration_months} error={form.errors.duration_months} onChange={(e) => form.setData('duration_months', e.target.value)} />
                </div>
                <div className="grid grid-cols-2 gap-3">
                    <Select label={t('catalog.program.category')} value={form.data.category} options={categories} onChange={(e) => form.setData('category', e.target.value)} />
                    <Select label={t('catalog.program.billing')} value={form.data.billing_mode} options={billing_modes} onChange={(e) => form.setData('billing_mode', e.target.value)} />
                </div>
                <Select label={t('reporting.courseMode.label')} hint={t('reporting.courseMode.hint')} value={form.data.course_mode}
                    options={['sequential', 'parallel'].map((m) => ({ value: m, label: t(m === 'parallel' ? 'reporting.courseMode.parallel' : 'reporting.courseMode.sequential') }))}
                    onChange={(e) => form.setData('course_mode', e.target.value)} />
                <Select label={t('catalog.program.kind')} value={form.data.kind} options={kinds.map((k) => ({ value: k, label: t(kindKey('catalog.kind', k)) }))} onChange={(e) => form.setData('kind', e.target.value)} />
                <Select label={t('catalog.nvqf')} placeholder={t('catalog.none')} value={form.data.nvqf_level} options={nvqfOptions()} error={form.errors.nvqf_level} onChange={(e) => form.setData('nvqf_level', e.target.value)} />
                <Input label={t('catalog.program.note')} maxLength={255} value={form.data.note} error={form.errors.note} onChange={(e) => form.setData('note', e.target.value)} />
                <Switch label={t('catalog.active')} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
            </FormModal>
        </AppLayout>
    );
}

/** Progressive disclosure: elective groups ("choose N of M") and per-programme course lengths, hidden until asked for. */
function Choices({ programId, courses, groups: initial, units, isRtl }: { programId: string; courses: PC[]; groups: Group[]; units: Opt[]; isRtl: boolean }) {
    const { t } = useT();
    const [open, setOpen] = useState(initial.length > 0 || courses.some((c) => c.duration_value));
    const [groups, setGroups] = useState<Group[]>(initial);
    // only what was changed here is kept: courses may be added or removed above while this card is open
    const [edits, setEdits] = useState<Record<string, Partial<{ group: string; duration_value: string; duration_unit: string }>>>({});
    const row = (c: PC) => ({ group: c.group ?? '', duration_value: c.duration_value ? String(c.duration_value) : '', duration_unit: c.duration_unit ?? 'days', ...edits[c.id] });
    const [busy, setBusy] = useState(false);
    const set = (id: string, patch: (typeof edits)[string]) => setEdits((e) => ({ ...e, [id]: { ...e[id], ...patch } }));
    const save = () => {
        setBusy(true);
        router.put(`/academics/programs/${programId}/composition`, {
            groups: groups.map((g) => ({ key: g.key, name: g.name, min: g.min, max: g.max })) as unknown as Record<string, string | number>[],
            courses: Object.fromEntries(courses.map((c) => [c.id, row(c)] as const).map(([id, r]) => [id, { group: r.group || null, duration_value: r.duration_value ? Number(r.duration_value) : null, duration_unit: r.duration_value ? r.duration_unit : null }])),
        }, { preserveScroll: true, onFinish: () => setBusy(false), onSuccess: (page) => { setGroups(page.props.groups as Group[]); setEdits({}); } });
    };
    if (!open) {
        return <Button variant="secondary" className="mt-4 min-h-11" onClick={() => setOpen(true)} data-testid="program-choices-open">{t('catalog.program.choices')}</Button>;
    }

    return (
        <Card className="mt-4 flex flex-col gap-4" data-testid="program-choices">
            <CardHeader title={t('catalog.program.choices')} description={t('catalog.program.choicesHint')} />
            {groups.map((g, i) => (
                <div key={g.key} className="grid grid-cols-[1fr_6rem_6rem_auto] items-end gap-2">
                    <Input label={t('catalog.program.groupName')} value={g.name} onChange={(e) => setGroups(groups.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)))} />
                    <Input label={t('catalog.program.min')} type="number" min={0} value={String(g.min)} onChange={(e) => setGroups(groups.map((x, j) => (j === i ? { ...x, min: Number(e.target.value) } : x)))} />
                    <Input label={t('catalog.program.max')} type="number" min={1} value={String(g.max)} onChange={(e) => setGroups(groups.map((x, j) => (j === i ? { ...x, max: Number(e.target.value) } : x)))} />
                    <IconButton label={t('common.remove')} onClick={() => setGroups(groups.filter((_, j) => j !== i))} icon={<X className="size-4" aria-hidden />} />
                </div>
            ))}
            <Button variant="ghost" className="self-start min-h-11" icon={<Plus className="size-4" aria-hidden />}
                onClick={() => setGroups([...groups, { key: `new-${Date.now()}`, name: `${t('catalog.program.group')} ${groups.length + 1}`, min: 1, max: 1 }])}>{t('catalog.program.addGroup')}</Button>
            <ul className="divide-y divide-line">
                {courses.map((c) => (
                    <li key={c.id} className="grid items-end gap-2 py-2 sm:grid-cols-[1fr_11rem_6rem_8rem]">
                        <span className="self-center font-medium text-ink">{nm(c, isRtl)} <span className="ltr-iso text-[12px] text-ink-3">{c.code}</span></span>
                        <Select label={t('catalog.program.group')} value={row(c).group} onChange={(e) => set(c.id, { group: e.target.value })}
                            options={[{ value: '', label: t('catalog.program.required') }, ...groups.map((g) => ({ value: g.key, label: g.name }))]} />
                        <Input label={t('catalog.program.lengthHere')} type="number" min={1} value={row(c).duration_value} onChange={(e) => set(c.id, { duration_value: e.target.value })} />
                        <Select label={t('catalog.course.unit')} value={row(c).duration_unit} onChange={(e) => set(c.id, { duration_unit: e.target.value })}
                            options={units} />
                    </li>
                ))}
            </ul>
            <Button variant="primary" className="self-end min-h-11" loading={busy} onClick={save} data-testid="save-choices">{t('catalog.program.saveChoices')}</Button>
        </Card>
    );
}
