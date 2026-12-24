import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { BellOff, CheckCheck, Settings2 } from 'lucide-react';
import { FilterBar, type FilterDef } from '@/components/datalist';
import { NotificationList } from '@/components/notifications/NotificationList';
import { levelLabel } from '@/components/notifications/parts';
import { Button, Card, EmptyState, LinkButton, Pagination } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import { markAllRead, markRead, removeNotification, type AppNotification } from '@/lib/notifications';
import { SOUND_LEVELS, type SoundLevel } from '@/lib/sound';

interface Props {
    data: AppNotification[];
    meta: { current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null };
    unread: number;
    filters: { level: SoundLevel | null; unread: boolean };
}

/** /notifications: the full list, grouped by day. Same filter toolbar as every other list. */
export default function NotificationsIndex({ data, meta, unread, filters }: Props) {
    const { t } = useT();
    const [rows, setRows] = useState(data);
    useEffect(() => setRows(data), [data]);

    const visit = (next: Partial<{ level: string | null; unread: boolean; page: number }>) => {
        const q = { level: filters.level ?? undefined, unread: filters.unread ? 1 : undefined, ...next } as Record<string, unknown>;
        if (q.level === null) delete q.level;
        if (q.unread === false) delete q.unread;
        router.get('/notifications', q as Record<string, string | number>, { preserveScroll: true, preserveState: true, only: ['data', 'meta', 'unread', 'filters'] });
    };
    const defs: FilterDef[] = [
        { key: 'unread', label: t('notif.show'), type: 'select', options: [{ value: '1', label: t('notif.onlyUnread') }] },
        { key: 'level', label: t('notif.levelFilter'), type: 'select', options: SOUND_LEVELS.map((l) => ({ value: l, label: levelLabel(l) })) },
    ];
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
            actions={
                <>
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
            <div className="mb-4">
                <FilterBar
                    id="notifications"
                    values={{ ...(filters.level ? { level: filters.level } : {}), ...(filters.unread ? { unread: '1' } : {}) }}
                    onChange={(next) => visit({ level: next.level ?? null, unread: next.unread === '1', page: 1 })}
                    filters={defs}
                    quickKey="unread"
                />
            </div>

            <Card className="!p-1.5">
                {rows.length === 0 ? <EmptyState
                        icon={BellOff}
                        title={filters.level || filters.unread ? t('list.emptyFiltered') : t('notif.empty')}
                        description={filters.level || filters.unread ? t('list.emptyFilteredHint') : t('notif.emptyHint')}
                        action={filters.level || filters.unread ? <Button onClick={() => visit({ level: null, unread: false, page: 1 })}>{t('filters.clearAll')}</Button> : undefined}
                    /> : <NotificationList items={rows} onRead={read} onRemove={remove} />}
            </Card>

            {meta.last_page > 1 ? (
                <div className="mt-4">
                    <Pagination meta={meta} onPage={(page) => visit({ page })} />
                </div>
            ) : null}
        </AppLayout>
    );
}
