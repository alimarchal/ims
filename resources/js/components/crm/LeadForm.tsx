import { useEffect, useRef, useState } from 'react';
import { Button, Checkbox, Input, Select, Textarea } from '@/components/ui';
import { DateInput, MultiSelect, useApiForm } from '@/components/form';
import { http } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';
import { DuplicateWarning, useProgramName, type DupMatch, type ProgramOpt } from '@/components/crm/parts';

export interface LeadOptions { programs: ProgramOpt[]; sources: string[]; staff: { id: number; name: string }[]; branches: { id: string; name: string }[] }

export interface LeadFormData extends Record<string, unknown> {
    name: string; phone: string; phone2: string; email: string; source: string; preferred_time: string; notes: string;
    program_ids: string[]; assigned_to: string; next_follow_up_on: string; consent_messages: boolean; branch_id: string;
}

export const emptyLead = (branchId = ''): LeadFormData => ({ name: '', phone: '', phone2: '', email: '', source: 'walk_in', preferred_time: '', notes: '', program_ids: [], assigned_to: '', next_follow_up_on: '', consent_messages: false, branch_id: branchId });

interface Props {
    options: LeadOptions;
    branchRequired: boolean;
    initial?: LeadFormData;
    leadId?: string;
    onDone: () => void;
    onCancel: () => void;
    /** POST url (create) or PUT url (edit). */
    submitUrl: string;
    method: 'POST' | 'PUT';
}

/** Quick-add / edit inquiry: name + phone + programme + source, everything else optional. Warns about duplicates while typing. */
export function LeadForm({ options, branchRequired, initial, leadId, onDone, onCancel, submitUrl, method }: Props) {
    const { t } = useT();
    const programName = useProgramName();
    const form = useApiForm<LeadFormData>(initial ?? emptyLead());
    const [dups, setDups] = useState<DupMatch[]>([]);
    const [more, setMore] = useState(Boolean(initial?.notes || initial?.email || initial?.phone2 || initial?.preferred_time));
    const timer = useRef<number | undefined>(undefined);

    const phone = form.data.phone;
    const email = form.data.email;
    useEffect(() => {
        window.clearTimeout(timer.current);
        if (phone.replace(/\D/g, '').length < 10 && !/@/.test(email)) {
            setDups([]);
            return;
        }
        timer.current = window.setTimeout(() => {
            http<{ matches: DupMatch[] }>('POST', '/crm/leads/check', { body: { phone, email, except: leadId } }).then((r) => setDups(r.matches)).catch(() => setDups([]));
        }, 450);
        return () => window.clearTimeout(timer.current);
    }, [phone, email, leadId]);

    const submit = async () => {
        try {
            await form.submit(method, submitUrl, { transform: (d) => ({ ...d, assigned_to: d.assigned_to || null, next_follow_up_on: d.next_follow_up_on || null, branch_id: d.branch_id || null }) });
            onDone();
        } catch {
            /* errors are shown by useApiForm */
        }
    };

    return (
        <form noValidate className="flex flex-col gap-4" onSubmit={(e) => { e.preventDefault(); void submit(); }}>
            {branchRequired ? (
                <Select label={t('crm.lead.branch')} required value={form.data.branch_id} error={form.errors.branch_id} onChange={(e) => form.set('branch_id', e.target.value)}
                    placeholder={t('crm.choose')} options={options.branches.map((b) => ({ value: b.id, label: b.name }))} />
            ) : null}
            <Input label={t('crm.lead.name')} required autoComplete="off" maxLength={120} value={form.data.name} error={form.errors.name} onChange={(e) => form.set('name', e.target.value)} data-autofocus />
            <Input label={t('crm.lead.phone')} inputMode="tel" dir="ltr" autoComplete="off" placeholder="0300-1234567" value={form.data.phone} error={form.errors.phone} onChange={(e) => form.set('phone', e.target.value)} />
            <DuplicateWarning matches={dups} />
            <MultiSelect label={t('crm.lead.programs')} value={form.data.program_ids} onChange={(v) => form.set('program_ids', v)} options={options.programs.map((p) => ({ value: p.id, label: programName(p) }))} placeholder={t('crm.choose')} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Select label={t('crm.lead.source')} value={form.data.source} error={form.errors.source} onChange={(e) => form.set('source', e.target.value)} options={options.sources.map((s) => ({ value: s, label: t(`crm.source.${s}` as MessageKey) }))} />
                <Select label={t('crm.lead.assignTo')} value={form.data.assigned_to} onChange={(e) => form.set('assigned_to', e.target.value)} placeholder={t('crm.unassigned')} options={options.staff.map((s) => ({ value: String(s.id), label: s.name }))} />
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Input label={t('crm.lead.preferredTime')} value={form.data.preferred_time} maxLength={120} placeholder={t('crm.lead.preferredTimeHint')} error={form.errors.preferred_time} onChange={(e) => form.set('preferred_time', e.target.value)} />
                <DateInput label={t('crm.lead.followUp')} value={form.data.next_follow_up_on} error={form.errors.next_follow_up_on} onChange={(v) => form.set('next_follow_up_on', v)} />
            </div>
            {more ? (
                <>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Input label={t('crm.lead.phone2')} inputMode="tel" dir="ltr" value={form.data.phone2} error={form.errors.phone2} onChange={(e) => form.set('phone2', e.target.value)} />
                        <Input label={t('crm.lead.email')} type="email" dir="ltr" value={form.data.email} error={form.errors.email} onChange={(e) => form.set('email', e.target.value)} />
                    </div>
                    <Textarea label={t('crm.lead.notes')} rows={3} maxLength={2000} value={form.data.notes} error={form.errors.notes} onChange={(e) => form.set('notes', e.target.value)} />
                </>
            ) : (
                <button type="button" onClick={() => setMore(true)} className="self-start text-[13px] font-medium text-accent hover:underline">{t('crm.lead.moreDetails')}</button>
            )}
            <Checkbox label={t('crm.lead.consent')} hint={t('crm.lead.consentHint')} checked={form.data.consent_messages} onChange={(e) => form.set('consent_messages', e.target.checked)} />
            <div className="flex justify-end gap-2 pt-1">
                <Button variant="ghost" onClick={onCancel} type="button">{t('common.cancel')}</Button>
                <Button variant="primary" type="submit" loading={form.processing}>{t('common.save')}</Button>
            </div>
        </form>
    );
}
