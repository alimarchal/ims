import { useEffect } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useToast, type ToastTone } from '@/components/ui';
import { pickText } from '@/components/notifications/parts';
import { cue } from '@/lib/feedback';
import { t } from '@/lib/i18n';
import { startNotifications, type AppNotification } from '@/lib/notifications';
import { hookAudioUnlock, sound } from '@/lib/sound';
import type { SharedProps } from '@/types/core';

const TONE: Record<AppNotification['level'], ToastTone> = { success: 'success', error: 'error', warning: 'warning', info: 'info', urgent: 'success' };

/**
 * Invisible runtime of the feedback system, mounted once with the bell:
 *  - unlocks audio on the first gesture,
 *  - starts the live notification stream (SSE, polling fallback) and turns each new item into a sound + toast,
 *  - plays the right cue for navigation failures (validation, 403/419/5xx, network) and connection changes.
 */
export function FeedbackRuntime() {
    const toast = useToast();
    const { auth } = usePage<SharedProps>().props;
    const user = auth.blocked ? null : auth.user?.uuid ?? null; // while the password must be changed the feed is refused

    useEffect(() => {
        hookAudioUnlock();
        const stop = startNotifications(user, (n) => {
            sound.play(n.level, 'live');
            const body = pickText(n.body);
            toast.show(`${pickText(n.title)}${body ? `: ${body}` : ''}`, TONE[n.level], {
                silent: true,
                duration: n.level === 'urgent' || n.level === 'error' ? 8000 : 5000,
                action: n.url ? { label: t('notif.toast.open'), onClick: () => router.visit(n.url as string) } : undefined,
            });
        });
        const offError = router.on('error', () => cue('warning', 'own'));
        const offHttp = router.on('httpException', (e) => cue(e.detail.response.status === 403 || e.detail.response.status === 419 ? 'warning' : 'error', 'own'));
        const offNet = router.on('networkError', () => cue('error', 'own'));
        const onOffline = () => cue('warning', 'own');
        const onOnline = () => toast.info(t('notif.net.online'));
        window.addEventListener('offline', onOffline);
        window.addEventListener('online', onOnline);

        return () => {
            stop();
            offError();
            offHttp();
            offNet();
            window.removeEventListener('offline', onOffline);
            window.removeEventListener('online', onOnline);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [user]);

    return null;
}
