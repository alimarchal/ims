import { useEffect, useRef, useState } from 'react';
import { AlertTriangle, Search } from 'lucide-react';
import { Button, Input, Modal, Select, Textarea, useDialog } from '@/components/ui';
import { DateInput, TimeInput, useApiForm } from '@/components/form';
import { ApptStatus, Phone } from '@/components/crm/parts';
import { http } from '@/lib/http';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

export interface ApptOptions { staff: { id: number; name: string }[]; rooms: { id: string; name: string }[]; kinds: string[]; branches: { id: string; name: string }[] }

export interface ApptRow {
    id: string; kind: string; status: string; contact_name: string; contact_phone: string | null; lead_id: string | null; student_id: string | null; date: string; time: string; duration: number;
    staff_id: number | null; staff: string | null; room_id: string | null; room: string | null; notes: string | null; remind_before_minutes: number | null; start: string;
}

interface Person { type: 'lead' | 'student'; id: string; name: string; phone: string | null }
interface Conflict { id: string; with: string; starts_at: string; duration: number; staff: string | null; room: string | null; same_staff: boolean; same_room: boolean }

interface FormData extends Record<string, unknown> {
    kind: string; lead_id: string; student_id: string; contact_name: string; contact_phone: string; date: string; time: string; duration_minutes: string;
    staff_id: string; room_id: string; notes: string; remind_before_minutes: string; branch_id: string;
}

interface Props {
    open: boolean;
    onClose: () => void;
    onSaved: () => void;
    options: ApptOptions;
    branchRequired: boolean;
    canLeads: boolean;
    canStudents: boolean;
    editing: ApptRow | null;
    draft: { date: string; time: string; person?: Person | null } | null;
    canManage: boolean;
}

const blank = (date: string, time: string, person?: Person | null): FormData => ({
    kind: 'counselling', lead_id: person?.type === 'lead' ? person.id : '', student_id: person?.type === 'student' ? person.id : '', contact_name: person?.name ?? '', contact_phone: person?.phone ?? '',
    date, time, duration_minutes: '30', staff_id: '', room_id: '', notes: '', remind_before_minutes: '60', branch_id: '',
});

