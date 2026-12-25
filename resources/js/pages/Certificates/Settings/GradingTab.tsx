import { useEffect, useState } from 'react';
import { Button, Card, CardHeader, Input, Select, Skeleton, useDialog, useToast } from '@/components/ui';
import { api } from '@/lib/http';
import { useT } from '@/lib/i18n';

type Mode = 'marks' | 'percent' | 'letter' | 'gpa' | 'passfail';
interface Payload {
    mode: Mode;
    pass_percent: number;
    programs: { id: string; name: string; mode: Mode | null }[];
    courses: { id: string; name: string; pass: number | null }[];
    components: { id: string; name: string; pass: number | null }[];
    gpa: Record<string, number>;
}

const MODES: Mode[] = ['marks', 'percent', 'letter', 'gpa', 'passfail'];

/** Grading rules: how marks are entered and shown, pass marks per course / component, GPA points. Saves on its own. */
export default function GradingTab() {
    const { t } = useT();
    const dialog = useDialog();
    const toast = useToast();
    const [d, setD] = useState<Payload | null>(null);
    const [busy, setBusy] = useState(false);
    const modeOptions = MODES.map((m) => ({ value: m, label: t(`cert.grade.mode.${m}` as 'cert.grade.mode.marks') }));

    useEffect(() => {
        api.get<Payload>('/certificates/settings/grading').then(setD).catch((e: unknown) => void dialog.error(e));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    if (!d) return <Skeleton className="h-40" />;

    const save = async () => {
        setBusy(true);
        try {
            const num = (v: number | null) => (v === null || Number.isNaN(v) ? null : v);
            setD(await api.put<Payload>('/certificates/settings/grading', {
                mode: d.mode,
                programs: Object.fromEntries(d.programs.map((p) => [p.id, p.mode])),
                courses: Object.fromEntries(d.courses.map((c) => [c.id, num(c.pass)])),
                components: Object.fromEntries(d.components.map((c) => [c.id, num(c.pass)])),
                gpa: d.gpa,
            }));
            toast.success(t('cert.grade.saved'));
        } catch (e) {
            await dialog.error(e);
        } finally {
            setBusy(false);
        }
    };
    const pct = (v: string): number | null => (v.trim() === '' ? null : Number(v.replace(/[^0-9.]/g, '')));

    return (
        <div className="grid items-start gap-5 xl:grid-cols-2">
            <Card className="flex flex-col gap-4">
                <CardHeader title={t('cert.grade.title')} description={t('cert.grade.hint')} />
                <Select label={t('cert.grade.default')} value={d.mode} options={modeOptions} onChange={(e) => setD({ ...d, mode: e.target.value as Mode })} hint={t(`cert.grade.hint.${d.mode}` as 'cert.grade.hint.marks')} />
                <p className="text-[13px] text-ink-3">{t('cert.grade.passGlobal', { pct: d.pass_percent })}</p>
            </Card>
            <Card className="flex flex-col gap-3">
                <CardHeader title={t('cert.grade.perProgram')} description={t('cert.grade.perProgramHint')} />
                <ul className="grid gap-3 sm:grid-cols-2">
                    {d.programs.map((p, i) => (
                        <li key={p.id}>
                            <Select label={p.name} value={p.mode ?? ''} options={[{ value: '', label: t('cert.print.inherit') }, ...modeOptions]}
                                onChange={(e) => setD({ ...d, programs: d.programs.map((x, j) => (j === i ? { ...x, mode: (e.target.value || null) as Mode | null } : x)) })} />
                        </li>
                    ))}
                </ul>
            </Card>
            <Card className="flex flex-col gap-3">
                <CardHeader title={t('cert.grade.components')} description={t('cert.grade.componentsHint')} />
                <ul className="grid gap-3 sm:grid-cols-3">
                    {d.components.map((c, i) => (
                        <li key={c.id}>
                            <Input label={c.name} inputMode="decimal" placeholder={t('cert.grade.none')} value={c.pass === null ? '' : String(c.pass)}
                                onChange={(e) => setD({ ...d, components: d.components.map((x, j) => (j === i ? { ...x, pass: pct(e.target.value) } : x)) })} />
                        </li>
                    ))}
                </ul>
            </Card>
            <Card className="flex flex-col gap-3">
                <CardHeader title={t('cert.grade.courses')} description={t('cert.grade.coursesHint', { pct: d.pass_percent })} />
                <ul className="-mx-1 grid max-h-96 gap-3 overflow-auto px-1 pb-1 sm:grid-cols-3">
                    {d.courses.map((c, i) => (
                        <li key={c.id}>
                            <Input label={c.name} inputMode="decimal" placeholder={String(d.pass_percent)} value={c.pass === null ? '' : String(c.pass)}
                                onChange={(e) => setD({ ...d, courses: d.courses.map((x, j) => (j === i ? { ...x, pass: pct(e.target.value) } : x)) })} />
                        </li>
                    ))}
                </ul>
            </Card>
            <Card className="flex flex-col gap-3">
                <CardHeader title={t('cert.grade.gpa')} description={t('cert.grade.gpaHint')} />
                <ul className="grid grid-cols-3 gap-3 sm:grid-cols-6">
                    {Object.entries(d.gpa).map(([g, v]) => (
                        <li key={g}><Input label={g} inputMode="decimal" value={String(v)} onChange={(e) => setD({ ...d, gpa: { ...d.gpa, [g]: Number(e.target.value.replace(/[^0-9.]/g, '')) || 0 } })} /></li>
                    ))}
                </ul>
            </Card>
            <div className="flex justify-end xl:col-span-2"><Button type="button" variant="primary" loading={busy} onClick={() => void save()}>{t('common.save')}</Button></div>
        </div>
    );
}
