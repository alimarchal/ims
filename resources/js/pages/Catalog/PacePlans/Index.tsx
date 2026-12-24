import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Gauge, Plus } from 'lucide-react';
import { Button, Card, CardHeader, EmptyState, Input, Switch } from '@/components/ui';
import { useInertiaList, type FilterDef } from '@/components/datalist';
import { ActiveBadge, FormModal, nm, statusFilter, useActivator } from '@/components/catalog/parts';
import { Toolbar } from '@/components/catalog/Toolbar';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';

interface Plan { id: string; code: string; name: string; name_ur: string | null; hours_per_day: string; sort: number; is_active: boolean; enrollments_count: number }
const BLANK = { code: '', name: '', name_ur: '', hours_per_day: '1', sort: '0', is_active: true };

export default function PacePlansIndex({ plans, counts, can }: { plans: Plan[]; counts: { active: number; inactive: number }; can: { manage: boolean } }) {
    const { t, isRtl } = useT();
    const toggle = useActivator();
    const list = useInertiaList({ only: ['plans', 'counts'] });
    const filters: FilterDef[] = [{ key: 'q', label: t('catalog.search'), type: 'text' }, statusFilter()];
    const filtered = Object.keys(list.query.filters).length > 0;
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
        <AppLayout title={t('catalog.pace')} subtitle={t('catalog.pace.hint')} actions={<>
            <PagePrint title={t('catalog.pace')} filters={filters} values={list.query.filters} disabled={plans.length === 0} sections={() => [section(plans, [
                { header: t('catalog.pace.name'), text: (p) => nm(p, isRtl) }, { header: t('catalog.code'), text: (p) => p.code }, { header: t('catalog.pace.hours'), end: true, text: (p) => Number(p.hours_per_day) },
                { header: t('life.tl.type.enrolment'), end: true, text: (p) => p.enrollments_count }, { header: t('catalog.status'), text: (p) => t(p.is_active ? 'catalog.active' : 'catalog.inactive') },
            ])]} />
            {can.manage ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => open('new')} data-testid="new-pace">{t('catalog.pace.new')}</Button> : null}
        </>}>
            <Toolbar id="pace-plans" filters={filters} value={list.query.filters} onChange={list.setFilters} searchKey="q" searchPlaceholder={t('catalog.pace.searchHint')}>
                <span className="text-[13px] text-ink-3">{t('catalog.active')} <b className="font-semibold tabular-nums text-ink">{counts.active}</b> · {t('catalog.inactive')} <b className="font-semibold tabular-nums text-ink">{counts.inactive}</b></span>
            </Toolbar>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
                {plans.length === 0 ? (
                    <Card><EmptyState title={filtered ? t('list.emptyFiltered') : t('catalog.pace.empty')} description={filtered ? t('list.emptyFilteredHint') : t('catalog.pace.emptyHint')}
                        action={filtered ? <Button onClick={list.clearFilters}>{t('filters.clearAll')}</Button> : can.manage ? <Button variant="primary" onClick={() => open('new')}>{t('catalog.pace.new')}</Button> : null} /></Card>
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
                        {plans.map((p) => {
                            const hours = Number(p.hours_per_day);
                            return (
                                <li key={p.id}>
                                    <Card className={cn('flex h-full flex-col', !p.is_active && 'opacity-75')} data-testid="pace-card">
                                        <div className="flex items-start gap-4">
                                            <span className="grid size-16 shrink-0 place-items-center rounded-2xl bg-accent-soft text-center text-accent">
                                                <span><span className="block text-[24px] leading-none font-semibold tabular-nums">{hours}</span><span className="mt-1 block text-[11px]">{t('catalog.pace.hrDay')}</span></span>
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <h2 className="truncate text-[17px] font-semibold text-ink">{nm(p, isRtl)}</h2>
                                                <p className="ltr-iso text-[12px] text-ink-3">{p.code}</p>
                                                <div className="mt-1.5"><ActiveBadge active={p.is_active} /></div>
                                            </div>
                                        </div>
                                        <ul className="mt-4 mb-4 space-y-1.5 text-[14px] text-ink-2">
                                            <li>{t('catalog.pace.perWeek', { n: Math.round(hours * 60) / 10 })}</li>
                                            <li>{t('catalog.pace.finish', { n: Math.ceil(40 / hours) })}</li>
                                            <li>{t('catalog.pace.enrolments', { n: p.enrollments_count })}</li>
                                        </ul>
                                        {can.manage ? (
                                            <div className="mt-auto flex gap-2 border-t border-line pt-4">
                                                <Button size="sm" onClick={() => open(p)}>{t('common.edit')}</Button>
                                                <Button size="sm" variant={p.is_active ? 'ghost' : 'tinted'} onClick={() => void toggle(`/academics/pace-plans/${p.id}`, p.name, p.is_active)}>{p.is_active ? t('catalog.deactivate') : t('catalog.activate')}</Button>
                                            </div>
                                        ) : null}
                                    </Card>
                                </li>
                            );
                        })}
                    </ul>
                )}
                <Card>
                    <CardHeader title={t('catalog.pace.how')} icon={<Gauge className="size-5" aria-hidden />} />
                    <ul className="space-y-3 text-[14px] text-ink-2"><li>{t('catalog.pace.how1')}</li><li>{t('catalog.pace.how2')}</li><li>{t('catalog.pace.how3')}</li></ul>
                </Card>
            </div>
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
