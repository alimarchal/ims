import { useState } from 'react';
import { Badge, Card, Switch } from '@/components/ui';
import SettingsLayout, { SettingsHeading } from '@/layouts/settings/SettingsLayout';
import { useT, type MessageKey } from '@/lib/i18n';

const ROWS: MessageKey[] = ['access.notifications.daily', 'access.notifications.defaulters', 'access.notifications.admissions', 'access.notifications.system'];

/** Settings > Notifications: placeholder until in-app notifications ship (switches are local only, nothing is saved). */
export default function Notifications() {
    const { t } = useT();
    const [on, setOn] = useState<Record<string, boolean>>({ 'access.notifications.system': true });
    return (
        <SettingsLayout>
            <Card>
                <div className="flex items-start justify-between gap-3">
                    <SettingsHeading title={t('access.settings.notifications')} description={t('access.notifications.desc')} />
                    <Badge tone="info">{t('access.notifications.soon')}</Badge>
                </div>
                <ul className="flex flex-col divide-y divide-line">
                    {ROWS.map((k) => (
                        <li key={k} className="py-3">
                            <Switch label={t(k)} checked={on[k] ?? false} onChange={(v) => setOn((o) => ({ ...o, [k]: v }))} disabled />
                        </li>
                    ))}
                </ul>
            </Card>
        </SettingsLayout>
    );
}
