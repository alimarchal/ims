import { Link } from '@inertiajs/react';
import { Card } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import { iconFor } from '@/lib/icons';
import { useShared } from '@/lib/shared';

/** Fallback landing page: shortcuts to every menu entry the user can open. */
export default function Home() {
    const { t, pick } = useT();
    const shared = useShared();

    return (
        <AppLayout title={t('core.home.title')} subtitle={t('core.home.subtitle')}>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {shared.nav.flatMap((g) => g.items).map((item) => {
                    const Icon = iconFor(item.icon);
                    return (
                        <Link key={item.key} href={item.href}>
                            <Card interactive className="flex items-center gap-3">
                                <span className="grid size-10 place-items-center rounded-xl bg-accent-soft text-accent"><Icon className="size-5" aria-hidden /></span>
                                <span className="font-medium text-ink">{pick(item.label)}</span>
                            </Card>
                        </Link>
                    );
                })}
            </div>
        </AppLayout>
    );
}
