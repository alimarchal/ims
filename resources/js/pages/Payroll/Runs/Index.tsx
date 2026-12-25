import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus, Settings2, Wallet } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { Money, PayrollNav, RunStatus, SettingsModal, monthName, periodName, type Option, type Paged } from '@/components/payroll/parts';
import { DateInput, today } from '@/components/form';
import { Button, Checkbox, EmptyState, Input, Modal, Select } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Next { from: string; to: string; bridge: boolean; future: boolean; last: string | null }
interface Row { id: string; number: string; period: string; from: string; to: string; only: string | null; branch: string | null; status: string; people: number; net: string; paid: number; voucher: string | null }
interface Props {
    runs: Paged<Row>;
    branches: Option[];
    months: string[];
    next: Record<string, Next>;
    settings: { basis: string; fee_kinds: string[]; kinds: string[]; start_day: number };
    can: { manage: boolean; approve: boolean; pay: boolean; rules: boolean };
}

export default function PayrollRuns({ runs, branches, months, next, settings, can }: Props) {
    const { t, locale } = useT();
    const list = useInertiaList({ only: ['runs'], defaults: { sort: '-period' } });
    const [make, setMake] = useState(false);
    const [settingsOpen, setSettingsOpen] = useState(false);

    const filters: FilterDef[] = [
        { key: 'month', label: t('payroll.month'), type: 'select', options: months.map((m) => ({ value: m, label: monthName(m, locale) })) },
        ...(branches.length > 1 ? [{ key: 'branch', label: t('payroll.branch'), type: 'multiselect' as const, options: branches }] : []),
        { key: 'status', label: t('payroll.status'), type: 'multiselect', options: ['draft', 'posted', 'paid'].map((s) => ({ value: s, label: t(`payroll.status.${s}` as 'payroll.status.draft') })) },
        { key: 'year', label: t('payroll.year'), type: 'select', options: [...new Set(months.map((m) => m.slice(0, 4)))].map((y) => ({ value: y, label: y })) },
    ];
    const columns: DataListColumn<Row>[] = [
        { key: 'period', header: t('payroll.month'), sortKey: 'period', card: 'title', required: true, cell: (r) => <span className="font-medium">{periodName(r.from, r.to, locale)}{r.only ? <span className="block text-[12px] font-normal text-ink-3">{t('payroll.alone.only', { name: r.only })}</span> : null}</span>, value: (r) => r.period.slice(0, 7) },
        { key: 'number', header: '#', sortKey: 'number', card: 'subtitle', cell: (r) => <span className="ltr-iso text-ink-2">{r.number}</span>, value: (r) => r.number },
        { key: 'branch', header: t('payroll.branch'), show: 'lg', cell: (r) => r.branch, value: (r) => r.branch },
        { key: 'status', header: t('payroll.status'), card: 'badge', cell: (r) => <RunStatus status={r.status} />, value: (r) => r.status },
        { key: 'people', header: t('payroll.people'), align: 'end', cell: (r) => <span className="tabular-nums">{r.people}</span>, value: (r) => r.people },
        { key: 'paid', header: t('payroll.paid'), align: 'end', show: 'lg', cell: (r) => (r.status === 'draft' ? '—' : <span className="tabular-nums">{t('payroll.paidOf', { paid: r.paid, n: r.people })}</span>), value: (r) => r.paid },
        { key: 'net', header: t('payroll.net'), align: 'end', cell: (r) => <Money value={r.net} strong />, value: (r) => r.net, total: (r) => r.net },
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
            {can.manage ? <MakeModal open={make} onClose={() => setMake(false)} branches={branches} next={next} /> : null}
            {can.rules ? <SettingsModal open={settingsOpen} onClose={() => setSettingsOpen(false)} settings={settings} /> : null}
        </AppLayout>
    );
}

function MakeModal({ open, onClose, branches, next }: { open: boolean; onClose: () => void; branches: Option[]; next: Record<string, Next> }) {
    const { t, locale } = useT();
    const [branch, setBranch] = useState(branches[0]?.value ?? '');
    const [own, setOwn] = useState<{ from: string; to: string } | null>(null);
    const [gapOk, setGapOk] = useState(false);
    const [notes, setNotes] = useState('');
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const plan = next[branch];
    const days = own ?? plan;
    const gap = own !== null && plan?.last != null && own.from > plan.from;
    const save = () => {
        setBusy(true);
        router.post('/payroll/runs', { from: days?.from, to: days?.to, skip_gap: gap && gapOk, branch_id: branch, notes: notes || null }, { onError: (e) => setErrors(e as Record<string, string>), onFinish: () => setBusy(false) });
    };
    return (
        <Modal open={open} onClose={onClose} title={t('payroll.make.title')} description={t('payroll.make.hint')}
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={!days || (own === null && plan?.future) || (gap && !gapOk)} onClick={save}>{t('payroll.make')}</Button></>}>
            <div className="flex flex-col gap-3">
                {branches.length > 1 ? <Select label={t('payroll.branch')} value={branch} options={branches} onChange={(e) => { setBranch(e.target.value); setOwn(null); setGapOk(false); }} error={errors.branch_id} /> : null}
                {days ? (
                    <div className="rounded-[14px] bg-surface-2 px-4 py-3">
                        <p className="text-[13px] text-ink-3">{t('payroll.period.pays')}</p>
                        <p className="text-[17px] font-semibold">{periodName(days.from, days.to, locale)}</p>
                        {own === null && plan?.bridge ? <p className="mt-1 text-[13px] text-ink-2">{t('payroll.period.bridge')}</p> : null}
                        {own === null && plan?.future ? <p className="mt-1 text-[13px] text-warning">{t('payroll.period.future')}</p> : null}
                    </div>
                ) : null}
                <Checkbox label={t('payroll.period.own')} checked={own !== null} onChange={(e) => { setOwn(e.target.checked && plan ? { from: plan.from, to: plan.to } : null); setGapOk(false); }} />
                {own ? (
                    <div className="grid grid-cols-2 gap-3">
                        <DateInput label={t('payroll.period.from')} value={own.from} max={today()} onChange={(v) => setOwn({ ...own, from: v })} error={errors.from} />
                        <DateInput label={t('payroll.period.to')} value={own.to} onChange={(v) => setOwn({ ...own, to: v })} error={errors.to} />
                    </div>
                ) : null}
                {gap ? (
                    <div className="rounded-[14px] bg-warning-soft px-4 py-3">
                        <p className="mb-2 text-[13.5px]">{t('payroll.period.gap', { a: formatDate(plan.from), b: formatDate(own.from) })}</p>
                        <Checkbox label={t('payroll.period.gapOk')} checked={gapOk} onChange={(e) => setGapOk(e.target.checked)} />
                    </div>
                ) : null}
                <Input label={t('payroll.notes')} value={notes} maxLength={500} onChange={(e) => setNotes(e.target.value)} />
            </div>
        </Modal>
    );
}
