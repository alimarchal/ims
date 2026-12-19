import { useState, type FormEvent } from 'react';
import { Link, router } from '@inertiajs/react';
import { Building2, Plus, Search } from 'lucide-react';
import { Badge, Card, EmptyState, Input, LinkButton } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';

interface BranchRow {
    id: string;
    code: string;
    name: string;
    city: string | null;
    phone: string | null;
    is_main: boolean;
    is_active: boolean;
    users_count: number;
}

export default function BranchesIndex({ branches, filters, can }: { branches: BranchRow[]; filters: { q: string }; can: { create: boolean; update: boolean } }) {
    const { t } = useT();
    const [q, setQ] = useState(filters.q);

    return (
        <AppLayout
            title={t('core.branches.title')}
            subtitle={t('core.branches.subtitle')}
            actions={can.create ? <LinkButton href="/admin/branches/create" variant="primary" icon={<Plus className="size-4" aria-hidden />}>{t('core.branches.new')}</LinkButton> : null}
        >
            <Card flush>
                <form
                    className="border-b border-line p-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        router.get('/admin/branches', q ? { q } : {}, { preserveState: true, replace: true });
                    }}
                >
                    <Input label={t('core.common.search')} hideLabel type="search" placeholder={t('core.common.search')} leading={<Search className="size-4" aria-hidden />} value={q} onChange={(e) => setQ(e.target.value)} />
                </form>
                {branches.length === 0 ? (
                    <EmptyState icon={Building2} title={t('core.branches.empty')} compact />
                ) : (
                    <ul className="divide-y divide-line">
                        {branches.map((b) => {
                            const row = (
                                <div className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 sm:px-6">
                                    <Badge tone="accent">{b.code}</Badge>
                                    <span className="min-w-0 flex-1 truncate font-medium text-ink">{b.name}</span>
                                    {b.is_main ? <Badge tone="info">{t('core.branches.main')}</Badge> : null}
                                    <span className="text-[13px] text-ink-3 max-sm:hidden">{b.city}</span>
                                    <span className="text-[13px] text-ink-3">{t('core.roles.users')}: {b.users_count}</span>
                                    {!b.is_active ? <Badge tone="danger">{t('core.common.inactive')}</Badge> : null}
                                </div>
                            );
                            return <li key={b.id}>{can.update ? <Link href={`/admin/branches/${b.id}/edit`} className="block transition hover:bg-hover">{row}</Link> : row}</li>;
                        })}
                    </ul>
                )}
            </Card>
        </AppLayout>
    );
}
