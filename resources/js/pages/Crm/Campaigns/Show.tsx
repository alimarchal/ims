import { useEffect } from 'react';
import { router } from '@inertiajs/react';
import { Ban, Clock } from 'lucide-react';
import { Badge, Button, Card, CardHeader, useDialog } from '@/components/ui';
import { CampaignStatus } from '@/components/crm/campaign-parts';
import { ChannelBadge, Tile } from '@/components/crm/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    campaign: { id: string; name: string; status: string; channels: string[]; scheduled_at: string | null; started_at: string | null; finished_at: string | null; created_at: string; by: string | null; body: string; subject: string | null; locale: 'en' | 'ur' };
    report: { queued: number; sent: number; failed: number; skipped: number; by_channel: Record<string, Record<string, number>>; skip_reasons: Record<string, number> };
    problems: { name: string; type: string; channel: string; reason: string | null }[];
    can: { cancel: boolean };
    whatsapp_mode: string;
}

export default function CampaignShow({ campaign, report, problems, can, whatsapp_mode }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const total = report.queued + report.sent + report.failed + report.skipped;
    const live = campaign.status === 'running' || (campaign.status === 'done' && report.queued > 0);

    useEffect(() => {
        if (!live) return;
        const id = window.setInterval(() => router.reload({ only: ['campaign', 'report', 'problems'], headers: { 'X-Background': '1' } }), 4000);
        return () => window.clearInterval(id);
    }, [live]);

    const cancel = async () => {
        const r = await dialog.confirm({ title: t('crm.campaign.cancelTitle'), description: t('crm.campaign.cancelBody'), confirmLabel: t('crm.campaign.cancel'), danger: true });
        if (r.confirmed) router.post(`/crm/campaigns/${campaign.id}/cancel`);
    };

    return (
        <AppLayout title={campaign.name} subtitle={campaign.by ?? undefined} backHref="/crm/campaigns" crumbs={[{ label: t('crm.campaigns.title'), href: '/crm/campaigns' }, { label: campaign.name }]}
            actions={can.cancel ? <Button variant="danger-ghost" icon={<Ban className="size-4" />} onClick={() => void cancel()}>{t('crm.campaign.cancel')}</Button> : undefined}>
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <CampaignStatus status={campaign.status} />
                {campaign.channels.map((c) => <ChannelBadge key={c} channel={c} />)}
                {campaign.status === 'scheduled' && campaign.scheduled_at ? <Badge tone="warning" icon={<Clock className="size-3.5" />}>{t('crm.campaign.scheduledFor', { date: formatDate(campaign.scheduled_at, true) })}</Badge> : null}
                {campaign.started_at ? <span className="text-[13px] text-ink-3">{t('crm.campaign.startedAt', { date: formatDate(campaign.started_at, true) })}</span> : null}
            </div>
            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Tile label={t('crm.report.queued')} value={report.queued} tone="text-warning" />
                <Tile label={t('crm.report.sent')} value={report.sent} tone="text-success" />
                <Tile label={t('crm.report.failed')} value={report.failed} tone="text-danger" />
                <Tile label={t('crm.report.skipped')} value={report.skipped} />
            </div>
            {whatsapp_mode === 'link' && report.queued > 0 && campaign.channels.includes('whatsapp') ? <p className="mb-4 rounded-[14px] bg-info-soft p-3.5 text-[13px] text-ink-2" role="note">{t('crm.campaign.linkMode')}</p> : null}
            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader title={t('crm.report.byChannel')} />
                    {total === 0 ? <p className="text-[13px] text-ink-3">{campaign.status === 'scheduled' ? t('crm.report.notStarted') : t('crm.report.none')}</p> : (
                        <table className="w-full text-[13px]">
                            <thead className="text-ink-3"><tr><th className="py-1 text-start font-medium" /><th className="py-1 text-end font-medium">{t('crm.report.queued')}</th><th className="py-1 text-end font-medium">{t('crm.report.sent')}</th><th className="py-1 text-end font-medium">{t('crm.report.failed')}</th><th className="py-1 text-end font-medium">{t('crm.report.skipped')}</th></tr></thead>
                            <tbody>{Object.entries(report.by_channel).map(([c, v]) => (
                                <tr key={c} className="border-t border-line"><td className="py-2"><ChannelBadge channel={c} /></td>{(['queued', 'sent', 'failed', 'skipped'] as const).map((k) => <td key={k} className="py-2 text-end tabular-nums">{v[k] ?? 0}</td>)}</tr>
                            ))}</tbody>
                        </table>
                    )}
                    {Object.keys(report.skip_reasons).length ? (
                        <div className="mt-4"><p className="mb-1 text-[12px] font-medium text-ink-3">{t('crm.report.whySkipped')}</p>
                            <ul className="text-[13px] text-ink-2">{Object.entries(report.skip_reasons).map(([r, n]) => <li key={r}>{n} x {r === 'no consent' ? t('crm.report.noConsent') : r === 'opted out' ? t('crm.consent.optedOut') : r === 'duplicate' ? t('crm.report.duplicate') : r}</li>)}</ul></div>
                    ) : null}
                </Card>
                <Card>
                    <CardHeader title={t('crm.report.message')} />
                    {campaign.subject ? <p className="mb-1 text-[13px] font-medium" dir="auto">{campaign.subject}</p> : null}
                    <p className="text-[14px] whitespace-pre-wrap" dir={campaign.locale === 'ur' ? 'rtl' : 'ltr'}>{campaign.body}</p>
                </Card>
            </div>
            {problems.length ? (
                <Card className="mt-4">
                    <CardHeader title={t('crm.report.problems')} description={t('crm.report.problemsHint')} />
                    <ul className="divide-y divide-line">
                        {problems.map((p, i) => (
                            <li key={i} className="flex flex-wrap items-center gap-2 py-2 text-[13px]">
                                <span className="font-medium" dir="auto">{p.name}</span><Badge tone="neutral">{t(`crm.dup.${p.type === 'contact' ? 'contact' : p.type}` as MessageKey)}</Badge><ChannelBadge channel={p.channel} />
                                <span className="text-ink-3">{p.reason === 'no consent' ? t('crm.report.noConsent') : p.reason === 'opted out' ? t('crm.consent.optedOut') : p.reason}</span>
                            </li>
                        ))}
                    </ul>
                </Card>
            ) : null}
        </AppLayout>
    );
}
