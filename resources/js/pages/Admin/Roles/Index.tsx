import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Card } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import type { I18nLabel } from '@/types/core';

interface RoleRow {
    name: string;
    label: I18nLabel;
    permissions_count: number;
    users_count: number;
}

export default function RolesIndex({ roles, permissions_total }: { roles: RoleRow[]; permissions_total: number }) {
    const { t, pick } = useT();
    return (
        <AppLayout title={t('core.roles.title')} subtitle={t('core.roles.subtitle')}>
            <Card flush>
                <ul className="divide-y divide-line">
                    {roles.map((r) => (
                        <li key={r.name}>
                            <Link href={`/admin/roles/${r.name}`} className="flex items-center gap-4 px-4 py-3 transition hover:bg-hover sm:px-6">
                                <span className="flex-1 font-medium text-ink">{pick(r.label)}</span>
                                <span className="text-[13px] text-ink-3">{t('core.roles.permissions')}: <span className="ltr-iso">{r.permissions_count}/{permissions_total}</span></span>
                                <span className="w-24 text-[13px] text-ink-3 max-sm:hidden">{t('core.roles.users')}: {r.users_count}</span>
                                <ChevronRight className="size-4 text-ink-3 rtl:rotate-180" aria-hidden />
                            </Link>
                        </li>
                    ))}
                </ul>
            </Card>
        </AppLayout>
    );
}
