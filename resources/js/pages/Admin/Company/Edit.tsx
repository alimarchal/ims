import type { FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button, Card, Checkbox, Input, Textarea } from '@/components/ui';
import { FileDrop } from '@/components/form';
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
        form.post('/admin/company', { forceFormData: true, preserveScroll: true, onSuccess: () => form.setData('logo', null) });
    };

    return (
        <AppLayout title={t('core.company.title')} subtitle={t('core.company.subtitle')} narrow>
            <Card>
                <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                    <Input label={t('core.common.name')} required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Input label={t('core.company.shortName')} dir="ltr" hint={t('core.company.shortNameHint')} value={form.data.short_name} onChange={(e) => form.setData('short_name', e.target.value)} error={form.errors.short_name} />
                        <Input label={t('core.company.ntn')} dir="ltr" value={form.data.ntn} onChange={(e) => form.setData('ntn', e.target.value)} error={form.errors.ntn} />
                    </div>
                    <Input label={t('core.company.legalName')} value={form.data.legal_name} onChange={(e) => form.setData('legal_name', e.target.value)} error={form.errors.legal_name} />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Input label={t('core.common.phone')} type="tel" dir="ltr" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} error={form.errors.phone} />
                        <Input label={t('core.common.email')} type="email" dir="ltr" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                    </div>
                    <Input label={t('core.company.website')} type="url" dir="ltr" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} error={form.errors.website} />
                    <Input label={t('core.common.city')} value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} error={form.errors.city} />
                    <Textarea label={t('core.common.address')} rows={2} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} error={form.errors.address} />
                    {company.logo_url ? (
                        <div className="flex items-center gap-4">
                            <img src={company.logo_url} alt="" className="h-14 w-auto rounded-lg bg-white p-1" />
                            <Checkbox label={t('core.company.removeLogo')} checked={form.data.remove_logo} onChange={(e) => form.setData('remove_logo', e.target.checked)} />
                        </div>
                    ) : null}
                    <FileDrop label={t('core.company.logo')} hint={t('core.company.logoHint')} accept="image/png,image/jpeg,image/webp" maxSizeMb={1} files={form.data.logo ? [form.data.logo] : []} onChange={(files) => form.setData('logo', files[0] ?? null)} error={form.errors.logo} />
                    <Button type="submit" variant="primary" loading={form.processing}>{t('core.common.save')}</Button>
                </form>
            </Card>
        </AppLayout>
    );
}
