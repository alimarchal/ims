import { useMemo, useState } from 'react';
import { Search, ShieldCheck } from 'lucide-react';
import { Badge, Button, Card, EmptyState, Input, SegmentedControl, Switch, errorMessage, useToast } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { api } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';

interface Teacher {
    uuid: string;
    name: string;
    email: string | null;
    is_active: boolean;
    values: Record<string, boolean>;
    defaults: Record<string, boolean>;
}

interface Props {
    switches: string[];
    teachers: Teacher[];
}

const key = (p: string) => `teach.perm.${p.replace('.', '_')}` as MessageKey;

/** Admin: per-teacher switches (enter marks, mark attendance, see contacts, see fee status). Saved as user overrides. */
export default function TeachingPermissions({ switches, teachers }: Props) {
    const { t } = useT();
    const toast = useToast();
    const [rows, setRows] = useState(teachers);
    const [busy, setBusy] = useState<string | null>(null);
    const [q, setQ] = useState('');
    const [show, setShow] = useState<'active' | 'changed' | 'all'>('active');
    const shown = useMemo(() => {
        const needle = q.trim().toLowerCase();
        return rows.filter((r) => (needle === '' || `${r.name} ${r.email ?? ''}`.toLowerCase().includes(needle))
            && (show === 'all' || (show === 'active' ? r.is_active : switches.some((s) => r.values[s] !== r.defaults[s]))));
    }, [rows, q, show, switches]);

    const toggle = async (tc: Teacher, perm: string, on: boolean) => {
        if (busy) return;
        setBusy(tc.uuid);
        const values = { ...tc.values, [perm]: on };
        try {
            const res = await api.put<{ values: Record<string, boolean> }>(`/teaching/permissions/${tc.uuid}`, { values });
            setRows((rs) => rs.map((r) => (r.uuid === tc.uuid ? { ...r, values: res.values } : r)));
            toast.success(t('teach.perm.saved', { name: tc.name }));
        } catch (e) {
            toast.error(errorMessage(e));
        } finally {
            setBusy(null);
        }
    };

    return (
        <AppLayout title={t('teach.perm.title')} subtitle={t('teach.perm.subtitle')} crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}>
            {rows.length === 0 ? <Card><EmptyState icon={ShieldCheck} title={t('teach.perm.none')} description={t('teach.perm.noneHint')} compact /></Card> : (
                <>
                <Card className="mb-4 flex flex-wrap items-center gap-2 !p-4">
                    <Input label={t('core.common.search')} hideLabel type="search" placeholder={t('core.common.search')} fieldClassName="min-w-52 flex-1 sm:max-w-md" leading={<Search className="size-4" aria-hidden />} value={q} onChange={(e) => setQ(e.target.value)} />
                    <SegmentedControl<'active' | 'changed' | 'all'> label={t('core.common.status')} value={show} onChange={setShow} className="max-sm:w-full"
                        options={[{ value: 'active', label: t('core.common.active') }, { value: 'changed', label: t('admin.teachers.changed') }, { value: 'all', label: t('admin.all') }]} />
                    <span className="ms-auto text-[13px] text-ink-3 tabular-nums">{t('admin.teachers.count', { n: shown.length })}</span>
                </Card>
                {shown.length === 0 ? <Card><EmptyState icon={Search} title={t('list.emptyFiltered')} action={<Button onClick={() => { setQ(''); setShow('all'); }}>{t('filters.clearAll')}</Button>} compact /></Card> : null}
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {shown.map((tc) => (
                        <Card key={tc.uuid} data-testid="teacher-perm">
                            <div className="mb-3 flex items-center gap-2">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate font-semibold text-ink">{tc.name}</p>
                                    <p className="ltr-iso truncate text-[12px] text-ink-3">{tc.email}</p>
                                </div>
                                {!tc.is_active ? <Badge tone="danger">{t('teach.perm.inactive')}</Badge> : null}
                            </div>
                            <div className="flex flex-col gap-3">
                                {switches.map((p) => (
                                    <Switch key={p} checked={!!tc.values[p]} disabled={busy === tc.uuid} onChange={(v) => void toggle(tc, p, v)}
                                        label={t(key(p))}
                                        description={tc.values[p] !== tc.defaults[p] ? t('teach.perm.changed') : t('teach.perm.default')} />
                                ))}
                            </div>
                        </Card>
                    ))}
                </div>
                </>
            )}
        </AppLayout>
    );
}
