import { useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { Plus, Search, Users } from 'lucide-react';
import { Badge, Card, EmptyState, Input, LinkButton, Pagination, Select } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { I18nLabel, PageMeta } from '@/types/core';

export interface UserRow {
    uuid: string;
    name: string;
    email: string;
    phone: string | null;
    is_active: boolean;
    roles: string[];
    branches: { id: string; name: string; code: string }[];
    last_login_at: string | null;
}

export interface UserOptions {
    roles: { value: string; label: I18nLabel; description?: string | null }[];
    role_labels?: Record<string, I18nLabel>;
    modules?: Record<string, I18nLabel>;
    branches: { id: string; name: string; code: string }[];
    permissions: { name: string; module: string; label: I18nLabel }[];
}

interface Props {
    users: { data: UserRow[]; meta: PageMeta };
    filters: { q?: string; role?: string; branch?: string; status?: string };
    options: UserOptions;
    can: { create: boolean; update: boolean; manage_access: boolean };
}

export default function UsersIndex({ users, filters, options, can }: Props) {
    const { t, pick } = useT();
    const [q, setQ] = useState(filters.q ?? '');
    const roleLabel = (r: string) => pick(options.role_labels?.[r] ?? options.roles.find((o) => o.value === r)?.label) || r;

    const apply = (next: Partial<Props['filters']>, page?: number) => {
        const f = { ...filters, q, ...next };
        const filter = Object.fromEntries(Object.entries(f).filter(([, v]) => v));
        router.get('/admin/users', { filter, page }, { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <AppLayout
            title={t('core.users.title')}
            subtitle={t('core.users.subtitle')}
            actions={can.create ? <LinkButton href="/admin/users/create" variant="primary" icon={<Plus className="size-4" aria-hidden />}>{t('core.users.new')}</LinkButton> : null}
        >
            <Card flush>
                <form
                    className="grid gap-3 border-b border-line p-4 sm:grid-cols-[1fr_auto_auto_auto]"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        apply({});
                    }}
                >
                    <Input label={t('core.common.search')} hideLabel placeholder={t('core.common.search')} leading={<Search className="size-4" aria-hidden />} value={q} onChange={(e) => setQ(e.target.value)} type="search" />
                    <Select label={t('core.users.roles')} hideLabel value={filters.role ?? ''} placeholder={t('core.users.roles')} options={options.roles.map((r) => ({ value: r.value, label: pick(r.label) }))} onChange={(e) => apply({ role: e.target.value })} />
                    <Select label={t('core.users.branches')} hideLabel value={filters.branch ?? ''} placeholder={t('core.users.branches')} options={options.branches.map((b) => ({ value: b.id, label: b.name }))} onChange={(e) => apply({ branch: e.target.value })} />
                    <Select label={t('core.common.status')} hideLabel value={filters.status ?? ''} placeholder={t('core.common.status')} options={[{ value: 'active', label: t('core.common.active') }, { value: 'inactive', label: t('core.common.inactive') }]} onChange={(e) => apply({ status: e.target.value })} />
                </form>

                {users.data.length === 0 ? (
                    <EmptyState icon={Users} title={t('core.users.empty')} compact />
                ) : (
                    <ul className="divide-y divide-line">
                        {users.data.map((u) => (
                            <li key={u.uuid}>
                                <Link href={`/admin/users/${u.uuid}`} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 transition hover:bg-hover sm:px-6">
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium text-ink">{u.name}</p>
                                        <p className="ltr-iso truncate text-[13px] text-ink-3">{u.email}</p>
                                    </div>
                                    <div className="flex flex-wrap gap-1">{u.roles.map((r) => <Badge key={r} tone="accent">{roleLabel(r)}</Badge>)}</div>
                                    <div className="hidden flex-wrap gap-1 md:flex">{u.branches.map((b) => <Badge key={b.id}>{b.code}</Badge>)}</div>
                                    <p className="w-32 text-[12px] text-ink-3 max-sm:hidden">{u.last_login_at ? <span className="ltr-iso">{formatDate(u.last_login_at, true)}</span> : t('core.common.never')}</p>
                                    {!u.is_active ? <Badge tone="danger">{t('core.common.inactive')}</Badge> : null}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination meta={users.meta} onPage={(page) => apply({}, page)} />
            </Card>
        </AppLayout>
    );
}
