import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { CalendarPlus, ListTodo, Plus, UserCheck } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef, type RowAction } from '@/components/datalist';
import { Button, LinkButton, Modal } from '@/components/ui';
import { LeadForm, emptyLead, type LeadOptions } from '@/components/crm/LeadForm';
import { LeadStatus, Phone, Tile, useProgramName } from '@/components/crm/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, relativeTime } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import { useToast } from '@/components/ui';
import type { PageMeta } from '@/types/core';

interface Lead {
    id: string; name: string; phone: string | null; email: string | null; source: string; status: string; created_at: string;
    assignee: string | null; next_follow_up_on: string | null; programs: { id: string; name: string; name_ur: string | null }[];
}

interface Props {
    leads: { data: Lead[]; meta: PageMeta };
    counts: Record<string, number>;
    options: LeadOptions & { statuses: string[] };
    today: string;
    can: { manage: boolean; convert: boolean; appointments: boolean };
    branch_required: boolean;
}

const TONE: Record<string, string> = { new: 'text-info', contacted: 'text-accent', appointment: 'text-warning', visited: 'text-accent', admitted: 'text-success', lost: 'text-danger' };

export default function LeadsIndex({ leads, counts, options, today, can, branch_required }: Props) {
    const { t } = useT();
    const toast = useToast();
    const programName = useProgramName();
    const list = useInertiaList({ only: ['leads', 'counts'], defaults: { sort: '-created_at' } });
    const [adding, setAdding] = useState(false);
    const active = list.query.filters.status;

    const columns: DataListColumn<Lead>[] = [
        { key: 'name', header: t('crm.lead.name'), card: 'title', required: true, sortKey: 'name', cell: (l) => <span className="font-medium">{l.name}</span>, value: (l) => l.name },
        { key: 'phone', header: t('crm.lead.phone'), card: 'subtitle', cell: (l) => <Phone value={l.phone} />, value: (l) => l.phone ?? '' },
        { key: 'programs', header: t('crm.lead.programs'), card: 'meta', show: 'lg', wrap: true, cell: (l) => <span className="text-[13px] text-ink-2">{l.programs.map(programName).join(', ') || '-'}</span>, value: (l) => l.programs.map((p) => p.name).join(', ') },
        { key: 'source', header: t('crm.lead.source'), card: 'meta', show: 'xl', cell: (l) => <span className="text-[13px] text-ink-2">{t(`crm.source.${l.source}` as MessageKey)}</span>, value: (l) => l.source },
        { key: 'status', header: t('crm.col.status'), card: 'badge', sortKey: 'status', cell: (l) => <LeadStatus status={l.status} />, value: (l) => l.status },
        { key: 'assignee', header: t('crm.lead.assignedTo'), card: 'meta', show: 'lg', cell: (l) => <span className="text-[13px] text-ink-2">{l.assignee ?? <span className="text-ink-3">{t('crm.unassigned')}</span>}</span>, value: (l) => l.assignee ?? '' },
        {
            key: 'follow', header: t('crm.lead.followUp'), card: 'meta', sortKey: 'next_follow_up_on', cell: (l) => l.next_follow_up_on
                ? <span className={l.next_follow_up_on <= today && ['new', 'contacted', 'appointment', 'visited'].includes(l.status) ? 'text-[13px] font-medium text-danger' : 'text-[13px] text-ink-2'}>{formatDate(l.next_follow_up_on)}</span>
                : <span className="text-ink-3">-</span>,
            value: (l) => l.next_follow_up_on ?? '',
        },
        { key: 'created', header: t('crm.col.added'), card: 'hidden', show: 'xl', sortKey: 'created_at', cell: (l) => <span className="text-[13px] text-ink-3" title={formatDate(l.created_at, true)} data-print={formatDate(l.created_at, true)}>{relativeTime(l.created_at)}</span>, value: (l) => l.created_at },
    ];

    const filters: FilterDef[] = useMemo(() => [
        { key: 'q', label: t('crm.lead.search'), type: 'text' },
        { key: 'status', label: t('crm.col.status'), type: 'multiselect', options: options.statuses.map((s) => ({ value: s, label: t(`crm.status.${s}` as MessageKey) })) },
        { key: 'source', label: t('crm.lead.source'), type: 'multiselect', options: options.sources.map((s) => ({ value: s, label: t(`crm.source.${s}` as MessageKey) })) },
        { key: 'program_id', label: t('crm.lead.programs'), type: 'select', options: options.programs.map((p) => ({ value: p.id, label: p.name })) },
        { key: 'assigned_to', label: t('crm.lead.assignedTo'), type: 'select', options: [{ value: 'none', label: t('crm.unassigned') }, ...options.staff.map((s) => ({ value: String(s.id), label: s.name }))] },
        ...(options.branches.length ? [{ key: 'branch_id', label: t('crm.lead.branch'), type: 'select' as const, options: options.branches.map((b) => ({ value: b.id, label: b.name })) }] : []),
        { key: 'follow_up_due', label: t('crm.lead.followUpDue'), type: 'boolean' },
        { key: 'created', label: t('crm.lead.createdBetween'), type: 'dateRange', fromKey: 'created_from', toKey: 'created_to' },
    ], [t, options]);

    const actions = (l: Lead): RowAction[] => [
        { key: 'open', label: t('crm.open'), href: `/crm/leads/${l.id}` },
        { key: 'book', label: t('crm.lead.book'), icon: <CalendarPlus className="size-4" />, href: `/crm/appointments?lead=${l.id}`, hidden: !can.appointments || !['new', 'contacted', 'appointment', 'visited'].includes(l.status) },
        { key: 'convert', label: t('crm.lead.convert'), icon: <UserCheck className="size-4" />, onClick: () => router.post(`/crm/leads/${l.id}/convert`), hidden: !can.convert || !['new', 'contacted', 'appointment', 'visited'].includes(l.status) },
    ].filter((a) => !a.hidden);

    return (
        <AppLayout
            title={t('crm.leads.title')}
            subtitle={t('crm.leads.subtitle')}
            actions={(
                <div className="flex gap-2">
                    <LinkButton href="/crm/today" variant="secondary" icon={<ListTodo className="size-4" />}>{t('crm.today.title')}</LinkButton>
                    {can.manage ? <Button variant="primary" icon={<Plus className="size-4" />} onClick={() => setAdding(true)}>{t('crm.lead.add')}</Button> : null}
                </div>
            )}
        >
            <div className="mb-4 grid grid-cols-3 gap-3 lg:grid-cols-6">
                {options.statuses.map((s) => (
                    <Tile key={s} label={t(`crm.status.${s}` as MessageKey)} value={counts[s] ?? 0} tone={TONE[s]} active={active === s} onClick={() => list.setFilters(active === s ? {} : { status: s })} />
                ))}
            </div>

            <DataList
                id="crm-leads" title={t('crm.leads.title')} list={list} rows={leads.data} meta={leads.meta} rowKey={(l) => l.id} rowHref={(l) => `/crm/leads/${l.id}`}
                searchKey="q" quickKey="status" searchPlaceholder={t('crm.lead.search')} filters={filters} columns={columns} rowActions={actions}
                emptyTitle={t('crm.leads.empty')} emptyDescription={t('crm.leads.emptyHint')}
                emptyAction={can.manage ? <Button variant="primary" icon={<Plus className="size-4" />} onClick={() => setAdding(true)}>{t('crm.lead.add')}</Button> : undefined}
            />

            <Modal open={adding} onClose={() => setAdding(false)} title={t('crm.lead.add')} description={t('crm.lead.addHint')} size="md">
                {adding ? (
                    <LeadForm options={options} branchRequired={branch_required} initial={emptyLead()} submitUrl="/crm/leads" method="POST"
                        onCancel={() => setAdding(false)} onDone={() => { setAdding(false); toast.success(t('crm.lead.added')); router.reload({ only: ['leads', 'counts'] }); }} />
                ) : null}
            </Modal>
        </AppLayout>
    );
}
