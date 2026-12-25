import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { BadgeCheck, CircleX, Search, ShieldAlert } from 'lucide-react';
import { Badge, Button, Card, DescriptionList, EmptyState, Input } from '@/components/ui';
import { QrScanner } from '@/components/certificates/QrScanner';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Result {
    status: 'valid' | 'revoked';
    serial: string;
    code: string;
    holder: string;
    father: string | null;
    admission_no: string | null;
    program: string;
    grade: string | null;
    percentage: string | null;
    issued_on: string;
    branch: string | null;
    issued_by: string | null;
    revoked_at: string | null;
    revoke_reason: string | null;
    revoked_by: string | null;
    verify_url: string | null;
}

export default function StaffVerify({ q, result, searched }: { q: string; result: Result | null; searched: boolean }) {
    const { t } = useT();
    const [value, setValue] = useState(q);
    const go = (v: string) => router.get('/certificates/verify', { q: v }, { preserveState: true, replace: true, only: ['q', 'result', 'searched'] });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (value.trim()) go(value.trim());
    };

    return (
        <AppLayout title={t('cert.verify.title')} subtitle={t('cert.verify.subtitle')}>
            <div className="grid items-start gap-4 xl:grid-cols-[24rem_minmax(0,1fr)]">
                <Card>
                    <form onSubmit={submit} className="flex flex-col gap-3">
                        <Input label={t('cert.verify.input')} hint={t('cert.verify.inputHint')} fieldClassName="flex-1" leading={<Search className="size-4" aria-hidden />} value={value} onChange={(e) => setValue(e.target.value)} autoComplete="off" autoCapitalize="characters" spellCheck={false} data-autofocus />
                        <div className="flex gap-2">
                            <Button type="submit" variant="primary" disabled={!value.trim()}>{t('cert.verify.check')}</Button>
                            <QrScanner onResult={(text) => { setValue(text); go(text); }} />
                        </div>
                    </form>
                </Card>

                {!searched ? (
                    <Card><EmptyState icon={BadgeCheck} title={t('cert.verify.idle')} description={t('cert.verify.subtitle')} /></Card>
                ) : null}

                {searched && result === null ? (
                    <Card><EmptyState icon={CircleX} title={t('cert.verify.notFound')} description={t('cert.verify.notFoundHint')} /></Card>
                ) : null}

                {result ? (
                    <Card className="flex flex-col gap-4" aria-live="polite">
                        <div className="flex items-center gap-3">
                            <span className={`grid size-12 place-items-center rounded-2xl ${result.status === 'valid' ? 'bg-success-soft text-success' : 'bg-danger-soft text-danger'}`}>
                                {result.status === 'valid' ? <BadgeCheck className="size-7" aria-hidden /> : <ShieldAlert className="size-7" aria-hidden />}
                            </span>
                            <div>
                                <p className="text-[20px] font-semibold text-ink">{result.status === 'valid' ? t('cert.verify.valid') : t('cert.verify.revoked')}</p>
                                <p className="ltr-iso text-[13px] text-ink-3">{result.serial}</p>
                            </div>
                        </div>
                        {result.status === 'revoked' ? (
                            <div className="rounded-xl bg-danger-soft p-3 text-[13px] text-danger">
                                {t('cert.verify.revokedOn', { date: result.revoked_at ? formatDate(result.revoked_at) : '-' })}
                                {result.revoke_reason ? <><br />{t('cert.issued.reason')}: {result.revoke_reason}</> : null}
                                {result.revoked_by ? <><br />{t('cert.verify.by')}: {result.revoked_by}</> : null}
                            </div>
                        ) : null}
                        <DescriptionList
                            columns={3}
                            items={[
                                { label: t('cert.issued.holder'), value: result.holder },
                                { label: t('cert.verify.father'), value: result.father ?? '-' },
                                { label: t('cert.verify.admission'), value: <span className="ltr-iso">{result.admission_no ?? '-'}</span> },
                                { label: t('cert.issued.program'), value: result.program },
                                { label: t('cert.issued.grade'), value: <>{result.grade ?? '-'} {result.percentage ? <Badge>{result.percentage}</Badge> : null}</> },
                                { label: t('cert.issued.issuedOn'), value: formatDate(result.issued_on) },
                                { label: t('cert.verify.campus'), value: result.branch ?? '-' },
                                { label: t('cert.issued.by'), value: result.issued_by ?? '-' },
                                { label: t('cert.issued.code'), value: <span className="ltr-iso font-mono">{result.code}</span> },
                            ]}
                        />
                    </Card>
                ) : null}
            </div>
        </AppLayout>
    );
}
