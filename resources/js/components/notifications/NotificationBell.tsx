import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Bell, BellOff, CheckCheck, Settings2, SlidersHorizontal } from 'lucide-react';
import { Button, EmptyState, IconButton, Popover, Skeleton } from '@/components/ui';
import { FeedbackRuntime } from '@/components/notifications/FeedbackRuntime';
import { NotificationList } from '@/components/notifications/NotificationList';
import { levelLabel, LEVEL_TONE } from '@/components/notifications/parts';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';
import { loadFeed, markAllRead, useNotificationState } from '@/lib/notifications';
import { SOUND_LEVELS, type SoundLevel } from '@/lib/sound';

/**
 * Header bell: unread badge, frosted dropdown (grouped by day, mark read / all, filters hidden behind a toggle) and the live runtime.
 * On phones the panel spans the screen width. Mount once in the shell header.
 */
export function NotificationBell() {
    const { items, unread, loaded, failed } = useNotificationState();
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [level, setLevel] = useState<SoundLevel | null>(null);
    const [onlyUnread, setOnlyUnread] = useState(false);

    const shown = items.filter((n) => (level === null || n.level === level) && (!onlyUnread || n.read_at === null)).slice(0, 12);
    const filtering = level !== null || onlyUnread;

    return (
        <>
            <FeedbackRuntime />
            <Popover
                label={t('notif.title')}
                align="end"
                className="max-sm:static"
                panelClassName="w-[min(24rem,calc(100vw-1.5rem))] max-sm:fixed max-sm:inset-x-3 max-sm:top-16 max-sm:w-auto p-0 !bg-surface"
                trigger={(p) => <IconButton {...p} label={t('notif.open')} icon={<Bell className="size-[18px]" aria-hidden />} badge={unread} data-testid="notification-bell" />}
            >
                {({ close }) => (
                    <div className="flex max-h-[min(34rem,calc(100dvh-6rem))] flex-col" data-testid="notification-panel">
                        <div className="flex items-center gap-1 px-3 pt-3 pb-2">
                            <h2 className="min-w-0 flex-1 truncate text-[16px] font-semibold text-ink">{t('notif.title')}</h2>
                            <IconButton size="sm" label={t('notif.filters')} icon={<SlidersHorizontal className="size-4" aria-hidden />} onClick={() => setFiltersOpen((o) => !o)} aria-pressed={filtersOpen || filtering} className={cn((filtersOpen || filtering) && 'bg-accent-soft text-accent')} />
                            <IconButton size="sm" label={t('notif.markAll')} icon={<CheckCheck className="size-4" aria-hidden />} onClick={() => void markAllRead()} disabled={unread === 0} data-testid="notification-mark-all" />
                            <Link href="/notifications/settings" onClick={close} aria-label={t('notif.settings')} title={t('notif.settings')} className="grid size-8 place-items-center rounded-full text-ink-2 transition hover:bg-hover">
                                <Settings2 className="size-4" aria-hidden />
                            </Link>
                        </div>

                        {filtersOpen ? (
                            <div className="flex flex-wrap items-center gap-1.5 px-3 pb-2" data-testid="notification-filters">
                                <button type="button" onClick={() => setOnlyUnread((v) => !v)} aria-pressed={onlyUnread} className={cn('h-7 rounded-full px-2.5 text-[12px] font-medium transition', onlyUnread ? 'bg-accent-solid text-white' : 'bg-active text-ink-2 hover:text-ink')}>
                                    {t('notif.onlyUnread')}
                                </button>
                                {SOUND_LEVELS.map((l) => (
                                    <button key={l} type="button" aria-pressed={level === l} onClick={() => setLevel(level === l ? null : l)} className={cn('h-7 rounded-full px-2.5 text-[12px] font-medium transition', level === l ? 'bg-accent-solid text-white' : LEVEL_TONE[l])}>
                                        {levelLabel(l)}
                                    </button>
                                ))}
                            </div>
                        ) : null}

                        <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-1.5 pb-1">
                            {!loaded ? (
                                <div className="grid gap-2 p-3">
                                    <Skeleton className="h-12" />
                                    <Skeleton className="h-12" />
                                </div>
                            ) : failed && items.length === 0 ? (
                                <EmptyState compact icon={BellOff} title={t('notif.loadFailed')} action={<Button size="sm" onClick={() => void loadFeed()}>{t('common.retry')}</Button>} />
                            ) : shown.length === 0 ? (
                                <EmptyState compact icon={BellOff} title={t('notif.empty')} description={t('notif.emptyHint')} />
                            ) : (
                                <NotificationList items={shown} onNavigate={close} compact />
                            )}
                        </div>

                        <div className="border-t border-line p-1.5">
                            <Link href="/notifications" onClick={close} className="grid h-10 place-items-center rounded-[10px] text-[14px] font-medium text-accent transition hover:bg-hover lg:h-9" data-testid="notification-see-all">
                                {t('notif.seeAll')}
                            </Link>
                        </div>
                    </div>
                )}
            </Popover>
        </>
    );
}
