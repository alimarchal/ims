import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Copy, Lock, Minus, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { Badge, Button, Card, Input, Modal, Switch, useDialog } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { NewRoleModal } from '@/pages/Admin/Roles/Index';
import { cn } from '@/lib/cn';
import { useT, type MessageKey } from '@/lib/i18n';
import type { I18nLabel } from '@/types/core';

interface Perm {
    name: string;
    label: I18nLabel;
    granted: boolean;
    grantable: boolean;
}

interface ModuleBlock {
    key: string;
    label: I18nLabel;
    permissions: Perm[];
}

interface Props {
    role: {
        name: string;
        label: I18nLabel;
        label_en: string | null;
        label_ur: string | null;
        description: string | null;
        is_default: boolean;
        is_protected: boolean;
        is_customized: boolean;
        users_count: number;
    };
    modules: ModuleBlock[];
    editable: boolean;
    reason: 'protected' | 'shared' | 'no_permission' | null;
}

const norm = (s: string) => s.toLocaleLowerCase();

/** Tri-state "select all in module" checkbox. */
function ModuleToggle({ checked, indeterminate, disabled, onChange, label }: { checked: boolean; indeterminate: boolean; disabled: boolean; onChange: (on: boolean) => void; label: string }) {
    const ref = useRef<HTMLInputElement>(null);
    useEffect(() => {
        if (ref.current) ref.current.indeterminate = indeterminate;
    }, [indeterminate]);
    return (
        <label className={cn('inline-flex min-h-9 items-center gap-2 text-[13px] font-medium text-ink-2', disabled ? 'opacity-50' : 'cursor-pointer')}>
            <input ref={ref} type="checkbox" className="size-[18px] cursor-pointer rounded-[6px] accent-[var(--accent-solid)]" checked={checked} disabled={disabled} onChange={(e) => onChange(e.target.checked)} />
            {label}
        </label>
    );
}

/**
 * Role editor: a permission matrix grouped by module (select all per module, search, "only granted"), a sticky unsaved-changes bar,
 * and a review dialog listing exactly what will be added and removed before `PUT /admin/roles/{role}/permissions`.
 */
