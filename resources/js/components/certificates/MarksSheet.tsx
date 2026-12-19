import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { Badge, Button, Input, Modal, Skeleton, useDialog, useToast } from '@/components/ui';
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
}

interface Sheet {
    item: { id: string; student: string; admission_no: string; course: string; program: string; status: string; locked: boolean };
    components: Component[];
    result: CourseResult | null;
    pass_percent: number;
    bands: { min: number; grade: string }[];
}

interface Row {
    obtained: string;
    max: string;
    remarks: string;
}

function gradeFor(percent: number, pass: number, bands: Sheet['bands']): string {
    if (percent < pass) return 'F';
    return bands.find((b) => percent + 1e-9 >= b.min)?.grade ?? bands[bands.length - 1]?.grade ?? '';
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
                setRows(Object.fromEntries(s.components.map((c) => [c.id, { obtained: c.obtained === null ? '' : String(c.obtained), max: String(c.max), remarks: c.remarks ?? '' }])));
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
            if (!r || r.obtained.trim() === '') continue;
            const ob = Number(r.obtained);
            const mx = Number(r.max);
            if (!Number.isFinite(ob) || !Number.isFinite(mx) || mx <= 0) continue;
            o += ob;
            m += mx;
            any = true;
        }
        if (!any || m <= 0) return null;
        const percent = Math.round((o / m) * 10000) / 100;
        return { obtained: o, max: m, percent, grade: gradeFor(percent, sheet.pass_percent, sheet.bands), passed: percent >= sheet.pass_percent };
    }, [rows, sheet]);

    const invalid = (c: Component): boolean => {
        const r = rows[c.id];
        if (!r || r.obtained.trim() === '') return false;
        const ob = Number(r.obtained);
        const mx = Number(r.max);
        return !Number.isFinite(ob) || !Number.isFinite(mx) || ob < 0 || mx <= 0 || ob > mx;
    };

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
                            const r = rows[c.id] ?? { obtained: '', max: String(c.default_max), remarks: '' };
                            const bad = invalid(c);
                            return (
                                <li key={c.id} className="rounded-xl bg-surface-2 p-3">
                                    <div className="flex items-center gap-3">
                                        <p className="min-w-0 flex-1 truncate font-medium text-ink">{locale === 'ur' && c.name_ur ? c.name_ur : c.name}</p>
                                        <div className="flex items-center gap-1.5" dir="ltr">
                                            <Input
                                                label={c.name}
                                                hideLabel
                                                inputMode="decimal"
                                                className="w-20 text-center"
                                                fieldClassName="w-20"
                                                value={r.obtained}
                                                disabled={readOnly}
                                                aria-invalid={bad ? true : undefined}
                                                placeholder="0"
                                                onChange={(e) => setRows({ ...rows, [c.id]: { ...r, obtained: e.target.value.replace(/[^0-9.]/g, '') } })}
                                            />
                                            <span className="text-ink-3">/</span>
                                            <Input
                                                label={t('cert.marks.max')}
                                                hideLabel
                                                inputMode="decimal"
                                                className="w-20 text-center"
                                                fieldClassName="w-20"
                                                value={r.max}
                                                disabled={readOnly}
                                                onChange={(e) => setRows({ ...rows, [c.id]: { ...r, max: e.target.value.replace(/[^0-9.]/g, '') } })}
                                            />
                                        </div>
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
                                {live ? (
                                    <span className="ltr-iso">{live.obtained} / {live.max} ({live.percent}%)</span>
                                ) : (
                                    '-'
                                )}
                            </p>
                        </div>
                        {live ? <Badge tone={live.passed ? 'success' : 'danger'}>{live.grade} · {live.passed ? t('cert.marks.pass') : t('cert.marks.fail')}</Badge> : null}
                    </div>
                    <p className="text-[12px] text-ink-3">{t('cert.marks.passHint', { pct: sheet.pass_percent })}</p>
                </div>
            )}
        </Modal>
    );
}
