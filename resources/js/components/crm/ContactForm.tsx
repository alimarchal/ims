import { useEffect, useRef, useState } from 'react';
import { Button, Checkbox, Input, Select, Textarea } from '@/components/ui';
import { useApiForm } from '@/components/form';
import { DuplicateWarning, type DupMatch } from '@/components/crm/parts';
import { http } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

export interface ContactFormData extends Record<string, unknown> {
    name: string; phone: string; email: string; source: string; notes: string; tags: string; sms_consent: boolean; whatsapp_consent: boolean; email_consent: boolean; consent_source: string; branch_id: string;
}

export const emptyContact = (): ContactFormData => ({ name: '', phone: '', email: '', source: 'walk_in', notes: '', tags: '', sms_consent: false, whatsapp_consent: false, email_consent: false, consent_source: '', branch_id: '' });

interface Props {
    sources: string[];
    branches: { id: string; name: string }[];
    initial: ContactFormData;
    contactId?: string;
    onDone: () => void;
    onCancel: () => void;
}

/** Add / edit a marketing contact. Consent is recorded only when a box is ticked here (with a source note), never assumed. */
export function ContactForm({ sources, branches, initial, contactId, onDone, onCancel }: Props) {
    const { t } = useT();
    const form = useApiForm<ContactFormData>(initial);
    const [dups, setDups] = useState<DupMatch[]>([]);
    const timer = useRef<number | undefined>(undefined);
    const { phone, email } = form.data;

    useEffect(() => {
        window.clearTimeout(timer.current);
        if (phone.replace(/\D/g, '').length < 10 && !/@/.test(email)) {
            setDups([]);
            return;
        }
        timer.current = window.setTimeout(() => {
            http<{ matches: DupMatch[] }>('POST', '/crm/contacts/check', { body: { phone, email, except: contactId } }).then((r) => setDups(r.matches)).catch(() => setDups([]));
        }, 450);
        return () => window.clearTimeout(timer.current);
    }, [phone, email, contactId]);

    const any = form.data.sms_consent || form.data.whatsapp_consent || form.data.email_consent;

    const save = async () => {
        try {
            await form.submit(contactId ? 'PUT' : 'POST', contactId ? `/crm/contacts/${contactId}` : '/crm/contacts', {
                transform: (d) => ({ ...d, tags: d.tags.split(',').map((x) => x.trim()).filter(Boolean), branch_id: d.branch_id || null, consent_source: d.consent_source || null }),
            });
            onDone();
        } catch {
            /* shown by useApiForm */
        }
    };

    return (
        <form noValidate className="flex flex-col gap-4" onSubmit={(e) => { e.preventDefault(); void save(); }}>
            <Input label={t('crm.lead.name')} required value={form.data.name} maxLength={120} error={form.errors.name} onChange={(e) => form.set('name', e.target.value)} data-autofocus />
            <div className="grid gap-4 sm:grid-cols-2">
                <Input label={t('crm.lead.phone')} dir="ltr" inputMode="tel" placeholder="0300-1234567" value={form.data.phone} error={form.errors.phone} onChange={(e) => form.set('phone', e.target.value)} />
                <Input label={t('crm.lead.email')} dir="ltr" type="email" value={form.data.email} error={form.errors.email} onChange={(e) => form.set('email', e.target.value)} />
            </div>
            <DuplicateWarning matches={dups} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Select label={t('crm.lead.source')} value={form.data.source} onChange={(e) => form.set('source', e.target.value)} options={sources.map((s) => ({ value: s, label: t(`crm.csource.${s}` as MessageKey) }))} />
                <Input label={t('crm.contact.tags')} value={form.data.tags} hint={t('crm.contact.tagsHint')} onChange={(e) => form.set('tags', e.target.value)} />
            </div>
            {branches.length ? (
                <Select label={t('crm.lead.branch')} value={form.data.branch_id} onChange={(e) => form.set('branch_id', e.target.value)} placeholder={t('crm.contact.allBranches')} options={branches.map((b) => ({ value: b.id, label: b.name }))} />
            ) : null}
            <fieldset className="rounded-[14px] bg-surface-2 p-3.5">
                <legend className="px-1 text-[13px] font-medium text-ink-2">{t('crm.consent.title')}</legend>
                <p className="mb-2 text-[12px] text-ink-3">{t('crm.consent.help')}</p>
                <div className="flex flex-wrap gap-x-5">
                    <Checkbox label="WhatsApp" checked={form.data.whatsapp_consent} onChange={(e) => form.set('whatsapp_consent', e.target.checked)} />
                    <Checkbox label="SMS" checked={form.data.sms_consent} onChange={(e) => form.set('sms_consent', e.target.checked)} />
                    <Checkbox label={t('crm.channel.email')} checked={form.data.email_consent} onChange={(e) => form.set('email_consent', e.target.checked)} />
                </div>
                {any ? <Input className="mt-2" label={t('crm.consent.source')} value={form.data.consent_source} placeholder={t('crm.consent.sourceHint')} maxLength={80} onChange={(e) => form.set('consent_source', e.target.value)} /> : null}
            </fieldset>
            <Textarea label={t('crm.lead.notes')} rows={2} maxLength={500} value={form.data.notes} onChange={(e) => form.set('notes', e.target.value)} />
            <div className="flex justify-end gap-2">
                <Button variant="ghost" type="button" onClick={onCancel}>{t('common.cancel')}</Button>
                <Button variant="primary" type="submit" loading={form.processing}>{t('common.save')}</Button>
            </div>
        </form>
    );
}
