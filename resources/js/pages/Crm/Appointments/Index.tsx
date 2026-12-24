import { useState } from 'react';
import { router } from '@inertiajs/react';
import { ListTodo, Plus } from 'lucide-react';
import { Button, Card, LinkButton, useToast } from '@/components/ui';
import { FilterBar, type FilterDef } from '@/components/datalist';
import { AppointmentDialog, type ApptOptions, type ApptRow } from '@/components/crm/AppointmentDialog';
import { Calendar } from '@/components/crm/Calendar';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';

interface Props {
    appointments: ApptRow[];
    range: { view: 'day' | 'week'; date: string; from: string; to: string; today: string; tz: string };
    options: ApptOptions;
    filters: { staff: string | null };
    can: { manage: boolean; leads: boolean; students: boolean };
    prefill: { type: 'lead'; id: string; name: string; phone: string | null } | null;
}

export default function AppointmentsIndex({ appointments, range, options, filters, can, prefill }: Props) {
    const { t } = useT();
    const toast = useToast();
    const [editing, setEditing] = useState<ApptRow | null>(null);
    const [draft, setDraft] = useState<{ date: string; time: string; person?: { type: 'lead' | 'student'; id: string; name: string; phone: string | null } | null } | null>(
        prefill ? { date: range.today, time: '10:00', person: prefill } : null,
    );
    const [open, setOpen] = useState(prefill !== null);

    const go = (params: Record<string, string | undefined>) =>
        router.get('/crm/appointments', { view: range.view, date: range.date, staff: filters.staff ?? undefined, ...params }, { preserveState: true, preserveScroll: true, only: ['appointments', 'range', 'filters'], replace: true });

    const [search, setSearch] = useState('');
    const needle = search.toLowerCase();
    const shown = needle === '' ? appointments : appointments.filter((a) => `${a.contact_name} ${a.contact_phone ?? ''}`.toLowerCase().includes(needle));
    const defs: FilterDef[] = [
        { key: 'staff', label: t('crm.appt.staff'), type: 'select', options: [{ value: 'me', label: t('crm.appt.mine') }, ...options.staff.map((s) => ({ value: String(s.id), label: s.name }))] },
    ];

    const create = (date?: string, time?: string) => {
        setEditing(null);
        setDraft({ date: date ?? range.today, time: time ?? '10:00' });
        setOpen(true);
    };

    return (
        <AppLayout
            title={t('crm.appt.title')} subtitle={t('crm.appt.subtitle')}
            actions={(
                <div className="flex gap-2">
                    <LinkButton href="/crm/today" variant="secondary" icon={<ListTodo className="size-4" />}>{t('crm.today.title')}</LinkButton>
                    {can.manage ? <Button variant="primary" icon={<Plus className="size-4" />} onClick={() => create()}>{t('crm.appt.add')}</Button> : null}
                </div>
            )}
        >
            <Card className="mb-3">
                <FilterBar
                    id="appointments"
                    values={{ ...(filters.staff ? { staff: filters.staff } : {}), ...(search ? { q: search } : {}) }}
                    onChange={(next) => {
                        setSearch(next.q ?? '');
                        if ((next.staff ?? null) !== filters.staff) go({ staff: next.staff });
                    }}
                    filters={defs}
                    searchKey="q"
                    searchPlaceholder={t('crm.appt.search')}
                />
            </Card>

            <Calendar
                view={range.view} from={range.from} today={range.today} appointments={shown}
                onView={(v) => go({ view: v })} onNavigate={(d) => go({ date: d })}
                onOpen={(a) => { setEditing(appointments.find((x) => x.id === a.id) ?? null); setDraft(null); setOpen(true); }}
                onSlot={can.manage ? create : undefined}
            />

            <AppointmentDialog
                open={open} onClose={() => { setOpen(false); setEditing(null); setDraft(null); if (prefill) router.get('/crm/appointments', {}, { replace: true, preserveState: true }); }}
                options={options} branchRequired={options.branches.length > 0} canLeads={can.leads} canStudents={can.students} editing={editing} draft={draft} canManage={can.manage}
                onSaved={() => { setOpen(false); setEditing(null); setDraft(null); toast.success(t('crm.appt.saved')); router.get('/crm/appointments', { view: range.view, date: range.date, staff: filters.staff ?? undefined }, { preserveScroll: true, replace: true }); }}
            />
        </AppLayout>
    );
}
