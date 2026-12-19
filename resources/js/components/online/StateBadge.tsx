import { Badge, type Tone } from '@/components/ui';
import { useT, type MessageKey } from '@/lib/i18n';

const STATE_TONE: Record<string, Tone> = { pending: 'warning', approved: 'success', rejected: 'danger', scheduled: 'accent', cancelled: 'neutral', done: 'success', no_show: 'danger' };

/** Status of an online registration or booking. */
export function StateBadge({ status }: { status: string }) {
    const { t } = useT();
    return <Badge tone={STATE_TONE[status] ?? 'neutral'}>{t(`online.state.${status}` as MessageKey)}</Badge>;
}
