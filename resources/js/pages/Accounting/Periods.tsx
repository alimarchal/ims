import { router } from '@inertiajs/react';
import { Lock, LockOpen } from 'lucide-react';
import { Badge, Button, Card, useConfirm } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Period { key: string; name: string; start: string; end: string; status: string; entries: number; closed_at: string | null }

export default function Periods({ periods }: { periods: Period[] }) {
    const { t } = useT();
    const confirm = useConfirm();
    const close = async (p: Period) => {
        const r = await confirm({ title: t('accounting.periods.closeTitle', { m: p.name }), description: t('accounting.periods.closeBody'), confirmLabel: t('accounting.periods.close') });
        if (r.confirmed) router.post(`/accounting/periods/${p.key}/close`, {}, { preserveScroll: true });
    };
    const reopen = async (p: Period) => {
        const r = await confirm({ title: t('accounting.periods.reopenTitle', { m: p.name }), confirmLabel: t('accounting.periods.reopen'), danger: true, reason: { label: t('accounting.reverse.reason'), required: true, minLength: 3 } });
        if (r.confirmed) router.post(`/accounting/periods/${p.key}/reopen`, { reason: r.reason }, { preserveScroll: true });
    };
    const statusKey = (s: string) => (`accounting.periods.status.${['open', 'closed', 'locked', 'draft'].includes(s) ? s : 'open'}`) as MessageKey;

    return (
        <AppLayout title={t('accounting.periods')} subtitle={t('accounting.periods.subtitle')} backHref="/accounting/chart">
            <Card flush>
                <ul className="divide-y divide-line" data-testid="periods">
                    {periods.map((p) => (
                        <li key={p.key} className="flex flex-wrap items-center gap-3 px-4 py-3 sm:px-6">
                            <div className="min-w-0 flex-1">
                                <div className="font-medium text-ink">{p.name}</div>
                                <div className="text-[12px] text-ink-3">{formatDate(p.start)} – {formatDate(p.end)} · {t('accounting.periods.entries', { n: p.entries })}</div>
                            </div>
                            <Badge tone={p.status === 'open' ? 'success' : 'neutral'}>{t(statusKey(p.status))}</Badge>
                            {p.status === 'open'
                                ? <Button size="sm" variant="ghost" icon={<Lock className="size-4" aria-hidden />} onClick={() => void close(p)} data-testid={`close-${p.key}`}>{t('accounting.periods.close')}</Button>
                                : p.status === 'closed' ? <Button size="sm" variant="ghost" icon={<LockOpen className="size-4" aria-hidden />} onClick={() => void reopen(p)} data-testid={`reopen-${p.key}`}>{t('accounting.periods.reopen')}</Button> : null}
                        </li>
                    ))}
                </ul>
            </Card>
        </AppLayout>
    );
}
