import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Ban, Download, Megaphone, Pencil, Plus, Trash2, Upload, UserCheck } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef, type RowAction } from '@/components/datalist';
import { Badge, Button, LinkButton, Modal, useDialog, useToast } from '@/components/ui';
import { ContactForm, emptyContact, type ContactFormData } from '@/components/crm/ContactForm';
import { ConsentBadges, Phone, Tile } from '@/components/crm/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Contact {
    id: string; name: string; phone: string | null; email: string | null; source: string; notes: string | null; tags: string[]; sms_consent: boolean; whatsapp_consent: boolean; email_consent: boolean;
    consent_at: string | null; consent_source: string | null; opted_out_at: string | null; branch_id: string | null; created_at: string;
}

interface Props {
    contacts: { data: Contact[]; meta: PageMeta };
    totals: { total: number; consenting: number; opted_out: number };
    options: { sources: string[]; branches: { id: string; name: string }[]; tags: string[] };
    can: { manage: boolean; import: boolean; campaigns: boolean };
}

export default function ContactsIndex({ contacts, totals, options, can }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const toast = useToast();
    const list = useInertiaList({ only: ['contacts', 'totals'], defaults: { sort: '-created_at' } });
    const [form, setForm] = useState<{ id?: string; data: ContactFormData } | null>(null);
    const consent = list.query.filters.consent;

    const columns: DataListColumn<Contact>[] = [
        { key: 'name', header: t('crm.lead.name'), card: 'title', required: true, sortKey: 'name', cell: (c) => <span className="font-medium">{c.name}</span>, value: (c) => c.name },
        { key: 'phone', header: t('crm.lead.phone'), card: 'subtitle', cell: (c) => <Phone value={c.phone} />, value: (c) => c.phone ?? '' },
        { key: 'email', header: t('crm.lead.email'), card: 'meta', show: 'xl', cell: (c) => <span dir="ltr" className="ltr-iso text-[13px] text-ink-2">{c.email ?? '-'}</span>, value: (c) => c.email ?? '' },
        { key: 'source', header: t('crm.lead.source'), card: 'meta', show: 'lg', sortKey: 'source', cell: (c) => <span className="text-[13px] text-ink-2">{t(`crm.csource.${c.source}` as MessageKey)}</span>, value: (c) => c.source },
        { key: 'tags', header: t('crm.contact.tags'), card: 'meta', show: 'lg', wrap: true, cell: (c) => <span className="flex flex-wrap gap-1">{c.tags.slice(0, 4).map((x) => <Badge key={x} tone="neutral">{x}</Badge>)}{c.tags.length > 4 ? <Badge tone="neutral">+{c.tags.length - 4}</Badge> : null}</span>, value: (c) => c.tags.join(', ') },
        { key: 'consent', header: t('crm.consent.title'), card: 'badge', cell: (c) => <ConsentBadges sms={c.sms_consent} whatsapp={c.whatsapp_consent} email={c.email_consent} optedOut={c.opted_out_at !== null} />, value: (c) => (c.opted_out_at ? 'opted out' : [c.whatsapp_consent && 'whatsapp', c.sms_consent && 'sms', c.email_consent && 'email'].filter(Boolean).join('+')) },
        { key: 'added', header: t('crm.col.added'), card: 'hidden', show: 'xl', sortKey: 'created_at', cell: (c) => <span className="text-[13px] text-ink-3">{formatDate(c.created_at)}</span>, value: (c) => c.created_at },
    ];

    const filters: FilterDef[] = useMemo(() => [
        { key: 'q', label: t('crm.contact.search'), type: 'text' },
        { key: 'consent', label: t('crm.consent.title'), type: 'select', options: [
            { value: 'whatsapp', label: t('crm.consent.f.whatsapp') }, { value: 'sms', label: t('crm.consent.f.sms') }, { value: 'email', label: t('crm.consent.f.email') },
            { value: 'none', label: t('crm.consent.f.none') }, { value: 'opted_out', label: t('crm.consent.optedOut') },
        ] },
        { key: 'source', label: t('crm.lead.source'), type: 'multiselect', options: options.sources.map((s) => ({ value: s, label: t(`crm.csource.${s}` as MessageKey) })) },
        { key: 'tag', label: t('crm.contact.tags'), type: 'multiselect', options: options.tags.map((x) => ({ value: x, label: x })) },
    ], [t, options]);

    const reload = () => router.reload({ only: ['contacts', 'totals', 'options'] });

    const edit = (c: Contact) => setForm({ id: c.id, data: { name: c.name, phone: c.phone ?? '', email: c.email ?? '', source: c.source, notes: c.notes ?? '', tags: c.tags.join(', '), sms_consent: c.sms_consent, whatsapp_consent: c.whatsapp_consent, email_consent: c.email_consent, consent_source: '', branch_id: c.branch_id ?? '' } });

    const optOut = async (c: Contact) => {
        const r = await dialog.confirm({ title: t('crm.contact.optOutTitle'), description: t('crm.contact.optOutBody', { name: c.name }), confirmLabel: t('crm.contact.optOut'), danger: true });
        if (r.confirmed) router.post(`/crm/contacts/${c.id}/opt-out`, {}, { preserveScroll: true, only: ['contacts', 'totals', 'flash'] });
    };
    const optIn = async (c: Contact) => {
        const r = await dialog.confirm({ title: t('crm.contact.optInTitle'), description: t('crm.contact.optInBody', { name: c.name }), confirmLabel: t('crm.contact.optIn') });
        if (r.confirmed) router.post(`/crm/contacts/${c.id}/opt-in`, { confirm: true }, { preserveScroll: true, only: ['contacts', 'totals', 'flash'] });
    };
    const remove = async (c: Contact) => {
        const r = await dialog.confirm({ title: t('crm.contact.deleteTitle'), description: t('crm.contact.deleteBody', { name: c.name }), confirmLabel: t('common.delete'), danger: true });
        if (r.confirmed) router.delete(`/crm/contacts/${c.id}`, { preserveScroll: true, only: ['contacts', 'totals', 'flash'] });
    };

    const actions = (c: Contact): RowAction[] => [
        { key: 'edit', label: t('common.edit'), icon: <Pencil className="size-4" />, onClick: () => edit(c), hidden: !can.manage },
        { key: 'out', label: t('crm.contact.optOut'), icon: <Ban className="size-4" />, onClick: () => void optOut(c), hidden: !can.manage || c.opted_out_at !== null },
        { key: 'in', label: t('crm.contact.optIn'), icon: <UserCheck className="size-4" />, onClick: () => void optIn(c), hidden: !can.manage || c.opted_out_at === null },
        { key: 'del', label: t('common.delete'), icon: <Trash2 className="size-4" />, onClick: () => void remove(c), danger: true, hidden: !can.manage },
    ].filter((a) => !a.hidden);

    return (
        <AppLayout
            title={t('crm.contacts.title')} subtitle={t('crm.contacts.subtitle')} wide
            actions={(
                <div className="flex flex-wrap gap-2">
                    {can.import ? <LinkButton href="/crm/contacts/import" variant="secondary" icon={<Upload className="size-4" />}>{t('crm.import.title')}</LinkButton> : null}
                    {can.campaigns ? <LinkButton href="/crm/campaigns/create" variant="secondary" icon={<Megaphone className="size-4" />}>{t('crm.campaign.new')}</LinkButton> : null}
                    {can.manage ? <Button variant="primary" icon={<Plus className="size-4" />} onClick={() => setForm({ data: emptyContact() })}>{t('crm.contact.add')}</Button> : null}
                </div>
            )}
        >
            <div className="mb-4 grid grid-cols-3 gap-3">
                <Tile label={t('crm.contacts.total')} value={totals.total} active={!consent} onClick={() => list.setFilters({})} />
                <Tile label={t('crm.contacts.consenting')} value={totals.consenting} tone="text-success" />
                <Tile label={t('crm.consent.optedOut')} value={totals.opted_out} tone="text-danger" active={consent === 'opted_out'} onClick={() => list.setFilters(consent === 'opted_out' ? {} : { consent: 'opted_out' })} />
            </div>
            <DataList
                id="crm-contacts" title={t('crm.contacts.title')} list={list} rows={contacts.data} meta={contacts.meta} rowKey={(c) => c.id} onRowClick={can.manage ? edit : undefined}
                searchKey="q" searchPlaceholder={t('crm.contact.search')} filters={filters} columns={columns} rowActions={actions}
                exports={can.import ? [{ label: t('crm.contacts.export'), onClick: (qs) => { window.location.href = `/crm/contacts/export${qs ? `?${qs}` : ''}`; } }] : []}
                emptyTitle={t('crm.contacts.empty')} emptyDescription={t('crm.contacts.emptyHint')}
                emptyAction={can.import ? <LinkButton href="/crm/contacts/import" variant="primary" icon={<Download className="size-4" />}>{t('crm.import.title')}</LinkButton> : undefined}
            />
            <Modal open={form !== null} onClose={() => setForm(null)} title={form?.id ? t('crm.contact.edit') : t('crm.contact.add')} size="md">
                {form ? <ContactForm sources={options.sources} branches={options.branches} initial={form.data} contactId={form.id} onCancel={() => setForm(null)} onDone={() => { setForm(null); toast.success(t('crm.contact.saved')); reload(); }} /> : null}
            </Modal>
        </AppLayout>
    );
}
