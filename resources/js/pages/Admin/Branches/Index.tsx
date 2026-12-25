import { Plus } from 'lucide-react';
import { Badge, LinkButton, StatusPill } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import AppLayout from '@/layouts/AppLayout';
import { formatNumber, formatPhone } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface BranchRow {
    id: string;
    code: string;
    name: string;
    city: string | null;
    phone: string | null;
    is_main: boolean;
    is_active: boolean;
    users_count: number;
}

/** Branches of the institute with search and status; a row opens the branch when the user may edit it. */
export default function BranchesIndex({ branches, can }: { branches: BranchRow[]; can: { create: boolean; update: boolean } }) {
    const { t } = useT();
    const list = useInertiaList({ only: ['branches'] });
    const filters: FilterDef[] = [
        { key: 'q', type: 'text', label: t('core.common.search') },
        { key: 'status', type: 'select', label: t('core.common.status'), options: [{ value: 'active', label: t('core.common.active') }, { value: 'inactive', label: t('core.common.inactive') }] },
    ];
    const columns: DataListColumn<BranchRow>[] = [
        { key: 'code', header: t('core.common.code'), width: '7rem', card: 'subtitle', cell: (b) => <span className="ltr-iso">{b.code}</span> },
        {
            key: 'name', header: t('core.common.name'), required: true, card: 'title', value: (b) => b.name,
            cell: (b) => <span className="flex items-center gap-2"><span className="font-medium">{b.name}</span>{b.is_main ? <Badge tone="info">{t('core.branches.main')}</Badge> : null}</span>,
        },
        { key: 'city', header: t('core.common.city'), cell: (b) => b.city ?? '—' },
        { key: 'phone', header: t('core.common.phone'), show: 'lg', cell: (b) => (b.phone ? <span className="ltr-iso">{formatPhone(b.phone)}</span> : '—') },
        { key: 'users', header: t('core.roles.users'), align: 'end', cell: (b) => formatNumber(b.users_count) },
        { key: 'status', header: t('core.common.status'), card: 'badge', cell: (b) => <StatusPill status={b.is_active ? 'active' : 'inactive'} label={b.is_active ? t('core.common.active') : t('core.common.inactive')} /> },
    ];

    return (
        <AppLayout
            title={t('core.branches.title')}
            subtitle={t('core.branches.subtitle')}
            crumbs={can.update || can.create ? [{ label: t('admin.hub.title'), href: '/admin/setup' }] : undefined}
            actions={can.create ? <LinkButton href="/admin/branches/create" variant="primary" icon={<Plus className="size-4" aria-hidden />}>{t('core.branches.new')}</LinkButton> : null}
        >
            <DataList
                id="branches" title={t('core.branches.title')} list={list} columns={columns} rows={branches} meta={null} rowKey={(b) => b.id} filters={filters} searchKey="q"
                quickKey="status" rowHref={can.update ? (b) => `/admin/branches/${b.id}/edit` : undefined} emptyTitle={t('core.branches.empty')} simple
            />
        </AppLayout>
    );
}
