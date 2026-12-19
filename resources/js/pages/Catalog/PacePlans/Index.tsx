import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Badge, Button, Card, EmptyState, Input, Switch } from '@/components/ui';
import { FormModal, nm, useDeleter } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';

interface Plan { id: string; code: string; name: string; name_ur: string | null; hours_per_day: string; sort: number; is_active: boolean; enrollments_count: number }
const BLANK = { code: '', name: '', name_ur: '', hours_per_day: '1', sort: '0', is_active: true };

export default function PacePlansIndex({ plans, can }: { plans: Plan[]; can: { manage: boolean } }) {
    const { t, isRtl } = useT();
    const del = useDeleter();
    const [editing, setEditing] = useState<Plan | 'new' | null>(null);
    const form = useForm(BLANK);
    const open = (p: Plan | 'new') => {
        form.clearErrors();
        form.setData(p === 'new' ? BLANK : { code: p.code, name: p.name, name_ur: p.name_ur ?? '', hours_per_day: p.hours_per_day, sort: String(p.sort), is_active: p.is_active });
        setEditing(p);
    };
    const save = () => {
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        if (editing === 'new') form.post('/academics/pace-plans', opts);
        else if (editing) form.put(`/academics/pace-plans/${editing.id}`, opts);
    };

    return (
        <AppLayout title={t('catalog.pace')} subtitle={t('catalog.pace.hint')} narrow actions={can.manage ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => open('new')} data-testid="new-pace">{t('catalog.pace.new')}</Button> : null}>
            {plans.length === 0 ? (
                <Card><EmptyState title={t('catalog.pace.empty')} description={t('catalog.pace.emptyHint')} action={can.manage ? <Button variant="primary" onClick={() => open('new')}>{t('catalog.pace.new')}</Button> : null} /></Card>
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2">
                    {plans.map((p) => (
                        <li key={p.id}>
                            <Card interactive={can.manage} className="h-full">
                                <button type="button" disabled={!can.manage} onClick={() => open(p)} className="flex w-full items-start gap-3 text-start disabled:cursor-default">
                                    <span className="grid size-14 shrink-0 place-items-center rounded-2xl bg-accent-soft text-center text-accent">
                                        <span><span className="block text-[20px] font-semibold leading-none tabular-nums">{Number(p.hours_per_day)}</span><span className="text-[10px] uppercase">{t('catalog.pace.hrDay')}</span></span>
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-[16px] font-semibold text-ink">{nm(p, isRtl)}</span>
                                        <span className="ltr-iso block text-[12px] text-ink-3">{p.code}</span>
                                        <span className="mt-1.5 flex flex-wrap gap-1.5">
                                            <Badge tone={p.is_active ? 'success' : 'neutral'}>{p.is_active ? t('catalog.active') : t('catalog.inactive')}</Badge>
                                            <Badge>{t('catalog.pace.enrolments', { n: p.enrollments_count })}</Badge>
                                        </span>
                                    </span>
                                </button>
                                {can.manage ? <div className="mt-3 flex justify-end"><Button size="sm" variant="danger-ghost" onClick={() => void del(`/academics/pace-plans/${p.id}`, p.name)}>{t('common.delete')}</Button></div> : null}
                            </Card>
                        </li>
                    ))}
                </ul>
            )}
            <FormModal open={editing !== null} onClose={() => setEditing(null)} title={editing === 'new' ? t('catalog.pace.new') : t('catalog.pace.edit')} onSubmit={save} busy={form.processing}>
                <Input label={t('catalog.pace.name')} required data-autofocus value={form.data.name} error={form.errors.name} onChange={(e) => form.setData('name', e.target.value)} />
                <Input label={t('catalog.nameUr')} dir="rtl" lang="ur" value={form.data.name_ur} error={form.errors.name_ur} onChange={(e) => form.setData('name_ur', e.target.value)} />
                <div className="grid grid-cols-2 gap-3">
                    <Input label={t('catalog.pace.hours')} required type="number" min={0.5} max={12} step={0.5} value={form.data.hours_per_day} error={form.errors.hours_per_day} onChange={(e) => form.setData('hours_per_day', e.target.value)} />
                    <Input label={t('catalog.code')} required dir="ltr" value={form.data.code} error={form.errors.code} hint={t('catalog.codeHintLower')} onChange={(e) => form.setData('code', e.target.value.toLowerCase())} />
                </div>
                <Switch label={t('catalog.active')} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
            </FormModal>
        </AppLayout>
    );
}
