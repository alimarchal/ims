import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ListOrdered, Lock, Pencil, Plus, Search } from 'lucide-react';
import { Badge, Button, Card, EmptyState, IconButton, Input, Modal, SegmentedControl, Select, Switch } from '@/components/ui';
import { SideHelp } from '@/components/settings/SettingsGroup';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT, type MessageKey } from '@/lib/i18n';

interface ListDef {
    key: string;
    total: number;
    active: number;
    urdu: boolean;
    add: boolean;
    edit: boolean;
    toggle: boolean;
    extra: 'region' | 'color' | 'is_required' | null;
    max: number;
}

interface Row {
    id: string;
    label_en: string;
    label_ur: string | null;
    extra: string | null;
    is_active: boolean;
    /** Used by the program itself: cannot be switched off. */
    locked: boolean;
}

interface Props {
    lists: ListDef[];
    current: string;
    rows: Row[];
    options: { regions: string[]; colors: string[] };
}

type StatusFilter = 'active' | 'inactive' | 'all';

const COLOR_TONES = { gray: 'neutral', blue: 'info', green: 'success', amber: 'warning', red: 'danger', purple: 'accent', teal: 'info' } as const;

/** Values of the drop-downs on the admission and enrolment forms. Switched off = no longer offered; nothing is deleted. */
export default function FormLists({ lists, current, rows, options }: Props) {
    const { t } = useT();
    const def = lists.find((l) => l.key === current) ?? (lists[0] as ListDef);
    const [q, setQ] = useState('');
    const [status, setStatus] = useState<StatusFilter>('active');
    const [editing, setEditing] = useState<Row | 'new' | null>(null);
    const [busy, setBusy] = useState(false);
    const name = (key: string) => t(`admin.lists.${key}` as MessageKey);
    const extraLabel = (v: string) => t((def.extra === 'region' ? `admin.region.${v}` : `admin.color.${v}`) as MessageKey);

    useEffect(() => {
        setQ('');
        setStatus('active');
        setEditing(null);
    }, [current]);

    const shown = useMemo(() => {
        const needle = q.trim().toLowerCase();
        return rows.filter((r) => (status === 'all' || r.is_active === (status === 'active')) && (needle === '' || r.label_en.toLowerCase().includes(needle) || (r.label_ur ?? '').includes(needle)));
    }, [rows, q, status]);
    // moving a row only makes sense against its visible neighbours
    const sortable = q.trim() === '';

    const options_ = { preserveScroll: true, preserveState: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const move = (row: Row, by: -1 | 1) => {
        const other = shown[shown.indexOf(row) + by];
        if (!other) return;
        const ids = rows.map((r) => r.id).filter((id) => id !== row.id);
        const at = ids.indexOf(other.id);
        ids.splice(by === 1 ? at + 1 : at, 0, row.id);
        router.put(`/admin/lists/${def.key}/order`, { ids }, options_);
    };
    const toggle = (row: Row) => router.put(`/admin/lists/${def.key}/${row.id}/status`, { is_active: !row.is_active }, options_);

    return (
        <AppLayout
            title={t('admin.lists.title')}
            subtitle={t('admin.lists.subtitle')}
            crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}
            actions={<>
                <PagePrint title={name(def.key)} disabled={shown.length === 0} filters={[{ key: 'q', label: t('core.common.search'), type: 'text' }]} values={q ? { q } : {}} sections={() => [section(shown, [
                    { header: t('admin.lists.nameEn'), text: (r) => r.label_en }, ...(def.urdu ? [{ header: t('admin.lists.nameUr'), text: (r: Row) => r.label_ur }] : []),
                    { header: t('core.common.status'), text: (r) => t(r.is_active ? 'core.common.active' : 'core.common.inactive') },
                ])]} />
                {def.add ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => setEditing('new')} data-testid="list-add">{t('admin.lists.add')}</Button> : null}
            </>}
        >
            <div className="grid items-start gap-5 lg:grid-cols-[15rem_minmax(0,1fr)] 2xl:grid-cols-[16rem_minmax(0,1fr)_20rem]">
                <div className="lg:hidden">
                    <Select
                        label={t('admin.lists.choose')}
                        value={current}
                        options={lists.map((l) => ({ value: l.key, label: `${name(l.key)} (${l.active})` }))}
                        onChange={(e) => router.get('/admin/lists', { list: e.target.value }, { preserveState: true })}
                    />
                </div>
                <Card flush className="p-2 max-lg:hidden">
                    <nav aria-label={t('admin.lists.choose')} className="flex flex-col gap-0.5">
                        {lists.map((l) => (
                            <Link
                                key={l.key}
                                href={`/admin/lists?list=${l.key}`}
                                preserveState
                                aria-current={l.key === current ? 'page' : undefined}
                                className={cn('flex min-h-9 items-center gap-2 rounded-[10px] px-3 text-[14px] transition', l.key === current ? 'bg-accent-soft font-semibold text-accent' : 'text-ink hover:bg-hover')}
                            >
                                <span className="min-w-0 flex-1 truncate">{name(l.key)}</span>
                                <span className="text-[12px] text-ink-3 tabular-nums">{l.active}</span>
                            </Link>
                        ))}
                    </nav>
                </Card>

                <Card flush className="min-w-0 overflow-hidden">
                    <div className="flex flex-col gap-3 border-b border-line p-4 sm:px-5">
                        <div className="flex flex-wrap items-baseline gap-x-3">
                            <h2 className="text-[17px] font-semibold tracking-tight text-ink">{name(def.key)}</h2>
                            <span className="text-[13px] text-ink-3">{t('admin.lists.count', { active: def.active, total: def.total })}</span>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            <Input
                                label={t('core.common.search')} hideLabel type="search" placeholder={t('core.common.search')} fieldClassName="min-w-44 flex-1 sm:max-w-xs"
                                leading={<Search className="size-4" aria-hidden />} value={q} onChange={(e) => setQ(e.target.value)}
                            />
                            {def.toggle ? (
                                <SegmentedControl<StatusFilter>
                                    label={t('core.common.status')} value={status} onChange={setStatus} className="max-sm:w-full"
                                    options={[{ value: 'active', label: t('core.common.active') }, { value: 'inactive', label: t('core.common.inactive') }, { value: 'all', label: t('admin.all') }]}
                                />
                            ) : null}
                        </div>
                    </div>
                    {shown.length === 0 ? (
                        <EmptyState
                            icon={ListOrdered} title={t('admin.lists.empty')} compact
                            action={def.add && status !== 'inactive' ? <Button onClick={() => setEditing('new')}>{t('admin.lists.add')}</Button> : undefined}
                        />
                    ) : (
                        <ul className={cn('divide-y divide-line', busy && 'opacity-60')} aria-busy={busy} data-testid="list-rows">
                            {shown.map((r, i) => (
                                <li key={r.id} className="flex min-h-[52px] items-center gap-2 px-4 py-2 sm:gap-3 sm:px-5">
                                    <div className={cn('grid min-w-0 flex-1 gap-x-4 sm:grid-cols-2', !r.is_active && 'opacity-55')}>
                                        <span className="truncate text-[14.5px] font-medium text-ink">{r.label_en}</span>
                                        {def.urdu ? <span dir="rtl" lang="ur" className="truncate text-[14.5px] text-ink-2 ltr:text-left rtl:text-right">{r.label_ur ?? '—'}</span> : null}
                                    </div>
                                    {def.extra === 'is_required' ? (r.extra === '1' ? <Badge tone="info" className="max-sm:hidden">{t('admin.lists.required')}</Badge> : null) : def.extra && r.extra ? (
                                        <Badge tone={def.extra === 'color' ? COLOR_TONES[r.extra as keyof typeof COLOR_TONES] : 'neutral'} className="max-sm:hidden">{extraLabel(r.extra)}</Badge>
                                    ) : null}
                                    {sortable ? (
                                        <span className="flex shrink-0">
                                            <IconButton size="sm" variant="ghost" label={t('admin.lists.up', { name: r.label_en })} icon={<ArrowUp className="size-4" aria-hidden />} disabled={i === 0 || busy} onClick={() => move(r, -1)} />
                                            <IconButton size="sm" variant="ghost" label={t('admin.lists.down', { name: r.label_en })} icon={<ArrowDown className="size-4" aria-hidden />} disabled={i === shown.length - 1 || busy} onClick={() => move(r, 1)} />
                                        </span>
                                    ) : null}
                                    {def.edit ? <IconButton size="sm" variant="ghost" label={t('admin.lists.edit', { name: r.label_en })} icon={<Pencil className="size-4" aria-hidden />} onClick={() => setEditing(r)} /> : null}
                                    {!r.locked ? <Switch hideLabel label={t('admin.lists.offered', { name: r.label_en })} checked={r.is_active} disabled={busy} onChange={() => toggle(r)} /> : <Lock className="size-4 shrink-0 text-ink-3" aria-label={t(def.toggle ? 'admin.lists.system' : 'admin.lists.locked')} />}
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <SideHelp title={t('admin.lists.helpTitle')} className="lg:max-2xl:col-start-2">
                    <p>{t('admin.lists.help1')}</p>
                    <p>{t('admin.lists.help2')}</p>
                    {def.key === 'document_type' ? <p>{t('admin.lists.helpDocuments')}</p> : null}
                    {!def.toggle ? <p>{t('admin.lists.helpStatuses')}</p> : null}
                    {!def.edit ? <p>{t('admin.lists.helpBlood')}</p> : null}
                </SideHelp>
            </div>
            {editing !== null ? <ValueForm key={editing === 'new' ? 'new' : editing.id} def={def} row={editing === 'new' ? null : editing} options={options} title={name(def.key)} onClose={() => setEditing(null)} /> : null}
        </AppLayout>
    );
}

function ValueForm({ def, row, options, title, onClose }: { def: ListDef; row: Row | null; options: Props['options']; title: string; onClose: () => void }) {
    const { t } = useT();
    const form = useForm({ label_en: row?.label_en ?? '', label_ur: row?.label_ur ?? '', extra: (row && def.extra === 'is_required' ? (row.extra === '1' ? '1' : '0') : row?.extra) ?? (def.extra === 'color' ? 'gray' : def.extra === 'region' ? 'ajk' : def.extra === 'is_required' ? '0' : '') });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onClose };
        if (row) form.put(`/admin/lists/${def.key}/${row.id}`, opts);
        else form.post(`/admin/lists/${def.key}`, opts);
    };
    const choices = (def.extra === 'region' ? options.regions : options.colors).map((v) => ({ value: v, label: t((def.extra === 'region' ? `admin.region.${v}` : `admin.color.${v}`) as MessageKey) }));

    return (
        <Modal
            open
            onClose={onClose}
            title={row ? t('admin.lists.editTitle') : t('admin.lists.add')}
            description={title}
            footer={
                <>
                    <Button onClick={onClose}>{t('core.common.cancel')}</Button>
                    <Button variant="primary" type="submit" form="list-value" loading={form.processing}>{t('core.common.save')}</Button>
                </>
            }
        >
            <form id="list-value" noValidate onSubmit={submit} className="flex flex-col gap-4">
                <Input label={t('admin.lists.nameEn')} required data-autofocus maxLength={def.max} value={form.data.label_en} onChange={(e) => form.setData('label_en', e.target.value)} error={form.errors.label_en} />
                <Input label={t('admin.lists.nameUr')} dir="rtl" lang="ur" maxLength={def.max} value={form.data.label_ur} onChange={(e) => form.setData('label_ur', e.target.value)} error={form.errors.label_ur} hint={t('admin.lists.nameUrHint')} />
                {def.extra === 'is_required' ? (
                    <div>
                        <Switch label={t('admin.lists.required')} checked={form.data.extra === '1'} onChange={(on) => form.setData('extra', on ? '1' : '0')} />
                        <p className="mt-1 text-[12.5px] text-ink-3">{t('admin.lists.requiredHelp')}</p>
                    </div>
                ) : def.extra ? <Select label={def.extra === 'region' ? t('admin.lists.region') : t('admin.lists.color')} value={form.data.extra} options={choices} onChange={(e) => form.setData('extra', e.target.value)} error={form.errors.extra} /> : null}
            </form>
        </Modal>
    );
}
