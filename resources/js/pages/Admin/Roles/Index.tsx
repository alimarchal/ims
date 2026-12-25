import { useMemo, useState, type FormEvent } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { ChevronRight, Lock, Plus, Search, ShieldCheck, UserRoundCog } from 'lucide-react';
import { Badge, Button, Card, EmptyState, Input, Modal, SegmentedControl, Select, Textarea } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import type { I18nLabel } from '@/types/core';

export interface RoleRow {
    name: string;
    label: I18nLabel;
    description: string | null;
    is_default: boolean;
    is_protected: boolean;
    is_customized: boolean;
    editable: boolean;
    permissions_count: number;
    users_count: number;
}

interface Props {
    roles: RoleRow[];
    permissions_total: number;
    can: { manage: boolean };
}

/** Roles & permissions: default roles first, then the institute's own roles. "New role" can start from a copy of any role. */
export default function RolesIndex({ roles, permissions_total, can }: Props) {
    const { t, pick } = useT();
    const [creating, setCreating] = useState<string | null>(null);
    const [q, setQ] = useState('');
    const [kind, setKind] = useState<'all' | 'default' | 'custom' | 'unused'>('all');
    const shown = useMemo(() => {
        const needle = q.trim().toLowerCase();
        return roles.filter((r) => (needle === '' || `${r.label.en} ${r.label.ur} ${r.description ?? ''}`.toLowerCase().includes(needle))
            && (kind === 'all' || (kind === 'unused' ? r.users_count === 0 : r.is_default === (kind === 'default'))));
    }, [roles, q, kind]);

    return (
        <AppLayout
            title={t('access.roles.title')}
            subtitle={t('access.roles.subtitle')}
            crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}
            actions={can.manage ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => setCreating('')} data-testid="role-new">{t('access.roles.new')}</Button> : null}
        >
            <Card className="mb-4 flex flex-wrap items-center gap-2 !p-4">
                <Input label={t('core.common.search')} hideLabel type="search" placeholder={t('core.common.search')} fieldClassName="min-w-52 flex-1 sm:max-w-md" leading={<Search className="size-4" aria-hidden />} value={q} onChange={(e) => setQ(e.target.value)} />
                <SegmentedControl<'all' | 'default' | 'custom' | 'unused'> label={t('admin.roles.kind')} value={kind} onChange={setKind} className="max-sm:w-full max-sm:overflow-x-auto"
                    options={[{ value: 'all', label: t('admin.all') }, { value: 'default', label: t('access.roles.default') }, { value: 'custom', label: t('access.roles.custom') }, { value: 'unused', label: t('admin.roles.unused') }]} />
            </Card>
            {shown.length === 0 ? <Card><EmptyState icon={Search} title={t('list.emptyFiltered')} action={<Button onClick={() => { setQ(''); setKind('all'); }}>{t('filters.clearAll')}</Button>} compact /></Card> : null}
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4" data-testid="roles-list">
                {shown.map((r) => {
                    const pct = Math.round((r.permissions_count / Math.max(1, permissions_total)) * 100);
                    return (
                        <Card key={r.name} flush className="group relative flex flex-col p-4 transition hover:shadow-[var(--shadow-md)] sm:p-5">
                            <div className="flex items-start gap-3">
                                <span className={cn('grid size-10 shrink-0 place-items-center rounded-[12px]', r.is_protected ? 'bg-warning-soft text-warning' : r.is_default ? 'bg-accent-soft text-accent' : 'bg-info-soft text-info')}>
                                    {r.is_protected ? <ShieldCheck className="size-5" aria-hidden /> : <UserRoundCog className="size-5" aria-hidden />}
                                </span>
                                <div className="min-w-0 flex-1">
                                    <Link href={`/admin/roles/${r.name}`} className="block truncate text-[16px] font-semibold text-ink after:absolute after:inset-0 after:rounded-2xl" dir="auto">
                                        {pick(r.label)}
                                    </Link>
                                    <div className="mt-1 flex flex-wrap gap-1.5">
                                        {r.is_protected ? <Badge tone="warning">{t('access.roles.protected')}</Badge> : r.is_default ? <Badge>{t('access.roles.default')}</Badge> : <Badge tone="info">{t('access.roles.custom')}</Badge>}
                                        {r.is_customized && r.is_default ? <Badge tone="accent">{t('access.roles.customized')}</Badge> : null}
                                        {!r.editable ? <Lock className="size-3.5 self-center text-ink-3" aria-label="read-only" /> : null}
                                    </div>
                                </div>
                                <ChevronRight className="mt-2 size-4 shrink-0 text-ink-3 rtl:rotate-180" aria-hidden />
                            </div>
                            {r.description ? <p className="mt-3 line-clamp-2 text-[13px] text-ink-3" dir="auto">{r.description}</p> : null}
                            <div className="mt-auto pt-4">
                                <div className="flex items-center justify-between text-[12.5px] text-ink-3">
                                    <span>{t('access.roles.perms', { n: r.permissions_count, total: permissions_total })}</span>
                                    <span>{t('access.roles.users', { n: r.users_count })}</span>
                                </div>
                                <div className="mt-1.5 h-1.5 overflow-hidden rounded-full bg-active" aria-hidden>
                                    <div className={cn('h-full rounded-full', r.is_protected ? 'bg-warning-solid' : 'bg-accent-solid')} style={{ width: `${pct}%` }} />
                                </div>
                            </div>
                        </Card>
                    );
                })}
            </div>
            {can.manage ? <NewRoleModal open={creating !== null} cloneFrom={creating ?? ''} roles={roles} onClose={() => setCreating(null)} /> : null}
        </AppLayout>
    );
}

export function NewRoleModal({ open, onClose, roles, cloneFrom }: { open: boolean; onClose: () => void; roles: Pick<RoleRow, 'name' | 'label'>[]; cloneFrom: string }) {
    const { t, pick } = useT();
    const form = useForm({ label_en: '', label_ur: '', description: '', clone_from: cloneFrom });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/admin/roles', { onSuccess: () => onClose() });
    };
    return (
        <Modal
            open={open}
            onClose={onClose}
            title={t('access.roles.new')}
            size="md"
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>{t('core.common.cancel')}</Button>
                    <Button variant="primary" type="submit" form="new-role" loading={form.processing}>{t('access.roles.create')}</Button>
                </>
            }
        >
            <form id="new-role" onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Input label={t('access.roles.name')} required data-autofocus value={form.data.label_en} onChange={(e) => form.setData('label_en', e.target.value)} error={form.errors.label_en} />
                <Input label={t('access.roles.nameUr')} dir="rtl" className="font-urdu" value={form.data.label_ur} onChange={(e) => form.setData('label_ur', e.target.value)} error={form.errors.label_ur} />
                <Textarea label={t('access.roles.description')} rows={2} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={form.errors.description} />
                <Select
                    label={t('access.roles.cloneFrom')}
                    hint={t('access.roles.cloneHint')}
                    value={form.data.clone_from}
                    onChange={(e) => form.setData('clone_from', e.target.value)}
                    options={[{ value: '', label: t('access.roles.cloneNone') }, ...roles.map((r) => ({ value: r.name, label: pick(r.label) }))]}
                    error={form.errors.clone_from}
                />
            </form>
        </Modal>
    );
}
