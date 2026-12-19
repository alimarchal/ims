import { SoundSettings } from '@/components/notifications/SoundSettings';
import SettingsLayout, { SettingsHeading } from '@/layouts/settings/SettingsLayout';
import { useT } from '@/lib/i18n';

/** Settings > Notifications: sound, volume, quiet mode, reduced motion and "Test sound" (docs/ui/feedback.md). Saved per user on the server. */
export default function Notifications() {
    const { t } = useT();
    return (
        <SettingsLayout>
            <SettingsHeading title={t('notif.settings.title')} description={t('notif.settings.subtitle')} />
            <SoundSettings />
        </SettingsLayout>
    );
}
