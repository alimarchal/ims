import { StatusPill, type Tone } from '@/components/ui';
import { useT, type MessageKey } from '@/lib/i18n';

export { ChannelBadge } from '@/components/crm/parts';

const TONE: Record<string, Tone> = { draft: 'neutral', scheduled: 'warning', running: 'accent', done: 'success', cancelled: 'neutral', failed: 'danger' };

export function CampaignStatus({ status }: { status: string }) {
    const { t } = useT();
    return <StatusPill status={status} tone={TONE[status]} label={t(`crm.campaign.status.${status}` as MessageKey)} />;
}
