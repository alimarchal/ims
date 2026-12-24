import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { Badge, Button, Input, Modal, Select, Skeleton, useDialog, useToast } from '@/components/ui';
import { api, HttpError } from '@/lib/http';
import { useT } from '@/lib/i18n';
import type { CourseResult } from '@/components/certificates/types';

interface Component {
    id: string;
    code: string;
    name: string;
    name_ur: string | null;
    default_max: number;
    obtained: number | null;
    max: number;
    remarks: string | null;
    pass_percent: number | null;
}

interface Sheet {
    item: { id: string; enrollment_id: string; student: string; admission_no: string; course: string; program: string; status: string; locked: boolean };
    components: Component[];
    result: CourseResult | null;
    pass_percent: number;
    bands: { min: number; grade: string }[];
    mode: 'marks' | 'percent' | 'letter' | 'gpa' | 'passfail';
    fail_grade: string;
    attempts: { attempt_no: number; percent: number | null; grade: string | null; passed: boolean; note: string | null; at: string }[];
    can_retake: boolean;
}

interface Row {
    obtained: string;
    max: string;
    remarks: string;
    grade: string;
    pass: '' | 'pass' | 'fail';
}

function gradeFor(percent: number, pass: number, bands: Sheet['bands'], fail = 'F'): string {
    if (percent < pass) return fail;
    return bands.find((b) => percent + 1e-9 >= b.min)?.grade ?? bands[bands.length - 1]?.grade ?? '';
}

/** Marks equivalent (obtained / max) of what the teacher entered in the programme's grading mode; null = empty. */
function equivalent(sheet: Sheet, r: Row): { obtained: number; max: number } | null {
    if (sheet.mode === 'marks') {
        if (r.obtained.trim() === '') return null;
        const ob = Number(r.obtained);
        const mx = Number(r.max);
        return Number.isFinite(ob) && Number.isFinite(mx) && mx > 0 ? { obtained: ob, max: mx } : null;
    }
    if (sheet.mode === 'percent') return r.obtained.trim() === '' || !Number.isFinite(Number(r.obtained)) ? null : { obtained: Number(r.obtained), max: 100 };
    if (sheet.mode === 'passfail') return r.pass === '' ? null : { obtained: r.pass === 'pass' ? sheet.pass_percent : 0, max: 100 };
    if (r.grade === '') return null;
    if (r.grade === sheet.fail_grade) return { obtained: sheet.pass_percent / 2, max: 100 };
    const band = sheet.bands.find((b) => b.grade === r.grade);
    return band ? { obtained: Math.max(band.min, sheet.pass_percent), max: 100 } : null;
}

