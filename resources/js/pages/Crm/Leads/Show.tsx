import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Ban, CalendarPlus, MessageCircle, Pencil, Phone as PhoneIcon, StickyNote, Trash2, UserCheck } from 'lucide-react';
import { Badge, Button, Card, CardHeader, DescriptionList, LinkButton, Modal, Select, Textarea, useDialog, useToast } from '@/components/ui';
import { DateInput } from '@/components/form';
import { LeadForm, type LeadFormData, type LeadOptions } from '@/components/crm/LeadForm';
import { ApptStatus, ConsentBadges, DuplicateWarning, LeadStatus, Phone, useProgramName, type DupMatch } from '@/components/crm/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    lead: {
        id: string; name: string; phone: string | null; phone2: string | null; email: string | null; source: string; status: string; notes: string | null; preferred_time: string | null; lost_reason: string | null;
        student_id: string | null; assignee: string | null; assigned_to: number | null; next_follow_up_on: string | null; program_ids: string[]; programs: { id: string; name: string; name_ur: string | null }[];
        consent: { sms: boolean; whatsapp: boolean; email: boolean; at: string | null; opted_out_at: string | null };
        activities: { id: string; kind: string; body: string | null; by: string | null; at: string }[];
    };
    appointments: { id: string; kind: string; starts_at: string; duration: number; status: string }[];
    duplicates: (DupMatch & { url: string | null })[];
    options: LeadOptions & { statuses: string[] };
    can: { manage: boolean; convert: boolean; appointments: boolean; student: boolean };
}

const OPEN = ['new', 'contacted', 'appointment', 'visited'];

