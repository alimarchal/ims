import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { Badge, Button, Card, CardHeader, Input } from '@/components/ui';
import SettingsLayout from '@/layouts/settings/SettingsLayout';
import { useT } from '@/lib/i18n';

interface Props {
    enabled: boolean;
    /** The institute requires it: no other page opens until it is set up. */
    required: boolean;
    pending: boolean;
    secret: string | null;
    qr_svg: string | null;
    recovery_codes: string[] | null;
}

export default function TwoFactorSetup({ enabled, required, pending, secret, qr_svg, recovery_codes }: Props) {
    const { t } = useT();
    const confirm = useForm({ code: '' });
    const disable = useForm({ password: '' });

    return (
        <SettingsLayout>
            <Card>
                <CardHeader icon={<ShieldCheck className="size-5" aria-hidden />} title={t('core.twofaSetup.title')} description={enabled ? t('core.twofaSetup.on') : required ? t('core.twofaSetup.required') : t('core.twofaSetup.off')} actions={enabled ? <Badge tone="success">{t('core.common.active')}</Badge> : null} />

                {recovery_codes?.length ? (
                    <div className="mb-4 rounded-xl bg-surface-2 p-4">
                        <p className="mb-2 text-[13px] text-ink-2">{t('core.twofaSetup.recovery')}</p>
                        <ul className="ltr-iso grid grid-cols-2 gap-1 font-mono text-[13px]" dir="ltr">{recovery_codes.map((c) => <li key={c}>{c}</li>)}</ul>
                    </div>
                ) : null}

                {!enabled && !pending ? <Button variant="primary" onClick={() => router.post('/account/two-factor')}>{t('core.twofaSetup.enable')}</Button> : null}

                {!enabled && pending && qr_svg ? (
                    <form
                        className="flex flex-col gap-4"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            confirm.post('/account/two-factor/confirm');
                        }}
                    >
                        <p className="text-[14px] text-ink-2">{t('core.twofaSetup.scan')}</p>
                        {/* server-rendered SVG from bacon-qr-code (no remote image) */}
                        <div className="mx-auto w-48 rounded-xl bg-white p-2" dangerouslySetInnerHTML={{ __html: qr_svg }} />
                        <p className="text-center text-[12px] text-ink-3">
                            {t('core.twofaSetup.secret')}: <span className="ltr-iso font-mono">{secret}</span>
                        </p>
                        <Input label={t('core.twofa.code')} dir="ltr" inputMode="numeric" maxLength={6} value={confirm.data.code} onChange={(e) => confirm.setData('code', e.target.value.replace(/\D/g, ''))} error={confirm.errors.code} />
                        <Button type="submit" variant="primary" loading={confirm.processing}>{t('core.twofaSetup.confirm')}</Button>
                    </form>
                ) : null}

                {enabled ? (
                    <form
                        className="mt-2 flex flex-col gap-4"
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            disable.delete('/account/two-factor', { onFinish: () => disable.reset() });
                        }}
                    >
                        <Input label={t('core.password.current')} type="password" dir="ltr" value={disable.data.password} onChange={(e) => disable.setData('password', e.target.value)} error={disable.errors.password} />
                        <Button type="submit" variant="danger" loading={disable.processing}>{t('core.twofaSetup.disable')}</Button>
                    </form>
                ) : null}
            </Card>
        </SettingsLayout>
    );
}
