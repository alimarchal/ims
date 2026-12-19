import type { FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button, Card, Input, Switch, Textarea } from '@/components/ui';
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

export default function BranchForm({ branch }: { branch: Branch | null }) {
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
        <AppLayout title={branch ? t('core.branches.edit') : t('core.branches.new')} backHref="/admin/branches" crumbs={[{ label: t('core.branches.title'), href: '/admin/branches' }]} narrow>
            <Card>
                <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                    <div className="grid gap-4 sm:grid-cols-[8rem_1fr]">
                        <Input label={t('core.common.code')} dir="ltr" required maxLength={20} value={form.data.code} onChange={(e) => form.setData('code', e.target.value.toUpperCase())} error={form.errors.code} />
                        <Input label={t('core.common.name')} required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Input label={t('core.common.phone')} type="tel" dir="ltr" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} error={form.errors.phone} />
                        <Input label={t('core.common.email')} type="email" dir="ltr" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                    </div>
                    <Input label={t('core.common.city')} value={form.data.city} onChange={(e) => form.setData('city', e.target.value)} error={form.errors.city} />
                    <Textarea label={t('core.common.address')} rows={2} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} error={form.errors.address} />
                    {!branch?.is_main ? <Switch label={t('core.common.active')} checked={form.data.is_active} onChange={(v) => form.setData('is_active', v)} /> : null}
                    <Button type="submit" variant="primary" loading={form.processing}>{t('core.common.save')}</Button>
                </form>
            </Card>
        </AppLayout>
    );
}
