import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { BellOff, CheckCheck, Settings2, SlidersHorizontal } from 'lucide-react';
import { NotificationList } from '@/components/notifications/NotificationList';
import { levelLabel, LEVEL_TONE } from '@/components/notifications/parts';
import { Button, Card, EmptyState, LinkButton, Pagination } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { markAllRead, markRead, removeNotification, type AppNotification } from '@/lib/notifications';
import { SOUND_LEVELS, type SoundLevel } from '@/lib/sound';

interface Props {
    data: AppNotification[];
    meta: { current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null };
    unread: number;
    filters: { level: SoundLevel | null; unread: boolean };
}

/** /notifications: the full list, grouped by day. Filters are hidden behind the Filters button. */
export default function NotificationsIndex({ data, meta, unread, filters }: Props) {
    const { t } = useT();
    const [rows, setRows] = useState(data);
    const [open, setOpen] = useState(Boolean(filters.level || filters.unread));
    useEffect(() => setRows(data), [data]);

    const visit = (next: Partial<{ level: string | null; unread: boolean; page: number }>) => {
        const q = { level: filters.level ?? undefined, unread: filters.unread ? 1 : undefined, ...next } as Record<string, unknown>;
        if (q.level === null) delete q.level;
        if (q.unread === false) delete q.unread;
        router.get('/notifications', q as Record<string, string | number>, { preserveScroll: true, preserveState: true, only: ['data', 'meta', 'unread', 'filters'] });
    };
    const read = (id: string) => {
        setRows((r) => r.map((n) => (n.id === id ? { ...n, read_at: n.read_at ?? new Date().toISOString() } : n)));
        void markRead(id);
    };
    const remove = (id: string) => {
        setRows((r) => r.filter((n) => n.id !== id));
        void removeNotification(id);
    };

    return (
        <AppLayout
            title={t('notif.title')}
            subtitle={unread > 0 ? t('notif.unread', { n: unread }) : t('notif.subtitle')}
            narrow
            actions={
                <>
                    <Button icon={<SlidersHorizontal className="size-4" aria-hidden />} onClick={() => setOpen((o) => !o)} aria-pressed={open}>
                        {t('notif.filters')}
                    </Button>
                    <LinkButton href="/notifications/settings" icon={<Settings2 className="size-4" aria-hidden />}>
                        {t('notif.settings')}
                    </LinkButton>
                    <Button
                        variant="primary"
                        icon={<CheckCheck className="size-4" aria-hidden />}
                        disabled={unread === 0}
                        onClick={() => {
                            setRows((r) => r.map((n) => ({ ...n, read_at: n.read_at ?? new Date().toISOString() })));
                            void markAllRead().then(() => router.reload({ only: ['unread'] }));
                        }}
                    >
                        {t('notif.markAll')}
                    </Button>
                </>
            }
        >
            {open ? (
                <div className="mb-4 flex flex-wrap gap-2" data-testid="notification-page-filters">
                    <button type="button" aria-pressed={filters.unread} onClick={() => visit({ unread: !filters.unread, page: 1 })} className={cn('h-9 rounded-full px-3.5 text-[13px] font-medium transition', filters.unread ? 'bg-accent-solid text-white' : 'bg-active text-ink-2 hover:text-ink')}>
                        {t('notif.onlyUnread')}
                    </button>
                    {SOUND_LEVELS.map((l) => (
                        <button key={l} type="button" aria-pressed={filters.level === l} onClick={() => visit({ level: filters.level === l ? null : l, page: 1 })} className={cn('h-9 rounded-full px-3.5 text-[13px] font-medium transition', filters.level === l ? 'bg-accent-solid text-white' : LEVEL_TONE[l])}>
                            {levelLabel(l)}
                        </button>
                    ))}
                </div>
            ) : null}

            <Card className="!p-1.5">
                {rows.length === 0 ? <EmptyState icon={BellOff} title={t('notif.empty')} description={t('notif.emptyHint')} /> : <NotificationList items={rows} onRead={read} onRemove={remove} />}
            </Card>

            {meta.last_page > 1 ? (
                <div className="mt-4">
                    <Pagination meta={meta} onPage={(page) => visit({ page })} />
                </div>
            ) : null}
        </AppLayout>
    );
}
