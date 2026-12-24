import { Link } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { Badge, Card } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Item {
    key: string;
    label: { en: string; ur: string };
    event: string | null;
    edited: boolean;
    inactive: number;
}

export default function TemplatesIndex({ templates }: { templates: Item[] }) {
    const { t, pick } = useT();

    return (
        <AppLayout title={t('messaging.templates.title')} subtitle={t('messaging.templates.subtitle')}>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                {templates.map((x) => (
                    <Link key={x.key} href={`/messages/templates/${x.key}`} className="group block rounded-[20px] outline-none focus-visible:ring-2 focus-visible:ring-accent">
                        <Card className="h-full transition group-hover:bg-hover">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <h2 className="truncate text-[17px] font-semibold">{pick(x.label)}</h2>
                                    <p className="mt-0.5 text-[13px] text-ink-3">
                                        {x.event ? t('messaging.templates.event', { event: t(`messaging.rules.event.${x.event}` as MessageKey) }) : t('messaging.templates.manualOnly')}
                                    </p>
                                </div>
                                <Pencil className="mt-1 size-4 shrink-0 text-ink-3 group-hover:text-accent" aria-hidden />
                            </div>
                            <div className="mt-3 flex flex-wrap gap-1.5">
                                <Badge tone="neutral">EN</Badge>
                                <Badge tone="neutral">اردو</Badge>
                                {x.edited ? <Badge tone="accent">{t('messaging.templates.edited')}</Badge> : null}
                                {x.inactive > 0 ? <Badge tone="warning">{t('messaging.templates.inactive', { n: x.inactive })}</Badge> : null}
                            </div>
                        </Card>
                    </Link>
                ))}
            </div>
        </AppLayout>
    );
}
