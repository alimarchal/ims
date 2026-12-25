import type { FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button, Card, CardHeader, Checkbox, Input, Textarea } from '@/components/ui';
import { FormActions, FormSection } from '@/components/form/FormSection';
import { FileDrop, PhoneInput, EmailInput } from '@/components/form';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';

interface Company {
    name: string;
    short_name: string | null;
    legal_name: string | null;
    ntn: string | null;
    phone: string | null;
    email: string | null;
    website: string | null;
    address: string | null;
    city: string | null;
    logo_url: string | null;
}

export default function CompanyEdit({ company }: { company: Company }) {
    const { t } = useT();
    const form = useForm({
        name: company.name,
        short_name: company.short_name ?? '',
        legal_name: company.legal_name ?? '',
        ntn: company.ntn ?? '',
        phone: company.phone ?? '',
        email: company.email ?? '',
        website: company.website ?? '',
        address: company.address ?? '',
        city: company.city ?? '',
        logo: null as File | null,
        remove_logo: false,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/admin/company', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData((d) => ({ ...d, logo: null, remove_logo: false })) });
    };

    return (
        <AppLayout title={t('core.company.title')} subtitle={t('core.company.subtitle')} crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}>
            <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
                <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
                    <Card className="flex flex-col gap-7">
                        <FormSection title={t('admin.company.identity')} description={t('admin.company.identityHelp')}>
                            <Input label={t('core.common.name')} required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                            <Input label={t('core.company.shortName')} dir="ltr" hint={t('core.company.shortNameHint')} value={form.data.short_name} onChange={(e) => form.setData('short_name', e.target.value)} error={form.errors.short_name} />
                            <Input label={t('core.company.legalName')} value={form.data.legal_name} onChange={(e) => form.setData('legal_name', e.target.value)} error={form.errors.legal_name} />
                            <Input label={t('core.company.ntn')} dir="ltr" value={form.data.ntn} onChange={(e) => form.setData('ntn', e.target.value)} error={form.errors.ntn} />
                        </FormSection>
                        <FormSection title={t('admin.company.contact')} description={t('admin.company.contactHelp')}>
                            <PhoneInput label={t('core.common.phone')} value={form.data.phone} onChange={(v) => form.setData('phone', v)} error={form.errors.phone} />
                            <EmailInput label={t('core.common.email')} value={form.data.email} onChange={(v) => form.setData('email', v)} error={form.errors.email} />
                            <Input label={t('core.company.website')} type="url" dir="ltr" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} error={form.errors.website} />
                            <Input label={t('core.common.city')} value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} error={form.errors.city} />
                            <Textarea label={t('core.common.address')} fieldClassName="sm:col-span-full" rows={2} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} error={form.errors.address} />
                        </FormSection>
                    </Card>
                    <div className="flex flex-col gap-5">
                        <Card>
                            <CardHeader title={t('core.company.logo')} />
                            <div className="flex flex-col gap-4">
                                {company.logo_url ? (
                                    <div className="flex items-center gap-4">
                                        <img src={company.logo_url} alt="" className="h-14 w-auto rounded-lg bg-white p-1" />
                                        <Checkbox label={t('core.company.removeLogo')} checked={form.data.remove_logo} onChange={(e) => form.setData('remove_logo', e.target.checked)} />
                                    </div>
                                ) : null}
                                <FileDrop label={t('core.company.logo')} hint={t('core.company.logoHint')} accept="image/png,image/jpeg,image/webp" maxSizeMb={1} files={form.data.logo ? [form.data.logo] : []} onChange={(files) => form.setData('logo', files[0] ?? null)} error={form.errors.logo} />
                            </div>
                        </Card>
                        <Card aria-hidden>
                            <p className="mb-3 text-[13px] font-medium text-ink-3">{t('admin.company.preview')}</p>
                            <div className="flex items-start gap-3 rounded-xl bg-white p-4 text-[#1d1d1f]">
                                {company.logo_url && !form.data.remove_logo ? <img src={company.logo_url} alt="" className="h-11 w-auto" /> : null}
                                <div className="min-w-0 text-[12px] leading-snug" dir="auto">
                                    <p className="text-[15px] font-semibold">{form.data.name}</p>
                                    <p className="text-[#55555a]">{[form.data.address, form.data.city].filter(Boolean).join(', ')}</p>
                                    <p className="text-[#55555a]">{[form.data.phone, form.data.email].filter(Boolean).join(' · ')}</p>
                                    {form.data.ntn ? <p className="text-[#55555a]">NTN {form.data.ntn}</p> : null}
                                </div>
                            </div>
                        </Card>
                    </div>
                </div>
                <FormActions><Button type="submit" variant="primary" loading={form.processing}>{t('core.common.save')}</Button></FormActions>
            </form>
        </AppLayout>
    );
}
