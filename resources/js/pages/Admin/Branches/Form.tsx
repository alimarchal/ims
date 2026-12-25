import type { FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button, Card, Input, Switch, Textarea } from '@/components/ui';
import { FormActions, FormSection } from '@/components/form/FormSection';
import { SettingRow, SettingsGroup, SideHelp } from '@/components/settings/SettingsGroup';
import { CodeInput, PhoneInput, EmailInput } from '@/components/form';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';

interface Branch {
    id: string;
    code: string;
    name: string;
    phone: string | null;
    email: string | null;
    address: string | null;
    city: string | null;
    is_main: boolean;
    is_active: boolean;
}

export default function BranchForm({ record: branch }: { record: Branch | null }) {
    const { t } = useT();
    const form = useForm({
        code: branch?.code ?? '',
        name: branch?.name ?? '',
        phone: branch?.phone ?? '',
        email: branch?.email ?? '',
        address: branch?.address ?? '',
        city: branch?.city ?? '',
        is_active: branch?.is_active ?? true,
    });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (branch) form.put(`/admin/branches/${branch.id}`);
        else form.post('/admin/branches');
    };

    return (
        <AppLayout title={branch ? t('core.branches.edit') : t('core.branches.new')} backHref="/admin/branches" crumbs={[{ label: t('core.branches.title'), href: '/admin/branches' }]}>
            <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
                <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <Card className="flex flex-col gap-7">
                        <FormSection title={t('admin.branch.identity')} description={t('admin.branch.identityHelp')}>
                            <CodeInput label={t('core.common.code')} required maxLength={20} value={form.data.code} onChange={(v) => form.setData('code', v.replace(/\//g, ''))} error={form.errors.code} />
                            <Input label={t('core.common.name')} required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                        </FormSection>
                        <FormSection title={t('admin.branch.contact')} description={t('admin.branch.contactHelp')} columns={3}>
                            <PhoneInput label={t('core.common.phone')} value={form.data.phone} onChange={(v) => form.setData('phone', v)} error={form.errors.phone} />
                            <EmailInput label={t('core.common.email')} value={form.data.email} onChange={(v) => form.setData('email', v)} error={form.errors.email} />
                            <Input label={t('core.common.city')} value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} error={form.errors.city} />
                            <Textarea label={t('core.common.address')} fieldClassName="sm:col-span-full" rows={2} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} error={form.errors.address} />
                        </FormSection>
                    </Card>
                    <div className="flex flex-col gap-5">
                        {branch?.is_main ? null : (
                            <SettingsGroup>
                                <SettingRow inline label={t('core.common.active')} help={t('admin.branch.activeHelp')} error={form.errors.is_active}>
                                    <Switch hideLabel label={t('core.common.active')} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} />
                                </SettingRow>
                            </SettingsGroup>
                        )}
                        <SideHelp title={t('admin.goodToKnow')}>
                            <p>{t('admin.branch.help1')}</p>
                            <p>{t('admin.branch.help2')}</p>
                        </SideHelp>
                    </div>
                </div>
                <FormActions><Button type="submit" variant="primary" loading={form.processing}>{t('core.common.save')}</Button></FormActions>
            </form>
        </AppLayout>
    );
}
