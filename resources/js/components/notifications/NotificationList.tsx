import { router } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';
import { markRead, removeNotification, type AppNotification } from '@/lib/notifications';
import { groupByDay, LEVEL_TONE, notificationIcon, pickText, timeOf } from '@/components/notifications/parts';

interface Props {
    items: AppNotification[];
    /** Called after the user opens or removes an item (closes the dropdown). */
    onNavigate?: () => void;
    onRead?: (id: string) => void;
    onRemove?: (id: string) => void;
    compact?: boolean;
}

/** Notifications grouped by day; a click marks the item read and opens its link. */
export function NotificationList({ items, onNavigate, onRead, onRemove, compact }: Props) {
    const open = (n: AppNotification) => {
        void (onRead ? onRead(n.id) : markRead(n.id));
        onNavigate?.();
        if (n.url) router.visit(n.url);
    };

    return (
        <div data-testid="notification-list">
            {groupByDay(items).map((g) => (
                <section key={g.label} aria-label={g.label}>
                    <h3 className="sticky top-0 z-[1] bg-transparent px-3 pt-3 pb-1 text-[11px] font-semibold tracking-wide text-ink-3 uppercase">{g.label}</h3>
                    <ul className={cn('grid gap-0.5', !compact && 'xl:grid-cols-2 xl:gap-x-3')}>
                        {g.items.map((n) => {
                            const Icon = notificationIcon(n);
                            const unread = n.read_at === null;
                            return (
                                <li key={n.id} className="group relative" data-testid={`notification-${n.level}`}>
                                    <button
                                        type="button"
                                        onClick={() => open(n)}
                                        className={cn('flex w-full items-start gap-3 rounded-xl px-3 py-2.5 text-start outline-none transition hover:bg-hover focus-visible:bg-hover', unread && 'bg-accent-soft/40')}
                                    >
                                        <span className={cn('mt-0.5 grid size-9 shrink-0 place-items-center rounded-full', LEVEL_TONE[n.level])}>
                                            <Icon className="size-[18px]" aria-hidden />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="flex items-baseline gap-2">
                                                <span className={cn('min-w-0 flex-1 truncate text-[14px] text-ink', unread ? 'font-semibold' : 'font-medium')}>{pickText(n.title)}</span>
                                                <span className="shrink-0 text-[11px] text-ink-3">{timeOf(n.created_at)}</span>
                                            </span>
                                            <span className={cn('mt-0.5 block text-[13px] text-ink-2', compact ? 'line-clamp-2' : 'line-clamp-3')}>{pickText(n.body)}</span>
                                        </span>
                                        {unread ? <span className="mt-2 size-2 shrink-0 rounded-full bg-accent-solid" aria-label={t('notif.markRead')} /> : null}
                                    </button>
                                    <span className="absolute end-2 top-2 hidden gap-1 group-focus-within:flex group-hover:flex">
                                        {unread ? (
                                            <button type="button" aria-label={t('notif.markRead')} title={t('notif.markRead')} onClick={() => void (onRead ? onRead(n.id) : markRead(n.id))} className="grid size-7 place-items-center rounded-full bg-surface text-ink-2 shadow-[var(--shadow-xs)] hover:text-ink">
                                                <Check className="size-3.5" aria-hidden />
                                            </button>
                                        ) : null}
                                        <button type="button" aria-label={t('notif.dismiss')} title={t('notif.dismiss')} onClick={() => void (onRemove ? onRemove(n.id) : removeNotification(n.id))} className="grid size-7 place-items-center rounded-full bg-surface text-ink-2 shadow-[var(--shadow-xs)] hover:text-danger">
                                            <X className="size-3.5" aria-hidden />
                                        </button>
                                    </span>
                                </li>
                            );
                        })}
                    </ul>
                </section>
            ))}
        </div>
    );
}
