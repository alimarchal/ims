import { useState, type FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Copy, ExternalLink, Pencil, UserRound, XCircle } from 'lucide-react';
import { Button, Card, CardHeader, Checkbox, DescriptionList, Input, LinkButton, Modal, SegmentedControl, Select, Field, useDialog, useToast } from '@/components/ui';
import { CnicInput, PhoneInput } from '@/components/form';
import { Phone } from '@/components/crm/parts';
import { StateBadge } from '@/components/online/StateBadge';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

type Opt = { value: string; label: string };
interface Registration {
    id: string; reference: string; status: string; name: string; father_name: string | null; gender: string; mobile: string; whatsapp_opt_in: boolean;
    cnic: string | null; email: string | null; city: string | null; program_id: string | null; program: string | null; slot_id: string | null; slot: string | null;
    coupon_code: string | null; has_photo: boolean; branch: string | null; channel: string | null; utm: Record<string, string>; link: { name: string; code: string } | null;
    locale: string; received: string; reviewed_at: string | null; reviewer: string | null; reject_reason: string | null; lead_id: string | null; student_id: string | null; status_url: string;
}
interface Dup { kind: 'student' | 'registration'; id: string; label: string; same: 'mobile' | 'cnic' }
interface Props { registration: Registration; duplicates: Dup[]; options: { programs: Opt[]; slots: Opt[] }; can: { review: boolean; approve: boolean; crm: boolean } }

const cnicShown = (c: string | null) => (c && c.length === 13 ? `${c.slice(0, 5)}-${c.slice(5, 12)}-${c.slice(12)}` : c);

