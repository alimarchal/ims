import { useEffect } from 'react';
import { SoundSettings } from '@/components/notifications/SoundSettings';
import AppLayout from '@/layouts/AppLayout';
import { adoptServerPrefs } from '@/lib/feedback';
import { useT } from '@/lib/i18n';
import type { FeedbackPrefs } from '@/lib/sound';

/** /notifications/settings: personal sound and alert preferences (no permission needed, own account only). */
export default function NotificationSettings({ preferences }: { preferences: FeedbackPrefs }) {
    const { t } = useT();
    useEffect(() => adoptServerPrefs(preferences), [preferences]);

    return (
        <AppLayout title={t('notif.settings.title')} subtitle={t('notif.settings.subtitle')} narrow backHref="/notifications">
            <SoundSettings />
        </AppLayout>
    );
}
