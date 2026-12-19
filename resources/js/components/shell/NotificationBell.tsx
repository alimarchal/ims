import { Bell, BellOff } from 'lucide-react';
import { EmptyState, IconButton, Popover } from '@/components/ui';
import { t } from '@/lib/i18n';

/**
 * Placeholder bell. The messaging module will feed `count` and items (database notifications, polled or via shared props).
 */
export function NotificationBell({ count = 0 }: { count?: number }) {
    return (
        <Popover
            label={t('notifications.title')}
            align="end"
            panelClassName="w-80"
            trigger={(p) => <IconButton {...p} label={t('notifications.title')} icon={<Bell className="size-[18px]" aria-hidden />} badge={count} />}
        >
            <div className="px-2 pt-2 text-[14px] font-semibold text-ink">{t('notifications.title')}</div>
            <EmptyState compact icon={BellOff} title={t('notifications.empty')} description={t('notifications.emptyHint')} />
        </Popover>
    );
}
