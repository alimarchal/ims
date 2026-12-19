import { useState } from 'react';
import { ShieldCheck } from 'lucide-react';
import { Badge, Card, EmptyState, Switch, errorMessage, useToast } from '@/components/ui';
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
        <AppLayout title={t('teach.perm.title')} subtitle={t('teach.perm.subtitle')}>
            {rows.length === 0 ? <Card><EmptyState icon={ShieldCheck} title={t('teach.perm.none')} description={t('teach.perm.noneHint')} compact /></Card> : (
                <div className="grid gap-4 md:grid-cols-2">
                    {rows.map((tc) => (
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
            )}
        </AppLayout>
    );
}
