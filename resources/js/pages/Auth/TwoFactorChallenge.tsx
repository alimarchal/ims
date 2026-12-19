import { useState, type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button, Input } from '@/components/ui';
import GuestLayout from '@/layouts/GuestLayout';
import { useT } from '@/lib/i18n';

export default function TwoFactorChallenge() {
    const { t } = useT();
    const [recovery, setRecovery] = useState(false);
    const form = useForm({ code: '', recovery_code: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/two-factor-challenge');
    };

    return (
        <GuestLayout variant="simple" title={t('core.twofa.title')} subtitle={t('core.twofa.subtitle')}>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                {recovery ? (
                    <Input key="r" label={t('core.twofa.recovery')} dir="ltr" autoFocus autoComplete="one-time-code" value={form.data.recovery_code} onChange={(e) => form.setData('recovery_code', e.target.value)} error={form.errors.recovery_code} />
                ) : (
                    <Input key="c" label={t('core.twofa.code')} dir="ltr" inputMode="numeric" maxLength={6} autoFocus autoComplete="one-time-code" value={form.data.code} onChange={(e) => form.setData('code', e.target.value.replace(/\D/g, ''))} error={form.errors.code} />
                )}
                <Button type="submit" variant="primary" size="lg" block loading={form.processing}>{t('core.twofa.verify')}</Button>
                <Button type="button" variant="ghost" onClick={() => { setRecovery((r) => !r); form.reset(); form.clearErrors(); }}>
                    {recovery ? t('core.twofa.useCode') : t('core.twofa.useRecovery')}
                </Button>
            </form>
        </GuestLayout>
    );
}
