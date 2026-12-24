import { Plus } from 'lucide-react';
import { Avatar, Badge, LinkButton, StatusPill } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatPhone } from '@/lib/format';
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
    options: UserOptions;
    can: { create: boolean; update: boolean; manage_access: boolean };
}

/** Staff accounts: search, status, role and branch filters; a row opens the account. */
export default function UsersIndex({ users, options, can }: Props) {
    const { t, pick } = useT();
    const list = useInertiaList({ only: ['users'], defaults: { sort: 'name' } });
    const roleLabel = (r: string) => pick(options.role_labels?.[r] ?? options.roles.find((o) => o.value === r)?.label) || r;

    const filters: FilterDef[] = [
        { key: 'q', type: 'text', label: t('core.common.search') },
        { key: 'status', type: 'select', label: t('core.common.status'), options: [{ value: 'active', label: t('core.common.active') }, { value: 'inactive', label: t('core.common.inactive') }] },
        { key: 'role', type: 'multiselect', label: t('core.users.roles'), options: options.roles.map((r) => ({ value: r.value, label: pick(r.label) })) },
        { key: 'branch', type: 'multiselect', label: t('core.users.branches'), options: options.branches.map((b) => ({ value: b.id, label: b.name })) },
        { key: 'last_login', type: 'dateRange', label: t('core.users.lastLogin'), fromKey: 'login_from', toKey: 'login_to' },
    ];
    const columns: DataListColumn<UserRow>[] = [
        {
            key: 'name', header: t('core.common.name'), sortKey: 'name', required: true, card: 'title', value: (u) => u.name,
            cell: (u) => (
                <span className="flex items-center gap-3">
                    <Avatar name={u.name} size="sm" />
                    <span className="min-w-0"><span className="block truncate font-medium">{u.name}</span></span>
                </span>
            ),
        },
        { key: 'email', header: t('core.common.email'), sortKey: 'email', card: 'subtitle', cell: (u) => <span className="ltr-iso text-ink-2">{u.email}</span> },
        { key: 'phone', header: t('core.common.phone'), show: 'xl', cell: (u) => (u.phone ? <span className="ltr-iso">{formatPhone(u.phone)}</span> : '—') },
        { key: 'roles', header: t('core.users.roles'), value: (u) => u.roles.map(roleLabel).join(', '), cell: (u) => <span className="flex flex-wrap gap-1">{u.roles.map((r) => <Badge key={r} tone="accent">{roleLabel(r)}</Badge>)}</span> },
        { key: 'branches', header: t('core.users.branches'), show: 'lg', value: (u) => u.branches.map((b) => b.name).join(', '), cell: (u) => <span className="flex flex-wrap gap-1">{u.branches.map((b) => <Badge key={b.id}>{b.code}</Badge>)}</span> },
        { key: 'last_login', header: t('core.users.lastLogin'), sortKey: 'last_login_at', show: 'lg', cell: (u) => (u.last_login_at ? <span className="ltr-iso">{formatDate(u.last_login_at, true)}</span> : <span className="text-ink-3">{t('core.common.never')}</span>) },
        { key: 'status', header: t('core.common.status'), card: 'badge', cell: (u) => <StatusPill status={u.is_active ? 'active' : 'inactive'} label={u.is_active ? t('core.common.active') : t('core.common.inactive')} /> },
    ];

    return (
        <AppLayout
            title={t('core.users.title')}
            subtitle={t('core.users.subtitle')}
            crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}
            actions={can.create ? <LinkButton href="/admin/users/create" variant="primary" icon={<Plus className="size-4" aria-hidden />}>{t('core.users.new')}</LinkButton> : null}
        >
            <DataList
                id="users" title={t('core.users.title')} list={list} columns={columns} rows={users.data} meta={users.meta} rowKey={(u) => u.uuid}
                filters={filters} searchKey="q" searchPlaceholder={t('admin.users.search')} quickKey="status" rowHref={(u) => `/admin/users/${u.uuid}`} emptyTitle={t('core.users.empty')}
            />
        </AppLayout>
    );
}
