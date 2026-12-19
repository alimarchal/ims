import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus, Settings2, Wallet } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { Money, PayrollNav, RunStatus, SettingsModal, monthName, type Option, type Paged } from '@/components/payroll/parts';
import { Button, EmptyState, Input, Modal, Select } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';

interface Row { id: string; number: string; period: string; branch: string | null; status: string; people: number; net: string; paid: number; voucher: string | null }
interface Props {
    runs: Paged<Row>;
    branches: Option[];
    next_month: string;
    settings: { basis: string; fee_kinds: string[]; kinds: string[] };
    can: { manage: boolean; approve: boolean; pay: boolean; rules: boolean };
}

export default function PayrollRuns({ runs, branches, next_month, settings, can }: Props) {
    const { t, locale } = useT();
    const list = useInertiaList({ only: ['runs'], defaults: { sort: '-period' } });
    const [make, setMake] = useState(false);
    const [settingsOpen, setSettingsOpen] = useState(false);

    const filters: FilterDef[] = [
        { key: 'status', label: t('payroll.status'), type: 'multiselect', options: ['draft', 'posted', 'paid'].map((s) => ({ value: s, label: t(`payroll.status.${s}` as 'payroll.status.draft') })) },
    ];
    const columns: DataListColumn<Row>[] = [
        { key: 'period', header: t('payroll.month'), sortKey: 'period', card: 'title', required: true, cell: (r) => <span className="font-medium">{monthName(r.period, locale)}</span>, value: (r) => r.period.slice(0, 7) },
        { key: 'number', header: '#', sortKey: 'number', card: 'subtitle', cell: (r) => <span className="ltr-iso text-ink-2">{r.number}</span>, value: (r) => r.number },
        { key: 'branch', header: t('payroll.branch'), show: 'lg', cell: (r) => r.branch, value: (r) => r.branch },
        { key: 'status', header: t('payroll.status'), card: 'badge', cell: (r) => <RunStatus status={r.status} />, value: (r) => r.status },
        { key: 'people', header: t('payroll.people'), align: 'end', cell: (r) => <span className="tabular-nums">{r.people}</span>, value: (r) => r.people },
        { key: 'paid', header: t('payroll.paid'), align: 'end', show: 'lg', cell: (r) => (r.status === 'draft' ? '—' : <span className="tabular-nums">{t('payroll.paidOf', { paid: r.paid, n: r.people })}</span>), value: (r) => r.paid },
        { key: 'net', header: t('payroll.net'), align: 'end', cell: (r) => <Money value={r.net} strong />, value: (r) => r.net },
    ];

    const actions = (
        <div className="flex flex-wrap gap-2">
            {can.rules ? <Button variant="ghost" icon={<Settings2 className="size-4" aria-hidden />} onClick={() => setSettingsOpen(true)}>{t('payroll.settings')}</Button> : null}
            {can.manage ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => setMake(true)}>{t('payroll.make')}</Button> : null}
        </div>
    );

    return (
        <AppLayout title={t('payroll.title')} subtitle={t('payroll.subtitle')} actions={actions}>
            <PayrollNav active="runs" />
            {runs.meta.total === 0 && !Object.keys(list.query.filters ?? {}).length ? (
                <EmptyState icon={Wallet} title={t('payroll.empty')} description={t('payroll.empty.hint')}
                    action={can.manage ? <Button variant="primary" icon={<Plus className="size-4" aria-hidden />} onClick={() => setMake(true)}>{t('payroll.make')}</Button> : undefined} />
            ) : (
                <DataList id="payroll-runs" title={t('payroll.tab.runs')} list={list} rows={runs.data} meta={runs.meta} rowKey={(r) => r.id}
                    rowHref={(r) => `/payroll/runs/${r.id}`} searchKey="q" searchPlaceholder={t('payroll.search')} filters={filters} columns={columns}
                    emptyTitle={t('payroll.empty')} />
            )}
            {can.manage ? <MakeModal open={make} onClose={() => setMake(false)} branches={branches} month={next_month} /> : null}
            {can.rules ? <SettingsModal open={settingsOpen} onClose={() => setSettingsOpen(false)} settings={settings} /> : null}
        </AppLayout>
    );
}

function MakeModal({ open, onClose, branches, month: initial }: { open: boolean; onClose: () => void; branches: Option[]; month: string }) {
    const { t } = useT();
    const [month, setMonth] = useState(initial);
    const [branch, setBranch] = useState(branches[0]?.value ?? '');
    const [notes, setNotes] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const save = () => {
        setBusy(true);
        router.post('/payroll/runs', { month, branch_id: branch, notes: notes || null }, { onError: (e) => setErrors(e as Record<string, string>), onFinish: () => setBusy(false) });
    };
    return (
        <Modal open={open} onClose={onClose} title={t('payroll.make.title')} description={t('payroll.make.hint')}
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={save}>{t('payroll.make')}</Button></>}>
            <div className="grid gap-3 sm:grid-cols-2">
                <Input type="month" dir="ltr" label={t('payroll.month')} value={month} onChange={(e) => setMonth(e.target.value)} error={errors.month} />
                {branches.length > 1 ? <Select label={t('payroll.branch')} value={branch} options={branches} onChange={(e) => setBranch(e.target.value)} error={errors.branch_id} />
                    : <Input label={t('payroll.branch')} value={branches[0]?.label ?? ''} readOnly />}
                <Input label={t('payroll.notes')} value={notes} maxLength={500} onChange={(e) => setNotes(e.target.value)} fieldClassName="sm:col-span-2" />
            </div>
        </Modal>
    );
}
