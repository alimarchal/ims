import { useEffect, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, GripVertical, Pencil, Plus, X } from 'lucide-react';
import { Badge, Button, Card, CardHeader, EmptyState, IconButton, Input, MenuItem, Popover, Select, Switch } from '@/components/ui';
import { FormModal, kindKey, nm } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';

interface C { id: string; code: string; name: string; name_ur: string | null; credit_hours: number }
interface Props {
    program: { id: string; code: string; name: string; name_ur: string | null; kind: string; duration_months: number | null; is_active: boolean };
    courses: (C & { is_active: boolean })[];
    available: C[];
    paces: { id: string; name: string; name_ur: string | null; hours_per_day: string }[];
    kinds: string[];
    can: { manage: boolean };
}

export default function ProgramShow({ program, courses, available, kinds, can }: Props) {
    const { t, isRtl } = useT();
    const [order, setOrder] = useState<C[]>(courses);
    const [dragging, setDragging] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);
    const [edit, setEdit] = useState(false);
    useEffect(() => setOrder(courses), [courses]);
    const dirty = order.map((c) => c.id).join() !== courses.map((c) => c.id).join();
    const form = useForm({ code: program.code, name: program.name, name_ur: program.name_ur ?? '', kind: program.kind, duration_months: program.duration_months ? String(program.duration_months) : '', is_active: program.is_active });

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
            subtitle={<span className="inline-flex flex-wrap items-center gap-2"><span className="ltr-iso">{program.code}</span><Badge>{t(kindKey('catalog.kind', program.kind))}</Badge>{program.is_active ? null : <Badge>{t('catalog.inactive')}</Badge>}</span>}
            actions={can.manage ? <Button icon={<Pencil className="size-4" aria-hidden />} onClick={() => setEdit(true)}>{t('catalog.program.edit')}</Button> : null}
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

            <FormModal open={edit} onClose={() => setEdit(false)} title={t('catalog.program.edit')} onSubmit={() => form.put(`/academics/programs/${program.id}`, { preserveScroll: true, onSuccess: () => setEdit(false) })} busy={form.processing}>
                <Input label={t('catalog.program.name')} required value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                <Input label={t('catalog.nameUr')} dir="rtl" lang="ur" value={form.data.name_ur} error={form.errors.name_ur} onChange={(e) => form.setData('name_ur', e.target.value)} />
                <div className="grid grid-cols-2 gap-3">
                    <Input label={t('catalog.code')} required dir="ltr" value={form.data.code} error={form.errors.code} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} />
                    <Input label={t('catalog.program.duration')} type="number" min={1} max={60} value={form.data.duration_months} error={form.errors.duration_months} onChange={(e) => form.setData('duration_months', e.target.value)} />
                </div>
                <Select label={t('catalog.program.kind')} value={form.data.kind} options={kinds.map((k) => ({ value: k, label: t(kindKey('catalog.kind', k)) }))} onChange={(e) => form.setData('kind', e.target.value)} />
                <Switch label={t('catalog.active')} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
            </FormModal>
        </AppLayout>
    );
}
