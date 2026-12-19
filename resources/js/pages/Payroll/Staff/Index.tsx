import { useState } from 'react';
import { UserPlus } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { Money, PayrollNav, type Option, type Paged } from '@/components/payroll/parts';
import { Badge, Button } from '@/components/ui';
import { PayChips, ProfileModal } from '@/components/payroll/staff';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Row { id: string; name: string; designation: string | null; branch: string | null; is_active: boolean; joined_on: string; linked: boolean; pay: string[]; security: string }
interface Props { staff: Paged<Row>; branches: Option[]; users: Option[]; can: { manage: boolean; approve: boolean; pay: boolean; rules: boolean } }

export default function StaffIndex({ staff, branches, users, can }: Props) {
    const { t } = useT();
    const list = useInertiaList({ only: ['staff'], defaults: { sort: 'name' } });
    const [add, setAdd] = useState(false);
    const filters: FilterDef[] = [
        { key: 'active', label: t('payroll.staff.active'), type: 'select', options: [{ value: 'yes', label: t('payroll.staff.active') }, { value: 'no', label: t('payroll.staff.inactive') }] },
    ];
    const columns: DataListColumn<Row>[] = [
        { key: 'name', header: t('payroll.staff.name'), sortKey: 'name', card: 'title', required: true,
            cell: (r) => <span className="block"><span className="font-medium">{r.name}</span>{!r.is_active ? <Badge tone="neutral" className="ms-2">{t('payroll.staff.inactive')}</Badge> : null}</span>, value: (r) => r.name },
        { key: 'designation', header: t('payroll.staff.designation'), card: 'subtitle', cell: (r) => r.designation ?? '—', value: (r) => r.designation },
        { key: 'pay', header: t('payroll.staff.pay'), cell: (r) => <PayChips pay={r.pay} />, value: (r) => r.pay.join(', ') },
        { key: 'branch', header: t('payroll.branch'), show: 'lg', cell: (r) => r.branch, value: (r) => r.branch },
        { key: 'joined_on', header: t('payroll.staff.joined'), sortKey: 'joined_on', show: 'lg', cell: (r) => formatDate(r.joined_on), value: (r) => r.joined_on },
        { key: 'security', header: t('payroll.security'), align: 'end', show: 'lg', cell: (r) => (Number(r.security) ? <Money value={r.security} /> : '—'), value: (r) => r.security },
    ];
    return (
        <AppLayout title={t('payroll.staff.title')} subtitle={t('payroll.staff.subtitle', { n: staff.meta.total })}
            actions={can.rules ? <Button variant="primary" icon={<UserPlus className="size-4" aria-hidden />} onClick={() => setAdd(true)}>{t('payroll.staff.add')}</Button> : undefined}>
            <PayrollNav active="staff" />
            <DataList id="payroll-staff" title={t('payroll.staff.title')} list={list} rows={staff.data} meta={staff.meta} rowKey={(r) => r.id}
                rowHref={(r) => `/payroll/staff/${r.id}`} searchKey="q" searchPlaceholder={t('payroll.staff.search')} filters={filters} columns={columns}
                emptyTitle={t('payroll.staff.empty')} />
            {can.rules ? <ProfileModal open={add} onClose={() => setAdd(false)} branches={branches} users={users} /> : null}
        </AppLayout>
    );
}