/** Book / change / close an appointment. Shows overlaps of the same staff member or room as a warning (booking is still allowed). */
export function AppointmentDialog({ open, onClose, onSaved, options, branchRequired, canLeads, canStudents, editing, draft, canManage }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const form = useApiForm<FormData>(blank('', ''));
    const [conflicts, setConflicts] = useState<Conflict[]>([]);
    const [q, setQ] = useState('');
    const [found, setFound] = useState<Person[]>([]);
    const timer = useRef<number | undefined>(undefined);

    useEffect(() => {
        if (!open) return;
        if (editing) {
            form.setData({ kind: editing.kind, lead_id: editing.lead_id ?? '', student_id: editing.student_id ?? '', contact_name: editing.contact_name, contact_phone: editing.contact_phone ?? '', date: editing.date, time: editing.time,
                duration_minutes: String(editing.duration), staff_id: editing.staff_id ? String(editing.staff_id) : '', room_id: editing.room_id ?? '', notes: editing.notes ?? '', remind_before_minutes: editing.remind_before_minutes ? String(editing.remind_before_minutes) : '', branch_id: '' });
        } else if (draft) {
            form.setData(blank(draft.date, draft.time, draft.person));
        }
        setQ('');
        setFound([]);
        setConflicts([]);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, editing, draft]);

    const { date, time, duration_minutes, staff_id, room_id } = form.data;
    useEffect(() => {
        if (!open || !date || !time || (!staff_id && !room_id)) {
            setConflicts([]);
            return;
        }
        const id = window.setTimeout(() => {
            http<{ conflicts: Conflict[] }>('POST', '/crm/appointments/conflicts', { body: { starts_at: `${date} ${time}`, duration_minutes: Number(duration_minutes) || 30, staff_id: staff_id || null, room_id: room_id || null, except: editing?.id ?? null, branch_id: form.data.branch_id || null } })
                .then((r) => setConflicts(r.conflicts)).catch(() => setConflicts([]));
        }, 300);
        return () => window.clearTimeout(id);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, date, time, duration_minutes, staff_id, room_id, editing?.id]);

    useEffect(() => {
        window.clearTimeout(timer.current);
        if (q.trim().length < 2) {
            setFound([]);
            return;
        }
        timer.current = window.setTimeout(() => {
            http<{ data: Person[] }>('GET', '/crm/appointments/people', { query: { q } }).then((r) => setFound(r.data)).catch(() => setFound([]));
        }, 300);
        return () => window.clearTimeout(timer.current);
    }, [q]);

    const choose = (p: Person) => {
        form.setData((d) => ({ ...d, lead_id: p.type === 'lead' ? p.id : '', student_id: p.type === 'student' ? p.id : '', contact_name: p.name, contact_phone: p.phone ?? d.contact_phone }));
        setQ('');
        setFound([]);
    };

    const save = async () => {
        try {
            await form.submit(editing ? 'PUT' : 'POST', editing ? `/crm/appointments/${editing.id}` : '/crm/appointments', {
                transform: (d) => ({ kind: d.kind, lead_id: d.lead_id || null, student_id: d.student_id || null, contact_name: d.contact_name || null, contact_phone: d.contact_phone || null, starts_at: `${d.date} ${d.time}`,
                    duration_minutes: Number(d.duration_minutes) || 30, staff_id: d.staff_id || null, room_id: d.room_id || null, notes: d.notes || null, remind_before_minutes: d.remind_before_minutes ? Number(d.remind_before_minutes) : null, branch_id: d.branch_id || null }),
            });
            onSaved();
        } catch {
            /* shown by useApiForm */
        }
    };

    const setStatus = async (status: 'done' | 'no_show' | 'cancelled') => {
        if (!editing) return;
        if (status === 'cancelled') {
            const r = await dialog.confirm({ title: t('crm.appt.cancelTitle'), description: t('crm.appt.cancelBody'), confirmLabel: t('crm.appt.cancel'), danger: true });
            if (!r.confirmed) return;
        }
        try {
            await http('POST', `/crm/appointments/${editing.id}/status`, { body: { status } });
            onSaved();
        } catch (e) {
            void dialog.error(e);
        }
    };

    const closed = editing !== null && editing.status !== 'scheduled';

    return (
        <Modal open={open} onClose={onClose} size="md" title={editing ? t('crm.appt.edit') : t('crm.appt.add')} description={editing ? <ApptStatus status={editing.status} /> : undefined}
            footer={canManage ? (
                <div className="flex flex-wrap items-center justify-end gap-2">
                    {editing && !closed ? (
                        <div className="me-auto flex flex-wrap gap-1.5">
                            <Button size="sm" variant="tinted" onClick={() => void setStatus('done')}>{t('crm.appt.markDone')}</Button>
                            <Button size="sm" variant="tinted" onClick={() => void setStatus('no_show')}>{t('crm.appt.markNoShow')}</Button>
                            <Button size="sm" variant="danger-ghost" onClick={() => void setStatus('cancelled')}>{t('crm.appt.cancel')}</Button>
                        </div>
                    ) : null}
                    <Button variant="ghost" onClick={onClose}>{t('common.close')}</Button>
                    {!closed ? <Button variant="primary" loading={form.processing} onClick={() => void save()}>{t('common.save')}</Button> : null}
                </div>
            ) : undefined}>
            <div className="flex flex-col gap-4">
                {branchRequired && !editing ? (
                    <Select label={t('crm.lead.branch')} required value={form.data.branch_id} error={form.errors.branch_id} onChange={(e) => form.set('branch_id', e.target.value)} placeholder={t('crm.choose')} options={options.branches.map((b) => ({ value: b.id, label: b.name }))} />
                ) : null}
                {!editing && (canLeads || canStudents) ? (
                    <div className="relative">
                        <Input label={t('crm.appt.findPerson')} leading={<Search className="size-4" />} value={q} autoComplete="off" onChange={(e) => setQ(e.target.value)} placeholder={t('crm.appt.findHint')} />
                        {found.length ? (
                            <ul className="absolute inset-x-0 top-full z-20 mt-1 max-h-60 overflow-auto rounded-[12px] bg-surface p-1 shadow-[var(--shadow-lg)] ring-1 ring-line">
                                {found.map((p) => (
                                    <li key={p.type + p.id}>
                                        <button type="button" onClick={() => choose(p)} className="flex w-full items-center justify-between gap-2 rounded-[8px] px-3 py-2 text-start text-[14px] hover:bg-hover">
                                            <span className="truncate font-medium">{p.name}</span>
                                            <span className="shrink-0 text-[12px] text-ink-3">{t(`crm.dup.${p.type}` as MessageKey)} {p.phone ? <Phone value={p.phone} /> : null}</span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        ) : null}
                    </div>
                ) : null}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Input label={t('crm.appt.with')} required value={form.data.contact_name} maxLength={120} error={form.errors.contact_name} onChange={(e) => form.set('contact_name', e.target.value)} disabled={closed} />
                    <Input label={t('crm.lead.phone')} dir="ltr" inputMode="tel" value={form.data.contact_phone} error={form.errors.contact_phone} onChange={(e) => form.set('contact_phone', e.target.value)} disabled={closed} />
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Select label={t('crm.appt.kind')} value={form.data.kind} onChange={(e) => form.set('kind', e.target.value)} disabled={closed} options={options.kinds.map((k) => ({ value: k, label: t(`crm.appt.kind.${k}` as MessageKey) }))} />
                    <Select label={t('crm.appt.staff')} value={form.data.staff_id} onChange={(e) => form.set('staff_id', e.target.value)} placeholder={t('crm.unassigned')} disabled={closed} options={options.staff.map((s) => ({ value: String(s.id), label: s.name }))} error={form.errors.staff_id} />
                </div>
                <div className="grid grid-cols-2 gap-4 sm:grid-cols-3">
                    <DateInput label={t('crm.appt.date')} required value={form.data.date} error={form.errors.starts_at} onChange={(v) => form.set('date', v)} disabled={closed} />
                    <TimeInput label={t('crm.appt.time')} required value={form.data.time} onChange={(v) => form.set('time', v)} disabled={closed} step={300} />
                    <Select label={t('crm.appt.duration')} value={form.data.duration_minutes} onChange={(e) => form.set('duration_minutes', e.target.value)} disabled={closed}
                        options={['15', '30', '45', '60', '90', '120'].map((m) => ({ value: m, label: `${m} ${t('crm.min')}` }))} />
                </div>
                {conflicts.length ? (
                    <div role="alert" className="flex items-start gap-3 rounded-[14px] bg-warning-soft p-3.5 text-[13px]">
                        <AlertTriangle className="mt-0.5 size-4 shrink-0 text-warning" aria-hidden />
                        <div>
                            <p className="font-medium">{t('crm.appt.conflict')}</p>
                            <ul className="mt-1 list-inside list-disc text-ink-2">
                                {conflicts.map((c) => <li key={c.id}>{c.with}, {formatDate(c.starts_at, true)} ({c.duration} {t('crm.min')}) - {c.same_staff ? c.staff : c.room}</li>)}
                            </ul>
                            <p className="mt-1 text-ink-3">{t('crm.appt.conflictHint')}</p>
                        </div>
                    </div>
                ) : null}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Select label={t('crm.appt.room')} value={form.data.room_id} onChange={(e) => form.set('room_id', e.target.value)} placeholder={t('crm.appt.noRoom')} disabled={closed} options={options.rooms.map((r) => ({ value: r.id, label: r.name }))} />
                    <Select label={t('crm.appt.reminder')} value={form.data.remind_before_minutes} onChange={(e) => form.set('remind_before_minutes', e.target.value)} disabled={closed}
                        options={[{ value: '', label: t('crm.appt.noReminder') }, { value: '60', label: t('crm.appt.remind1h') }, { value: '180', label: t('crm.appt.remind3h') }, { value: '1440', label: t('crm.appt.remind1d') }]} />
                </div>
                <Textarea label={t('crm.lead.notes')} rows={2} maxLength={500} value={form.data.notes} onChange={(e) => form.set('notes', e.target.value)} disabled={closed} />
            </div>
        </Modal>
    );
}