/** Modal marks sheet of one course run: obtained / max / remarks per component, live percentage and grade. */
export function MarksSheet({ itemId, canEnter, onClose }: { itemId: string | null; canEnter: boolean; onClose: () => void }) {
    const { t, locale } = useT();
    const dialog = useDialog();
    const toast = useToast();
    const [sheet, setSheet] = useState<Sheet | null>(null);
    const [rows, setRows] = useState<Record<string, Row>>({});
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        if (!itemId) {
            setSheet(null);
            return;
        }
        let live = true;
        setSheet(null);
        api.get<Sheet>(`/marks/items/${itemId}`)
            .then((s) => {
                if (!live) return;
                setSheet(s);
                setRows(Object.fromEntries(s.components.map((c) => {
                    const pct = c.obtained === null ? null : (c.obtained / c.max) * 100;
                    return [c.id, {
                        obtained: c.obtained === null ? '' : String(c.obtained), max: String(c.max), remarks: c.remarks ?? '',
                        grade: pct === null ? '' : gradeFor(pct, s.pass_percent, s.bands, s.fail_grade),
                        pass: (pct === null ? '' : pct + 1e-9 >= s.pass_percent ? 'pass' : 'fail') as Row['pass'],
                    }];
                })));
            })
            .catch((e: unknown) => {
                void dialog.error(e);
                onClose();
            });
        return () => {
            live = false;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [itemId]);

    const live = useMemo(() => {
        if (!sheet) return null;
        let o = 0;
        let m = 0;
        let any = false;
        for (const c of sheet.components) {
            const r = rows[c.id];
            if (!r) continue;
            const eq = equivalent(sheet, r);
            if (eq === null) continue;
            const ob = eq.obtained;
            const mx = eq.max;
            if (!Number.isFinite(ob) || !Number.isFinite(mx) || mx <= 0) continue;
            o += ob;
            m += mx;
            any = true;
        }
        if (!any || m <= 0) return null;
        const percent = Math.round((o / m) * 10000) / 100;
        return { obtained: o, max: m, percent, grade: gradeFor(percent, sheet.pass_percent, sheet.bands, sheet.fail_grade), passed: percent >= sheet.pass_percent };
    }, [rows, sheet]);

    const invalid = (c: Component): boolean => {
        const r = rows[c.id];
        if (!r || !sheet || sheet.mode !== 'marks' && sheet.mode !== 'percent' || r.obtained.trim() === '') return false;
        if (sheet.mode === 'percent') return !Number.isFinite(Number(r.obtained)) || Number(r.obtained) < 0 || Number(r.obtained) > 100;
        const ob = Number(r.obtained);
        const mx = Number(r.max);
        return !Number.isFinite(ob) || !Number.isFinite(mx) || ob < 0 || mx <= 0 || ob > mx;
    };

    const total = sheet?.components.some(invalid) ? null : live;     // no result out of wrong marks

    const save = async () => {
        if (!sheet) return;
        setBusy(true);
        try {
            await api.put(`/marks/items/${sheet.item.id}`, {
                marks: sheet.components.map((c) => ({
                    component_id: c.id,
                    obtained: rows[c.id]?.obtained.trim() === '' ? null : Number(rows[c.id]?.obtained),
                    max: Number(rows[c.id]?.max) || c.default_max,
                    remarks: rows[c.id]?.remarks.trim() || null,
                    grade: sheet.mode === 'letter' || sheet.mode === 'gpa' ? rows[c.id]?.grade || null : undefined,
                    pass: sheet.mode === 'passfail' ? rows[c.id]?.pass || null : undefined,
                })),
            });
            toast.success(t('cert.marks.saved'));
            router.reload({ only: ['items'] });
            onClose();
        } catch (e) {
            if (e instanceof HttpError && e.isRule) await dialog.rule({ reason: e.reason ?? '', message: e.message });
            else await dialog.error(e);
        } finally {
            setBusy(false);
        }
    };

    const retake = async () => {
        if (!sheet) return;
        const res = await dialog.confirm({ title: t('cert.marks.retake'), description: t('cert.marks.retakeHint'), confirmLabel: t('cert.marks.retake'), reason: { label: t('cert.marks.remarks'), required: false } });
        if (!res.confirmed) return;
        try {
            await api.post(`/marks/items/${sheet.item.id}/retake`, { note: res.reason || null });
            toast.success(t('cert.marks.retakeDone'));
            router.reload({ only: ['items'] });
            onClose();
        } catch (e) {
            await dialog.error(e);
        }
    };

    const readOnly = !canEnter || sheet?.item.locked === true;

    return (
        <Modal
            open={itemId !== null}
            onClose={onClose}
            size="md"
            title={sheet ? sheet.item.student : t('common.loading')}
            description={sheet ? `${sheet.item.course} · ${sheet.item.admission_no}` : undefined}
            footer={
                <>
                    <Button variant="ghost" onClick={onClose}>{t('common.close')}</Button>
                    {!readOnly ? (
                        <Button variant="primary" loading={busy} disabled={!sheet || sheet.components.some(invalid)} onClick={() => void save()}>
                            {t('common.save')}
                        </Button>
                    ) : null}
                </>
            }
        >
            {!sheet ? (
                <div className="flex flex-col gap-3">
                    <Skeleton className="h-14" />
                    <Skeleton className="h-14" />
                    <Skeleton className="h-14" />
                </div>
            ) : (
                <div className="flex flex-col gap-4">
                    {sheet.item.locked ? (
                        <div className="flex items-start gap-2 rounded-xl bg-warning-soft p-3 text-[13px] text-warning">
                            <Lock className="mt-0.5 size-4 shrink-0" aria-hidden />
                            <span>{t('cert.marks.locked')}</span>
                        </div>
                    ) : null}
                    <ul className="flex flex-col gap-3">
                        {sheet.components.map((c) => {
                            const r = rows[c.id] ?? { obtained: '', max: String(c.default_max), remarks: '', grade: '', pass: '' as Row['pass'] };
                            const bad = invalid(c);
                            return (
                                <li key={c.id} className="rounded-xl bg-surface-2 p-3">
                                    <div className="flex items-center gap-3">
                                        <p className="min-w-0 flex-1 truncate font-medium text-ink">{locale === 'ur' && c.name_ur ? c.name_ur : c.name}</p>
                                        {sheet.mode === 'letter' || sheet.mode === 'gpa' ? (
                                            <Select label={c.name} hideLabel value={r.grade} disabled={readOnly} className="w-32"
                                                options={[{ value: '', label: t('cert.marks.selectGrade') }, ...sheet.bands.map((b) => ({ value: b.grade, label: b.grade })), { value: sheet.fail_grade, label: sheet.fail_grade }]}
                                                onChange={(e) => setRows({ ...rows, [c.id]: { ...r, grade: e.target.value } })} />
                                        ) : sheet.mode === 'passfail' ? (
                                            <Select label={c.name} hideLabel value={r.pass} disabled={readOnly} className="w-32"
                                                options={[{ value: '', label: t('cert.marks.passfail') }, { value: 'pass', label: t('cert.marks.pass') }, { value: 'fail', label: t('cert.marks.fail') }]}
                                                onChange={(e) => setRows({ ...rows, [c.id]: { ...r, pass: e.target.value as Row['pass'] } })} />
                                        ) : (
                                            <div className="flex items-center gap-1.5" dir="ltr">
                                                <Input label={c.name} hideLabel inputMode="decimal" className="w-20 text-center" fieldClassName="w-20" value={r.obtained} disabled={readOnly}
                                                    aria-invalid={bad ? true : undefined} placeholder={sheet.mode === 'percent' ? '%' : '0'}
                                                    onChange={(e) => setRows({ ...rows, [c.id]: { ...r, obtained: e.target.value.replace(/[^0-9.]/g, '') } })} />
                                                {sheet.mode === 'marks' ? (
                                                    <>
                                                        <span className="text-ink-3">/</span>
                                                        <Input label={t('cert.marks.max')} hideLabel inputMode="decimal" className="w-20 text-center" fieldClassName="w-20" value={r.max} disabled={readOnly}
                                                            onChange={(e) => setRows({ ...rows, [c.id]: { ...r, max: e.target.value.replace(/[^0-9.]/g, '') } })} />
                                                    </>
                                                ) : <span className="text-ink-3">%</span>}
                                            </div>
                                        )}
                                    </div>
                                    {!readOnly || r.remarks ? (
                                        <Input
                                            label={t('cert.marks.remarks')}
                                            hideLabel
                                            placeholder={t('cert.marks.remarks')}
                                            className="mt-2 !h-9 text-[14px]"
                                            value={r.remarks}
                                            disabled={readOnly}
                                            maxLength={255}
                                            onChange={(e) => setRows({ ...rows, [c.id]: { ...r, remarks: e.target.value } })}
                                        />
                                    ) : null}
                                </li>
                            );
                        })}
                    </ul>
                    <div className="flex items-center justify-between rounded-xl bg-accent-soft px-4 py-3" aria-live="polite">
                        <div>
                            <p className="text-[12px] text-ink-3">{t('cert.marks.total')}</p>
                            <p className="text-[18px] font-semibold text-ink">
                                {total ? (
                                    <span className="ltr-iso">{total.obtained} / {total.max} ({total.percent}%)</span>
                                ) : (
                                    '-'
                                )}
                            </p>
                        </div>
                        {total ? <Badge tone={total.passed ? 'success' : 'danger'}>{total.grade} · {total.passed ? t('cert.marks.pass') : t('cert.marks.fail')}</Badge> : null}
                    </div>
                    <p className="text-[12px] text-ink-3">{t('cert.marks.passHint', { pct: sheet.pass_percent })}</p>
                    {sheet.result && sheet.result.failed_components?.length ? <p className="text-[12px] text-danger">{t('cert.marks.failedPart')}</p> : null}
                    {sheet.attempts.length > 0 ? (
                        <div className="rounded-xl bg-surface-2 p-3 text-[13px]">
                            <p className="mb-1 font-medium text-ink">{t('cert.marks.attempts')}</p>
                            <ul className="flex flex-col gap-1">
                                {sheet.attempts.map((a) => (
                                    <li key={a.attempt_no} className="flex items-center gap-2"><span className="text-ink-2">{t('cert.marks.attempt', { n: a.attempt_no })}</span>
                                        <span className="ltr-iso">{a.percent ?? '-'}% {a.grade}</span><Badge tone="danger">{t('cert.marks.fail')}</Badge><span className="ltr-iso ms-auto text-ink-3">{a.at}</span></li>
                                ))}
                            </ul>
                        </div>
                    ) : null}
                    {sheet.can_retake && canEnter ? (
                        <div className="flex items-center gap-3 rounded-xl bg-warning-soft p-3 text-[13px] text-warning">
                            <span className="flex-1">{t('cert.marks.retakeHint')}</span>
                            <Button size="sm" variant="tinted" onClick={() => void retake()}>{t('cert.marks.retake')}</Button>
                        </div>
                    ) : null}
                    <a className="text-[13px] text-accent" href={`/marks/result-card/${sheet.item.enrollment_id}`} target="_blank" rel="noreferrer">{t('cert.marks.resultCard')}</a>
                </div>
            )}
        </Modal>
    );
}
