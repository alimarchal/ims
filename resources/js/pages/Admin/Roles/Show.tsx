import { Check, Minus } from 'lucide-react';
import { Card, CardHeader } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import type { I18nLabel } from '@/types/core';

interface Props {
    role: { name: string; label: I18nLabel };
    modules: { key: string; label: I18nLabel; permissions: { name: string; label: I18nLabel; granted: boolean }[] }[];
}

export default function RoleShow({ role, modules }: Props) {
    const { t, pick } = useT();
    return (
        <AppLayout title={pick(role.label)} backHref="/admin/roles" crumbs={[{ label: t('core.roles.title'), href: '/admin/roles' }]}>
            <div className="grid gap-4 lg:grid-cols-2">
                {modules.map((m) => (
                    <Card key={m.key}>
                        <CardHeader title={pick(m.label)} />
                        <ul className="flex flex-col gap-1.5">
                            {m.permissions.map((p) => (
                                <li key={p.name} className="flex items-center gap-2 text-[14px]">
                                    {p.granted ? <Check className="size-4 text-success" aria-label="granted" /> : <Minus className="size-4 text-ink-3" aria-label="not granted" />}
                                    <span className={p.granted ? 'text-ink' : 'text-ink-3'}>{pick(p.label)}</span>
                                    <span className="ltr-iso ms-auto font-mono text-[11px] text-ink-3">{p.name}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                ))}
            </div>
        </AppLayout>
    );
}
