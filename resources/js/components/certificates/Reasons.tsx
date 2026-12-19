import { Badge } from '@/components/ui';
import { formatMoney } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Reason } from '@/components/certificates/types';

/** Why a student is not ready for a certificate yet (or "Ready"). */
export function Reasons({ ready, reasons }: { ready: boolean; reasons: Reason[] }) {
    const { t } = useT();

    if (ready) return <Badge tone="success">{t('cert.elig.ready')}</Badge>;

    return (
        <span className="flex flex-wrap gap-1">
            {reasons.map((r) => (
                <Badge key={r.code} tone={r.code === 'fees_due' ? 'warning' : 'danger'}>
                    {r.code === 'fees_due' ? t('cert.elig.feesDue', { amount: formatMoney(r.amount ?? 0) }) : t(`cert.elig.reason.${r.code}` as 'cert.elig.reason.failed')}
                </Badge>
            ))}
        </span>
    );
}
