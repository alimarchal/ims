import { useState } from 'react';
import { router } from '@inertiajs/react';
import { HandCoins } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { DateText, Money, PayrollNav, type Option, type Paged } from '@/components/payroll/parts';
import { Badge, Button, Modal, Select } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Row { id: string; profile_id: string; person: string | null; designation: string | null; branch: string | null; kind: string; amount: string; instalment: string; given_on: string; method: string; status: string; voucher: string | null; reason: string | null; recovered: string; outstanding: string }
interface Props { advances: Paged<Row>; people: Option[]; branches: Option[]; can: { pay: boolean } }

const STATUS = ['active', 'closed', 'void'] as const;

export default function Advances({ advances, people, branches, can }: Props) {
    const { t } = useT();
    const list = useInertiaList({ only: ['advances'], defaults: { sort: '-given_on' } });
    const [give, setGive] = useState(false);
    const [who, setWho] = useState('');
    const statusLabel = (s: string) => t(`payroll.advances.status.${(STATUS as readonly string[]).includes(s) ? s : 'active'}` as MessageKey);
    const filters: FilterDef[] = [
        { key: 'status', label: t('payroll.status'), type: 'multiselect', options: STATUS.map((s) => ({ value: s, label: statusLabel(s) })) },
        { key: 'kind', label: t('payroll.advance.kind'), type: 'select', options: ['advance', 'loan'].map((k) => ({ value: k, label: t(`payroll.advance.${k}` as MessageKey) })) },
        { key: 'person', label: t('payroll.absence.person'), type: 'multiselect', options: people },
        ...(branches.length > 1 ? [{ key: 'branch', label: t('payroll.branch'), type: 'multiselect' as const, options: branches }] : []),
        { key: 'method', label: t('payroll.method'), type: 'select', options: ['cash', 'bank'].map((m) => ({ value: m, label: t(`payroll.method.${m}` as MessageKey) })) },
        { key: 'given', label: t('payroll.advance.given'), type: 'dateRange', fromKey: 'from', toKey: 'to' },
    ];
    const columns: DataListColumn<Row>[] = [
        { key: 'person', header: t('payroll.staff.name'), card: 'title', required: true, cell: (r) => <span className="block"><span className="font-medium">{r.person}</span>{r.designation ? <span className="block text-[12px] text-ink-3">{r.designation}</span> : null}</span>, value: (r) => r.person },
        { key: 'given_on', header: t('payroll.advance.given'), sortKey: 'given_on', card: 'subtitle', cell: (r) => <span><DateText value={r.given_on} />{r.voucher ? <span className="ltr-iso block text-[12px] text-ink-3">{r.voucher}</span> : null}</span>, value: (r) => r.given_on },
        { key: 'kind', header: t('payroll.advance.kind'), cell: (r) => `${t(`payroll.advance.${r.kind}` as MessageKey)} · ${t(`payroll.method.${r.method}` as MessageKey)}`, value: (r) => r.kind },
        { key: 'branch', header: t('payroll.branch'), show: 'xl', cell: (r) => r.branch ?? '—', value: (r) => r.branch },
        { key: 'amount', header: t('payroll.advance.amount'), sortKey: 'amount', align: 'end', cell: (r) => <Money value={r.amount} />, value: (r) => r.amount, total: (r) => (r.status === 'void' ? 0 : r.amount) },
        { key: 'instalment', header: t('payroll.advance.instalment'), align: 'end', show: 'lg', cell: (r) => <Money value={r.instalment} />, value: (r) => r.instalment },
        { key: 'recovered', header: t('payroll.advance.recovered'), align: 'end', show: 'lg', cell: (r) => <Money value={r.recovered} />, value: (r) => r.recovered, total: (r) => (r.status === 'void' ? 0 : r.recovered) },
        { key: 'outstanding', header: t('payroll.advance.outstanding'), align: 'end', cell: (r) => <Money value={r.outstanding} strong />, value: (r) => r.outstanding, total: (r) => (r.status === 'void' ? 0 : r.outstanding) },
        { key: 'status', header: t('payroll.status'), card: 'badge', cell: (r) => <Badge tone={r.status === 'active' ? 'warning' : r.status === 'void' ? 'neutral' : 'success'}>{statusLabel(r.status)}</Badge>, value: (r) => statusLabel(r.status) },
    ];
    const button = can.pay && people.length ? <Button variant="primary" icon={<HandCoins className="size-4" aria-hidden />} onClick={() => setGive(true)}>{t('payroll.advance.add')}</Button> : undefined;
    return (
        <AppLayout title={t('payroll.advances.title')} subtitle={t('payroll.advances.subtitle')} actions={button}>
            <PayrollNav active="advances" />
            <DataList id="payroll-advances" title={t('payroll.advances.title')} list={list} rows={advances.data} meta={advances.meta} rowKey={(r) => r.id}
                rowHref={(r) => `/payroll/staff/${r.profile_id}?tab=advances`} searchKey="q" searchPlaceholder={t('payroll.advances.search')} filters={filters} columns={columns}
                emptyTitle={t('payroll.advance.none')} emptyAction={button} />
            <Modal open={give} onClose={() => setGive(false)} title={t('payroll.advance.add')} description={t('payroll.advances.pickHint')}
                footer={<><Button variant="ghost" onClick={() => setGive(false)}>{t('common.cancel')}</Button><Button variant="primary" disabled={!who} onClick={() => router.get(`/payroll/staff/${who}?tab=advances&add=1`)}>{t('payroll.advances.continue')}</Button></>}>
                <Select label={t('payroll.advances.to')} value={who} options={people} placeholder={t('payroll.staff.search')} onChange={(e) => setWho(e.target.value)} />
            </Modal>
        </AppLayout>
    );
}