export default function LeadShow({ lead, appointments, duplicates, options, can }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const toast = useToast();
    const programName = useProgramName();
    const [editing, setEditing] = useState(false);
    const [logging, setLogging] = useState<'note' | 'call' | 'whatsapp' | null>(null);
    const [body, setBody] = useState('');
    const [follow, setFollow] = useState('');
    const open = OPEN.includes(lead.status);
    /** "new -> lost: too far" is saved with the status codes: show their names. */
    const statusChange = (text: string) => {
        const [, from, to, rest = ''] = /^(\w+) -> (\w+)(.*)$/s.exec(text) ?? [];
        return from && to ? `${t(`crm.status.${from}` as MessageKey)} \u2192 ${t(`crm.status.${to}` as MessageKey)}${rest}` : text;
    };

    const post = (path: string, data: Record<string, unknown> = {}, then?: () => void) => router.post(`/crm/leads/${lead.id}/${path}`, data as never, { preserveScroll: true, onSuccess: then });

    const setStatus = async (status: string) => {
        if (status === 'lost') {
            const r = await dialog.confirm({ title: t('crm.lead.markLost'), description: t('crm.lead.lostBody'), confirmLabel: t('crm.lead.markLost'), danger: true, reason: { required: true } });
            if (r.confirmed) post('status', { status, reason: r.reason });
        } else post('status', { status });
    };

    const remove = async () => {
        const r = await dialog.confirm({ title: t('crm.lead.delete'), description: t('crm.lead.deleteBody'), confirmLabel: t('common.delete'), danger: true });
        if (r.confirmed) router.delete(`/crm/leads/${lead.id}`);
    };

    const optOut = async () => {
        const r = await dialog.confirm({ title: t('crm.lead.optOut'), description: t('crm.lead.optOutBody'), confirmLabel: t('crm.lead.optOut'), danger: true });
        if (r.confirmed) post('opt-out');
    };

    const initial: LeadFormData = {
        name: lead.name, phone: lead.phone ?? '', phone2: lead.phone2 ?? '', email: lead.email ?? '', source: lead.source, preferred_time: lead.preferred_time ?? '', notes: lead.notes ?? '',
        program_ids: lead.program_ids, assigned_to: lead.assigned_to ? String(lead.assigned_to) : '', next_follow_up_on: lead.next_follow_up_on ?? '', consent_messages: lead.consent.whatsapp || lead.consent.sms, branch_id: '',
    };

    return (
        <AppLayout
            title={lead.name} subtitle={lead.phone ? undefined : lead.email ?? undefined} backHref="/crm/leads" crumbs={[{ label: t('crm.leads.title'), href: '/crm/leads' }, { label: lead.name }]}
            actions={(
                <div className="flex flex-wrap gap-2">
                    {can.convert ? <Button variant="primary" icon={<UserCheck className="size-4" />} onClick={() => post('convert')}>{t('crm.lead.convert')}</Button> : null}
                    {can.appointments && open ? <LinkButton href={`/crm/appointments?lead=${lead.id}`} variant="secondary" icon={<CalendarPlus className="size-4" />}>{t('crm.lead.book')}</LinkButton> : null}
                    {can.manage ? <Button variant="secondary" icon={<Pencil className="size-4" />} onClick={() => setEditing(true)}>{t('common.edit')}</Button> : null}
                </div>
            )}
        >
            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="flex min-w-0 flex-col gap-4">
                    <Card>
                        <div className="mb-4 flex flex-wrap items-center gap-2"><LeadStatus status={lead.status} />
                            {lead.status === 'lost' && lead.lost_reason ? <span className="text-[13px] text-ink-3">{lead.lost_reason}</span> : null}
                            {lead.status === 'admitted' && lead.student_id && can.student ? <LinkButton href={`/students/${lead.student_id}`} variant="tinted" size="sm">{t('crm.lead.openStudent')}</LinkButton> : null}
                        </div>
                        <DescriptionList items={[
                            { label: t('crm.lead.phone'), value: <Phone value={lead.phone} /> },
                            { label: t('crm.lead.phone2'), value: <Phone value={lead.phone2} /> },
                            { label: t('crm.lead.email'), value: lead.email ? <span dir="ltr" className="ltr-iso">{lead.email}</span> : '-' },
                            { label: t('crm.lead.source'), value: t(`crm.source.${lead.source}` as MessageKey) },
                            { label: t('crm.lead.programs'), value: lead.programs.map(programName).join(', ') || '-' },
                            { label: t('crm.lead.preferredTime'), value: lead.preferred_time || '-' },
                            { label: t('crm.lead.assignedTo'), value: lead.assignee ?? t('crm.unassigned') },
                            { label: t('crm.lead.followUp'), value: lead.next_follow_up_on ? formatDate(lead.next_follow_up_on) : '-' },
                            { label: t('crm.consent.title'), value: <ConsentBadges sms={lead.consent.sms} whatsapp={lead.consent.whatsapp} email={lead.consent.email} optedOut={lead.consent.opted_out_at !== null} /> },
                            { label: t('crm.lead.notes'), value: lead.notes ? <span className="whitespace-pre-wrap" dir="auto">{lead.notes}</span> : '-' },
                        ]} />
                    </Card>
                    {duplicates.length ? <DuplicateWarning matches={duplicates} /> : null}

                    <Card>
                        <CardHeader title={t('crm.lead.timeline')} actions={can.manage ? (
                            <div className="flex gap-1.5">
                                <Button size="sm" variant="tinted" icon={<PhoneIcon className="size-3.5" />} onClick={() => { setLogging('call'); setBody(''); setFollow(''); }}>{t('crm.act.call')}</Button>
                                <Button size="sm" variant="tinted" icon={<MessageCircle className="size-3.5" />} onClick={() => { setLogging('whatsapp'); setBody(''); setFollow(''); }}>{t('crm.act.whatsapp')}</Button>
                                <Button size="sm" variant="tinted" icon={<StickyNote className="size-3.5" />} onClick={() => { setLogging('note'); setBody(''); setFollow(''); }}>{t('crm.act.note')}</Button>
                            </div>
                        ) : undefined} />
                        <ol className="flex flex-col gap-3">
                            {lead.activities.map((a) => (
                                <li key={a.id} className="flex gap-3 text-[14px]">
                                    <span className="mt-1.5 size-2 shrink-0 rounded-full bg-accent-solid" aria-hidden />
                                    <div className="min-w-0">
                                        <p><span className="font-medium">{t(`crm.act.${a.kind}` as MessageKey)}</span>{a.body ? <span className="text-ink-2"> - <span dir="auto">{a.kind === 'status' ? statusChange(a.body) : a.body}</span></span> : null}</p>
                                        <p className="text-[12px] text-ink-3">{formatDate(a.at, true)}{a.by ? ` · ${a.by}` : ''}</p>
                                    </div>
                                </li>
                            ))}
                        </ol>
                    </Card>
                </div>

                <div className="flex flex-col gap-4">
                    {can.manage && open ? (
                        <Card>
                            <CardHeader title={t('crm.lead.pipeline')} />
                            <div className="flex flex-col gap-3">
                                <Select label={t('crm.col.status')} value={lead.status} onChange={(e) => void setStatus(e.target.value)} options={options.statuses.filter((s) => s !== 'admitted').map((s) => ({ value: s, label: t(`crm.status.${s}` as MessageKey) }))} />
                                <Select label={t('crm.lead.assignedTo')} value={lead.assigned_to ? String(lead.assigned_to) : ''} placeholder={t('crm.unassigned')} onChange={(e) => post('assign', { assigned_to: e.target.value || null })} options={options.staff.map((s) => ({ value: String(s.id), label: s.name }))} />
                            </div>
                        </Card>
                    ) : null}
                    <Card>
                        <CardHeader title={t('crm.appt.title')} />
                        {appointments.length === 0 ? <p className="text-[13px] text-ink-3">{t('crm.lead.noAppointments')}</p> : (
                            <ul className="flex flex-col gap-2">
                                {appointments.map((a) => (
                                    <li key={a.id} className="flex items-center justify-between gap-2 text-[13px]">
                                        <span>{t(`crm.appt.kind.${a.kind}` as MessageKey)} <span className="text-ink-3">{formatDate(a.starts_at, true)}</span></span>
                                        <ApptStatus status={a.status} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                    {can.manage ? (
                        <Card>
                            <div className="flex flex-col items-start gap-2">
                                {!lead.consent.opted_out_at && (lead.consent.sms || lead.consent.whatsapp || lead.consent.email) ? <Button variant="ghost" size="sm" icon={<Ban className="size-4" />} onClick={() => void optOut()}>{t('crm.lead.optOut')}</Button> : null}
                                {lead.status !== 'admitted' ? <Button variant="danger-ghost" size="sm" icon={<Trash2 className="size-4" />} onClick={() => void remove()}>{t('crm.lead.delete')}</Button> : null}
                            </div>
                        </Card>
                    ) : null}
                </div>
            </div>

            <Modal open={editing} onClose={() => setEditing(false)} title={t('crm.lead.edit')} size="md">
                {editing ? <LeadForm options={options} branchRequired={false} initial={initial} leadId={lead.id} submitUrl={`/crm/leads/${lead.id}`} method="PUT" onCancel={() => setEditing(false)} onDone={() => { setEditing(false); toast.success(t('crm.lead.saved')); router.reload(); }} /> : null}
            </Modal>

            <Modal open={logging !== null} onClose={() => setLogging(null)} title={logging ? t(`crm.act.${logging}` as MessageKey) : ''} size="sm"
                footer={<div className="flex justify-end gap-2"><Button variant="ghost" onClick={() => setLogging(null)}>{t('common.cancel')}</Button>
                    <Button variant="primary" disabled={body.trim() === ''} onClick={() => post('activity', { kind: logging, body, next_follow_up_on: follow || null }, () => setLogging(null))}>{t('common.save')}</Button></div>}>
                <div className="flex flex-col gap-4">
                    <Textarea label={t('crm.act.what')} rows={3} value={body} maxLength={1000} onChange={(e) => setBody(e.target.value)} data-autofocus />
                    <DateInput label={t('crm.lead.nextFollowUp')} value={follow} onChange={setFollow} />
                    {lead.phone && logging === 'whatsapp' ? <Badge tone="info">{t('crm.act.whatsappHint')}</Badge> : null}
                </div>
            </Modal>
        </AppLayout>
    );
}