export default function RoleShow({ role, modules, editable, reason }: Props) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const initial = useMemo(() => new Set(modules.flatMap((m) => m.permissions.filter((p) => p.granted).map((p) => p.name))), [modules]);
    const [selected, setSelected] = useState<Set<string>>(initial);
    const [query, setQuery] = useState('');
    const [onlyGranted, setOnlyGranted] = useState(false);
    const [review, setReview] = useState(false);
    const [saving, setSaving] = useState(false);
    const [copying, setCopying] = useState(false);
    const [renaming, setRenaming] = useState(false);

    useEffect(() => setSelected(new Set(initial)), [initial]);

    const byName = useMemo(() => new Map(modules.flatMap((m) => m.permissions.map((p) => [p.name, { ...p, module: m }] as const))), [modules]);
    const added = [...selected].filter((n) => !initial.has(n));
    const removed = [...initial].filter((n) => !selected.has(n));
    const dirty = added.length + removed.length;

    // ask before leaving with unsaved changes (frosted dialog, never window.confirm)
    const leaving = useRef(false);
    useEffect(() => {
        if (!dirty) return;
        return router.on('before', (e) => {
            const visit = e.detail.visit;
            if (leaving.current || visit.method !== 'get') return;
            e.preventDefault();
            void dialog.confirm({ title: t('access.roles.unsaved', { n: dirty }), description: t('access.roles.leave'), confirmLabel: t('access.roles.leaveConfirm'), danger: true }).then((r) => {
                if (!r.confirmed) return;
                leaving.current = true;
                router.visit(visit.url);
            });
        });
    }, [dirty, t, dialog]);

    const q = norm(query.trim());
    const visible = modules
        .map((m) => ({
            ...m,
            permissions: m.permissions.filter(
                (p) => (!onlyGranted || selected.has(p.name)) && (!q || norm(p.name).includes(q) || norm(pick(p.label)).includes(q) || norm(p.label.en).includes(q) || norm(pick(m.label)).includes(q)),
            ),
        }))
        .filter((m) => m.permissions.length > 0);

    const set = (names: string[], on: boolean) =>
        setSelected((prev) => {
            const next = new Set(prev);
            for (const n of names) {
                const p = byName.get(n);
                if (!p) continue;
                if (on && (p.grantable || initial.has(n))) next.add(n);
                if (!on) next.delete(n);
            }
            return next;
        });

    const save = () => {
        setSaving(true);
        router.put(
            `/admin/roles/${role.name}/permissions`,
            { permissions: [...selected] },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
                onSuccess: () => setReview(false),
            },
        );
    };

    const remove = async () => {
        const r = await dialog.confirm({ title: t('access.roles.delete'), description: t('access.roles.deleteConfirm', { name: pick(role.label) }), danger: true, confirmLabel: t('access.roles.delete') });
        if (r.confirmed) router.delete(`/admin/roles/${role.name}`);
    };

    const custom = !role.is_default;
    const total = byName.size;

    return (
        <AppLayout
            title={pick(role.label)}
            subtitle={role.description ?? t('access.roles.perms', { n: selected.size, total })}
            crumbs={[{ label: t('access.roles.title'), href: '/admin/roles' }]}
            backHref="/admin/roles"
            wide
            actions={
                <>
                    {custom && editable ? (
                        <>
                            <Button variant="secondary" icon={<Pencil className="size-4" aria-hidden />} onClick={() => setRenaming(true)}>{t('access.roles.rename')}</Button>
                            <Button variant="danger-ghost" icon={<Trash2 className="size-4" aria-hidden />} onClick={remove}>{t('access.roles.delete')}</Button>
                        </>
                    ) : null}
                    {reason !== 'no_permission' && !role.is_protected ? (
                        <Button variant={editable ? 'secondary' : 'primary'} icon={<Copy className="size-4" aria-hidden />} onClick={() => setCopying(true)} data-testid="role-copy">{t('access.roles.copy')}</Button>
                    ) : null}
                </>
            }
        >
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <Badge tone={role.is_protected ? 'warning' : role.is_default ? 'neutral' : 'info'}>{role.is_protected ? t('access.roles.protected') : role.is_default ? t('access.roles.default') : t('access.roles.custom')}</Badge>
                {role.is_customized && role.is_default ? <Badge tone="accent">{t('access.roles.customized')}</Badge> : null}
                <Badge>{t('access.roles.users', { n: role.users_count })}</Badge>
                <span className="ltr-iso text-[12px] text-ink-3">{role.name}</span>
            </div>

            {!editable && reason ? (
                <p className="mb-4 flex items-start gap-2 rounded-[14px] bg-surface-2 px-4 py-3 text-[13.5px] text-ink-2" role="note" data-testid="role-readonly">
                    <Lock className="mt-0.5 size-4 shrink-0 text-ink-3" aria-hidden />
                    {t(`access.roles.readOnly.${reason}` as MessageKey)}
                </p>
            ) : role.is_customized && role.is_default ? (
                <p className="mb-4 rounded-[14px] bg-accent-soft px-4 py-3 text-[13.5px] text-accent">{t('access.roles.customizedHint')}</p>
            ) : null}

            <div className="glass sticky top-14 z-10 -mx-4 mb-4 flex flex-wrap items-center gap-3 border-b border-line px-4 py-3 sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
                <div className="min-w-0 flex-1 basis-60">
                    <Input label={t('access.roles.search')} hideLabel placeholder={t('access.roles.search')} leading={<Search className="size-4" aria-hidden />} value={query} onChange={(e) => setQuery(e.target.value)} type="search" data-testid="perm-search" />
                </div>
                <Switch label={t('access.roles.onlyGranted')} checked={onlyGranted} onChange={setOnlyGranted} />
                <span className="text-[13px] text-ink-3">{t('access.roles.perms', { n: selected.size, total })}</span>
            </div>

            {visible.length === 0 ? <p className="py-10 text-center text-[14px] text-ink-3">{t('access.roles.none')}</p> : null}

            <div className="columns-1 gap-4 xl:columns-2 3xl:columns-3 [&>*]:mb-4 [&>*]:break-inside-avoid" data-testid="perm-matrix">
                {visible.map((m) => {
                    const names = m.permissions.map((p) => p.name);
                    const on = names.filter((n) => selected.has(n)).length;
                    const all = modules.find((x) => x.key === m.key)?.permissions.length ?? names.length;
                    return (
                        <Card key={m.key} flush data-module={m.key}>
                            <div className="flex items-center gap-3 border-b border-line px-4 py-2.5 sm:px-5">
                                <h2 className="min-w-0 flex-1 truncate text-[15px] font-semibold text-ink">{pick(m.label)}</h2>
                                <span className="ltr-iso text-[12px] text-ink-3">{t('access.roles.moduleCount', { n: modules.find((x) => x.key === m.key)?.permissions.filter((p) => selected.has(p.name)).length ?? on, total: all })}</span>
                                <ModuleToggle
                                    label={on === names.length ? t('access.roles.clearAll') : t('access.roles.selectAll')}
                                    checked={on === names.length}
                                    indeterminate={on > 0 && on < names.length}
                                    disabled={!editable}
                                    onChange={(v) => set(names, v)}
                                />
                            </div>
                            <ul className="divide-y divide-line">
                                {m.permissions.map((p) => {
                                    const checked = selected.has(p.name);
                                    const locked = !p.grantable && !checked;
                                    const changed = checked !== initial.has(p.name);
                                    return (
                                        <li key={p.name}>
                                            <label
                                                className={cn(
                                                    'flex min-h-12 items-center gap-3 px-4 py-2 sm:px-5',
                                                    editable && !locked ? 'cursor-pointer hover:bg-hover' : 'cursor-default',
                                                    changed && (checked ? 'bg-success-soft' : 'bg-danger-soft'),
                                                )}
                                                title={locked && editable ? t('access.roles.notYours') : undefined}
                                            >
                                                <input
                                                    type="checkbox"
                                                    className="size-[18px] shrink-0 cursor-pointer rounded-[6px] accent-[var(--accent-solid)] disabled:cursor-not-allowed"
                                                    checked={checked}
                                                    disabled={!editable || locked}
                                                    onChange={(e) => set([p.name], e.target.checked)}
                                                    data-permission={p.name}
                                                />
                                                <span className="min-w-0 flex-1">
                                                    <span className="block text-[14px] text-ink" dir="auto">{pick(p.label)}</span>
                                                    <span className="ltr-iso block truncate text-[11.5px] text-ink-3">{p.name}</span>
                                                </span>
                                                {locked && editable ? <Lock className="size-3.5 shrink-0 text-ink-3" aria-label={t('access.roles.notYours')} /> : null}
                                                {changed ? (checked ? <Plus className="size-4 shrink-0 text-success" aria-hidden /> : <Minus className="size-4 shrink-0 text-danger" aria-hidden />) : null}
                                            </label>
                                        </li>
                                    );
                                })}
                            </ul>
                        </Card>
                    );
                })}
            </div>

            {editable && dirty > 0 ? (
                <div className="glass anim-slide fixed inset-x-3 bottom-20 z-30 mx-auto flex max-w-xl items-center gap-3 rounded-[18px] px-4 py-3 shadow-[var(--shadow-lg)] md:bottom-6" role="status" data-testid="role-dirty-bar">
                    <span className="min-w-0 flex-1 text-[14px] font-medium text-ink">{t('access.roles.unsaved', { n: dirty })}</span>
                    <Button variant="ghost" size="sm" onClick={() => setSelected(new Set(initial))}>{t('access.roles.reset')}</Button>
                    <Button variant="primary" size="sm" onClick={() => setReview(true)} data-testid="role-review">{t('access.roles.save')}</Button>
                </div>
            ) : null}

            <Modal
                open={review}
                onClose={() => setReview(false)}
                title={t('access.roles.review')}
                description={t('access.roles.reviewDesc')}
                size="md"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setReview(false)}>{t('core.common.cancel')}</Button>
                        <Button variant="primary" loading={saving} onClick={save} data-testid="role-confirm">{t('access.roles.confirm')}</Button>
                    </>
                }
            >
                <div className="flex flex-col gap-4" data-testid="role-diff">
                    {[
                        { list: added, title: t('access.roles.added'), tone: 'text-success', Icon: Plus },
                        { list: removed, title: t('access.roles.removed'), tone: 'text-danger', Icon: Minus },
                    ]
                        .filter((b) => b.list.length > 0)
                        .map((b) => (
                            <div key={b.title}>
                                <p className={cn('mb-1.5 text-[13px] font-semibold', b.tone)}>
                                    {b.title} (<span className="ltr-iso">{b.list.length}</span>)
                                </p>
                                <ul className="flex flex-col gap-1">
                                    {b.list.map((n) => {
                                        const p = byName.get(n);
                                        return (
                                            <li key={n} className="flex items-center gap-2 rounded-[10px] bg-surface-2 px-3 py-2 text-[13.5px] text-ink">
                                                <b.Icon className={cn('size-4 shrink-0', b.tone)} aria-hidden />
                                                <span className="min-w-0 flex-1" dir="auto">{p ? pick(p.label) : n}</span>
                                                <span className="shrink-0 text-[12px] text-ink-3">{p ? pick(p.module.label) : ''}</span>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </div>
                        ))}
                </div>
            </Modal>

            <NewRoleModal open={copying} cloneFrom={role.name} roles={[{ name: role.name, label: role.label }]} onClose={() => setCopying(false)} />
            {renaming ? <RenameModal role={role} onClose={() => setRenaming(false)} /> : null}
        </AppLayout>
    );
}

function RenameModal({ role, onClose }: { role: Props['role']; onClose: () => void }) {
    const { t } = useT();
    const [data, setData] = useState({ label_en: role.label_en ?? role.label.en, label_ur: role.label_ur ?? '', description: role.description ?? '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    return (
        <Modal
            open
            onClose={onClose}
            title={t('access.roles.rename')}
            size="sm"
            footer={
                <>
                    <Button variant="secondary" onClick={onClose}>{t('core.common.cancel')}</Button>
                    <Button
                        variant="primary"
                        loading={busy}
                        onClick={() => {
                            setBusy(true);
                            router.put(`/admin/roles/${role.name}`, data, { preserveScroll: true, onError: setErrors, onSuccess: onClose, onFinish: () => setBusy(false) });
                        }}
                    >
                        {t('core.common.save')}
                    </Button>
                </>
            }
        >
            <div className="flex flex-col gap-4">
                <Input label={t('access.roles.name')} value={data.label_en} onChange={(e) => setData({ ...data, label_en: e.target.value })} error={errors.label_en} />
                <Input label={t('access.roles.nameUr')} dir="rtl" value={data.label_ur} onChange={(e) => setData({ ...data, label_ur: e.target.value })} error={errors.label_ur} />
                <Input label={t('access.roles.description')} value={data.description} onChange={(e) => setData({ ...data, description: e.target.value })} error={errors.description} />
            </div>
        </Modal>
    );
}