export default function Show({ registration: r, duplicates, options, can }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const toast = useToast();
    const [editing, setEditing] = useState(false);
    const pending = r.status === 'pending';
    const dupStudents = duplicates.filter((d) => d.kind === 'student');

    const approve = async () => {
        const res = await dialog.confirm({
            title: t('online.show.approveTitle'),
            description: dupStudents.length ? t('online.show.approveDup') : t('online.show.approveBody'),
            confirmLabel: t('online.show.approve'),
        });
        if (res.confirmed) router.post(`/online/${r.id}/approve`, { confirm_duplicates: dupStudents.length > 0 });
    };

    const reject = async () => {
        const res = await dialog.confirm({ title: t('online.show.rejectTitle'), confirmLabel: t('online.show.reject'), danger: true, reason: { label: t('online.show.rejectReason'), required: true, minLength: 3 } });
        if (res.confirmed) router.post(`/online/${r.id}/reject`, { reason: res.reason, notify: true }, { preserveScroll: true });
    };

    const copy = (text: string) => void navigator.clipboard?.writeText(text).then(() => toast.success(t('online.links.copied')));

    return (
        <AppLayout
            title={r.name}
            subtitle={<span className="inline-flex flex-wrap items-center gap-2"><StateBadge status={r.status} /><span className="ltr-iso font-mono">{r.reference}</span><span>· {formatDate(r.received, true)}</span></span>}
            backHref="/online"
            crumbs={[{ label: t('online.inbox.title'), href: '/online' }, { label: r.reference }]}
            actions={pending && can.review ? (
                <div className="flex flex-wrap gap-2">
                    <Button variant="secondary" icon={<Pencil className="size-4" />} onClick={() => setEditing(true)}>{t('online.show.edit')}</Button>
                    <Button variant="danger-ghost" icon={<XCircle className="size-4" />} onClick={() => void reject()}>{t('online.show.reject')}</Button>
                    {can.approve ? <Button variant="primary" icon={<CheckCircle2 className="size-4" />} onClick={() => void approve()} data-testid="approve">{t('online.show.approve')}</Button> : null}
                </div>
            ) : r.student_id ? <LinkButton href={`/students/${r.student_id}`} variant="secondary" icon={<UserRound className="size-4" />}>{t('online.show.openStudent')}</LinkButton> : undefined}
        >
            <div className="grid gap-4 lg:grid-cols-3">
                <div className="space-y-4 lg:col-span-2">
                    {duplicates.length > 0 ? (
                        <Card className="border border-warning/40 bg-warning-soft/40">
                            <CardHeader icon={<AlertTriangle className="size-5" />} title={t('online.show.duplicates')} description={t('online.show.duplicatesHint')} />
                            <ul className="space-y-1.5 text-[14px]">
                                {duplicates.map((d) => (
                                    <li key={`${d.kind}${d.id}${d.same}`} className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium">{d.kind === 'student' ? t('online.show.dupStudent') : t('online.show.dupRegistration')}:</span>
                                        <a className="text-accent hover:underline" href={d.kind === 'student' ? `/students/${d.id}` : `/online/${d.id}`}>{d.label}</a>
                                        <span className="text-[12px] text-ink-3">({t(`online.show.same.${d.same}` as MessageKey)})</span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    ) : null}

                    <Card>
                        <CardHeader title={t('online.show.details')} />
                        <DescriptionList items={[
                            { label: t('online.pub.name'), value: <span dir="auto">{r.name}</span> },
                            { label: t('online.pub.father'), value: r.father_name ? <span dir="auto">{r.father_name}</span> : null },
                            { label: t('online.pub.gender'), value: r.gender === 'female' ? t('online.pub.female') : t('online.pub.male') },
                            { label: t('online.pub.mobile'), value: <span className="inline-flex flex-wrap items-center gap-2"><Phone value={r.mobile} /><span className="text-[12px] text-ink-3">{r.whatsapp_opt_in ? t('online.show.whatsappYes') : t('online.show.whatsappNo')}</span></span> },
                            { label: t('online.pub.cnic'), value: r.cnic ? <span className="ltr-iso tabular-nums">{cnicShown(r.cnic)}</span> : null },
                            { label: t('online.pub.email'), value: r.email ? <span dir="ltr">{r.email}</span> : null },
                            { label: t('online.pub.city'), value: r.city },
                            { label: t('online.col.branch'), value: r.branch },
                            { label: t('online.pub.program'), value: r.program },
                            { label: t('online.pub.slot'), value: r.slot },
                        ]} />
                        {r.status !== 'pending' ? (
                            <p className="mt-4 border-t border-line pt-3 text-[13px] text-ink-3">
                                {r.reviewer && r.reviewed_at ? t('online.show.reviewed', { name: r.reviewer, date: formatDate(r.reviewed_at, true) }) : null}
                                {r.reject_reason ? <span className="block text-danger">{t('online.show.rejectedBecause', { reason: r.reject_reason })}</span> : null}
                            </p>
                        ) : null}
                    </Card>
                </div>

                <div className="space-y-4">
                    <Card>
                        <CardHeader title={t('online.show.photo')} />
                        {r.has_photo ? <img src={`/online/${r.id}/photo`} alt={t('online.show.photo')} className="aspect-square w-full max-w-[220px] rounded-[14px] object-cover" /> : <p className="text-[14px] text-ink-3">{t('online.show.noPhoto')}</p>}
                    </Card>
                    <Card>
                        <CardHeader title={t('online.show.source')} />
                        <DescriptionList columns={1} items={[
                            { label: t('online.show.link'), value: r.link ? <span>{r.link.name} <span className="ltr-iso font-mono text-[12px] text-ink-3">/j/{r.link.code}</span></span> : null },
                            { label: t('online.show.channel'), value: r.channel ? t(`online.channel.${r.channel}` as MessageKey) : null },
                            { label: t('online.show.campaign'), value: Object.keys(r.utm).length ? <span className="text-[13px]">{Object.entries(r.utm).map(([k, v]) => `${k.replace('utm_', '')}: ${v}`).join(' · ')}</span> : null },
                            { label: t('online.show.coupon'), value: r.coupon_code ? <span className="ltr-iso font-mono">{r.coupon_code}</span> : null },
                            { label: t('online.show.language'), value: r.locale === 'ur' ? 'اردو' : 'English' },
                        ]} />
                        <div className="mt-4 flex flex-wrap gap-2 border-t border-line pt-3">
                            <Button size="sm" variant="secondary" icon={<Copy className="size-4" />} onClick={() => copy(r.status_url)}>{t('online.show.statusLink')}</Button>
                            {r.lead_id && can.crm ? <LinkButton size="sm" variant="ghost" href={`/crm/leads/${r.lead_id}`} icon={<ExternalLink className="size-4" />}>{t('online.show.openInquiry')}</LinkButton> : null}
                        </div>
                    </Card>
                </div>
            </div>

            <Modal open={editing} onClose={() => setEditing(false)} title={t('online.show.edit')} size="md">
                {editing ? <EditForm r={r} options={options} onDone={() => setEditing(false)} /> : null}
            </Modal>
        </AppLayout>
    );
}

function EditForm({ r, options, onDone }: { r: Registration; options: { programs: Opt[]; slots: Opt[] }; onDone: () => void }) {
    const { t } = useT();
    const form = useForm({
        name: r.name, father_name: r.father_name ?? '', gender: r.gender, mobile: r.mobile, whatsapp_opt_in: r.whatsapp_opt_in, cnic: r.cnic ?? '', email: r.email ?? '',
        city: r.city ?? '', program_id: r.program_id ?? '', slot_id: r.slot_id ?? '', coupon_code: r.coupon_code ?? '',
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put(`/online/${r.id}`, { preserveScroll: true, onSuccess: onDone });
    };
    return (
        <form onSubmit={submit} className="space-y-4" noValidate>
            <Input label={t('online.pub.name')} required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} maxLength={120} />
            <Input label={t('online.pub.father')} value={form.data.father_name} onChange={(e) => form.setData('father_name', e.target.value)} error={form.errors.father_name} maxLength={120} />
            <Field id="edit-gender" label={t('online.pub.gender')} error={form.errors.gender}>
                <SegmentedControl label={t('online.pub.gender')} className="w-full" value={form.data.gender} onChange={(v) => form.setData('gender', v)}
                    options={[{ value: 'male', label: t('online.pub.male') }, { value: 'female', label: t('online.pub.female') }]} />
            </Field>
            <PhoneInput kind="mobile" label={t('online.pub.mobile')} required value={form.data.mobile} onChange={(v) => form.setData('mobile', v)} error={form.errors.mobile} />
            <Checkbox label={t('online.pub.whatsapp')} checked={form.data.whatsapp_opt_in} onChange={(e) => form.setData('whatsapp_opt_in', e.target.checked)} />
            <CnicInput label={t('online.pub.cnic')} bForm value={form.data.cnic} onChange={(v) => form.setData('cnic', v)} error={form.errors.cnic} />
            <Input label={t('online.pub.email')} type="email" dir="ltr" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
            <Input label={t('online.pub.city')} value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} error={form.errors.city} />
            <Select label={t('online.pub.program')} value={form.data.program_id} onChange={(e) => form.setData('program_id', e.target.value)} options={[{ value: '', label: '-' }, ...options.programs]} error={form.errors.program_id} />
            {options.slots.length ? <Select label={t('online.pub.slot')} value={form.data.slot_id} onChange={(e) => form.setData('slot_id', e.target.value)} options={[{ value: '', label: '-' }, ...options.slots]} error={form.errors.slot_id} /> : null}
            <Input label={t('online.pub.coupon')} dir="ltr" className="uppercase" value={form.data.coupon_code} onChange={(e) => form.setData('coupon_code', e.target.value.toUpperCase())} error={form.errors.coupon_code} />
            <div className="flex justify-end gap-2 pt-2">
                <Button variant="ghost" onClick={onDone}>{t('online.show.cancel')}</Button>
                <Button type="submit" variant="primary" loading={form.processing}>{t('online.show.save')}</Button>
            </div>
        </form>
    );
}
