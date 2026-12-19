import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { History, Search } from 'lucide-react';
import { Badge, Button, Card, EmptyState, Input } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Entry {
    id: number;
    event: string | null;
    description: string;
    subject_type: string | null;
    subject_id: string | null;
    properties: Record<string, unknown> | null;
    ip_address: string | null;
    causer_name: string | null;
    created_at: string;
}

interface Props {
    entries: { data: Entry[]; page: number; has_more: boolean };
    filters: { event: string };
}

export default function AuditIndex({ entries, filters }: Props) {
    const { t } = useT();
    const [event, setEvent] = useState(filters.event);
    const go = (page: number) => router.get('/admin/audit', { ...(event ? { event } : {}), page }, { preserveState: true, preserveScroll: true });

    return (
        <AppLayout title={t('core.audit.title')} subtitle={t('core.audit.subtitle')} wide>
            <Card flush>
                <form
                    className="border-b border-line p-4"
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        go(1);
                    }}
                >
                    <Input label={t('core.audit.filter')} hideLabel dir="ltr" type="search" placeholder={t('core.audit.filter')} leading={<Search className="size-4" aria-hidden />} value={event} onChange={(e) => setEvent(e.target.value)} />
                </form>
                {entries.data.length === 0 ? (
                    <EmptyState icon={History} title={t('core.audit.empty')} compact />
                ) : (
                    <ul className="divide-y divide-line">
                        {entries.data.map((e) => (
                            <li key={e.id} className="px-4 py-3 sm:px-6">
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <Badge tone="accent"><span className="ltr-iso">{e.event ?? e.description}</span></Badge>
                                    {e.subject_type ? <span className="text-[13px] text-ink-2">{e.subject_type}</span> : null}
                                    <span className="text-[13px] text-ink-2">{t('core.audit.by')} {e.causer_name ?? 'system'}</span>
                                    <span className="ms-auto text-[12px] text-ink-3">{formatDate(e.created_at, true)}</span>
                                </div>
                                {e.properties && Object.keys(e.properties).length ? (
                                    <details className="mt-1">
                                        <summary className="cursor-pointer text-[12px] text-ink-3">…</summary>
                                        <pre className="ltr-iso mt-1 overflow-x-auto rounded-lg bg-surface-2 p-2 text-[12px]" dir="ltr">{JSON.stringify(e.properties, null, 2)}</pre>
                                    </details>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                )}
                <div className="flex justify-between p-4">
                    <Button variant="ghost" size="sm" disabled={entries.page <= 1} onClick={() => go(entries.page - 1)}>{t('core.common.previous')}</Button>
                    <Button variant="ghost" size="sm" disabled={!entries.has_more} onClick={() => go(entries.page + 1)}>{t('core.common.next')}</Button>
                </div>
            </Card>
        </AppLayout>
    );
}
