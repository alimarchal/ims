import { ArrowDown, ArrowUp, ChevronDown, Plus, RotateCcw, Trash2 } from 'lucide-react';
import { Button, Card, CardHeader, Checkbox, IconButton, Input, SegmentedControl, Select, Switch } from '@/components/ui';
import { FileDrop } from '@/components/form';
import { type Language, type Option } from '@/components/certificates/types';
import { useT } from '@/lib/i18n';

export interface ExtraField {
    source: string;
    label_en: string;
    label_ur: string;
    text: string;
    show: boolean;
    templates: string[];
}
export interface ProgramPrint {
    id: string;
    name: string;
    photo: 'inherit' | 'on' | 'off';
    result_mode: 'inherit' | 'none' | 'grade' | 'table';
}
export interface PrintData {
    extra_fields: ExtraField[];
    photo_default: boolean;
    photo_shape: 'rect' | 'circle';
    photo_scale: number;
    qr_on: boolean;
    verify_line: boolean;
    security_border: boolean;
    watermark: string;
    result_mode: 'none' | 'grade' | 'table';
    serial_format: string;
    serial_padding: string;
    verify_fields: string[];
    verified_copy: boolean;
    program_photo: Record<string, string>;
    program_result_mode: Record<string, string>;
    seal: File | null;
    remove_seal: boolean;
    default_template: string;
    default_language: Language;
    default_bw: boolean;
    document_footer: string;
    document_accent: string;
}
export interface CatalogItem {
    source: string;
    label_en: string;
    label_ur: string;
}
type Result = PrintData['result_mode'];

const PUBLIC_FIELDS = ['program', 'issue_date', 'branch', 'serial', 'grade', 'institute'] as const;

/** The standard look of the certificate (same values as CertificateSettings on the server). */
const PRINT_DEFAULTS = {
    photo_default: false, photo_shape: 'rect', photo_scale: 1, result_mode: 'grade', qr_on: true, verify_line: true, security_border: true, watermark: '',
} as const satisfies Partial<PrintData>;

/** The next number in the chosen pattern, for example DEMO-26-000042. */
function exampleSerial(format: string, digits: number): string {
    const y = String(new Date().getFullYear());
    return (format.includes('{n}') ? format : '{prefix}{n}').replace('{prefix}', `ABC-${y.slice(2)}-`).replace('{yyyy}', y).replace('{yy}', y.slice(2)).replace('{n}', '42'.padStart(Math.min(9, Math.max(3, digits || 6)), '0'));
}

interface Props {
    data: PrintData;
    setData: <K extends keyof PrintData>(key: K, value: PrintData[K]) => void;
    errors: Record<string, string | undefined>;
    catalog: CatalogItem[];
    templates: Option[];
    programs: ProgramPrint[];
    sealUrl: string | null;
}

/** "Fields and print" tab: extra fields, photo, results, verification line, security options, numbering. */
export default function PrintTab({ data, setData, errors, catalog, templates, programs, sealUrl }: Props) {
    const { t, locale } = useT();
    const name = (c?: CatalogItem) => (locale === 'ur' ? c?.label_ur : c?.label_en) ?? '';
    const own = programs.filter((p) => (data.program_photo[p.id] ?? p.photo) !== 'inherit' || (data.program_result_mode[p.id] ?? p.result_mode) !== 'inherit').length;
    const reset = () => (Object.keys(PRINT_DEFAULTS) as (keyof typeof PRINT_DEFAULTS)[]).forEach((k) => setData(k, PRINT_DEFAULTS[k]));
    const example = exampleSerial(data.serial_format, Number(data.serial_padding));
    const set = (i: number, patch: Partial<ExtraField>) => setData('extra_fields', data.extra_fields.map((f, j) => (j === i ? { ...f, ...patch } : f)));
    const move = (i: number, d: -1 | 1) => {
        const a = [...data.extra_fields];
        const j = i + d;
        if (j < 0 || j >= a.length) return;
        const x = a[i];
        const y = a[j];
        if (!x || !y) return;
        a[i] = y;
        a[j] = x;
        setData('extra_fields', a);
    };
    const add = (source: string) => {
        const c = catalog.find((x) => x.source === source);
        if (!c || data.extra_fields.length >= 8) return;
        setData('extra_fields', [...data.extra_fields, { source, label_en: c.label_en, label_ur: c.label_ur, text: '', show: true, templates: [] }]);
    };
    const toggleScope = (i: number, key: string) => {
        const cur = data.extra_fields[i]?.templates ?? [];
        set(i, { templates: cur.includes(key) ? cur.filter((k) => k !== key) : [...cur, key] });
    };
    const resultOptions: { value: Result; label: string }[] = [
        { value: 'none', label: t('cert.print.resNone') },
        { value: 'grade', label: t('cert.print.resGrade') },
        { value: 'table', label: t('cert.print.resTable') },
    ];

    return (
            <div className="flex min-w-0 flex-col gap-5">
                <Card className="flex flex-col gap-3">
                    <CardHeader title={t('cert.print.extras')} description={t('cert.print.extrasHint')} />
                    {data.extra_fields.length === 0 ? <p className="text-[13px] text-ink-3">{t('cert.print.extrasNone')}</p> : null}
                    {data.extra_fields.map((f, i) => (
                        <div key={i} className="flex flex-col gap-3 rounded-xl bg-surface-2 p-3.5">
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-[13px] font-semibold text-ink">{name(catalog.find((c) => c.source === f.source))}</p>
                                <div className="flex items-center gap-1">
                                    <Switch checked={f.show} onChange={(v) => set(i, { show: v })} label={t('cert.print.show')} />
                                    <IconButton label={t('cert.print.up')} variant="ghost" disabled={i === 0} onClick={() => move(i, -1)} icon={<ArrowUp className="size-4" aria-hidden />} />
                                    <IconButton label={t('cert.print.down')} variant="ghost" disabled={i === data.extra_fields.length - 1} onClick={() => move(i, 1)} icon={<ArrowDown className="size-4" aria-hidden />} />
                                    <IconButton label={t('common.remove')} variant="ghost" onClick={() => setData('extra_fields', data.extra_fields.filter((_, j) => j !== i))} icon={<Trash2 className="size-4" aria-hidden />} />
                                </div>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Input label={t('cert.print.labelEn')} maxLength={40} value={f.label_en} onChange={(e) => set(i, { label_en: e.target.value })} error={errors[`extra_fields.${i}.label_en`]} />
                                <Input label={t('cert.print.labelUr')} dir="rtl" maxLength={40} value={f.label_ur} onChange={(e) => set(i, { label_ur: e.target.value })} error={errors[`extra_fields.${i}.label_ur`]} />
                            </div>
                            {f.source === 'custom' ? <Input label={t('cert.print.text')} maxLength={120} value={f.text} onChange={(e) => set(i, { text: e.target.value })} error={errors[`extra_fields.${i}.text`]} /> : null}
                            <details className="text-[13px]">
                                <summary className="cursor-pointer text-ink-2">{f.templates.length ? t('cert.print.scopeSome', { n: f.templates.length }) : t('cert.print.scopeAll')}</summary>
                                <div className="mt-2 grid gap-1 sm:grid-cols-2">
                                    {templates.map((x) => <Checkbox key={x.value} label={x.label} checked={f.templates.includes(x.value)} onChange={() => toggleScope(i, x.value)} />)}
                                </div>
                                <p className="mt-1 text-[12px] text-ink-3">{t('cert.print.scopeHint')}</p>
                            </details>
                        </div>
                    ))}
                    {data.extra_fields.length < 8 ? (
                        <div className="flex flex-wrap items-end gap-2">
                            <Select label={t('cert.print.addField')} value="" options={[{ value: '', label: t('cert.print.pick') }, ...catalog.map((c) => ({ value: c.source, label: name(c) }))]} onChange={(e) => e.target.value && add(e.target.value)} />
                            <Button type="button" size="sm" variant="tinted" icon={<Plus className="size-4" aria-hidden />} onClick={() => add('custom')}>{t('cert.print.addCustom')}</Button>
                        </div>
                    ) : null}
                </Card>

                <Card className="flex flex-col gap-4">
                    <CardHeader title={t('cert.print.photo')} description={t('cert.print.photoHint')} />
                    <Switch checked={data.photo_default} onChange={(v) => setData('photo_default', v)} label={t('cert.print.photoDefault')} description={t('cert.print.photoDefaultHint')} />
                    <div className="grid gap-4 sm:grid-cols-2">
                    <div className="flex flex-col gap-1.5"><p className="text-[13px] font-medium text-ink-2">{t('cert.print.shape')}</p>
                    <SegmentedControl<'rect' | 'circle'> label={t('cert.print.shape')} value={data.photo_shape} onChange={(v) => setData('photo_shape', v)} options={[{ value: 'rect', label: t('cert.print.rect') }, { value: 'circle', label: t('cert.print.circle') }]} /></div>
                    <div className="flex flex-col gap-1.5"><p className="text-[13px] font-medium text-ink-2">{t('cert.print.size')}</p>
                    <SegmentedControl<string> label={t('cert.print.size')} value={String(data.photo_scale)} onChange={(v) => setData('photo_scale', Number(v))} options={[{ value: '0.85', label: t('cert.print.small') }, { value: '1', label: t('cert.print.medium') }, { value: '1.2', label: t('cert.print.large') }]} /></div>
                    </div>
                </Card>

                <Card className="flex flex-col gap-4">
                    <CardHeader title={t('cert.print.results')} description={t('cert.print.resultsHint')} />
                    <SegmentedControl<Result> label={t('cert.print.results')} value={data.result_mode} onChange={(v) => setData('result_mode', v)} options={resultOptions} />
                    {programs.length ? (
                        <details className="group">
                            <summary className="flex min-h-11 cursor-pointer items-center gap-2 text-[14px] font-medium text-ink">
                                <ChevronDown className="size-4 text-ink-3 transition-transform group-open:rotate-180" aria-hidden />
                                {t('cert.print.perProgram')}
                                <span className="text-[13px] font-normal text-ink-3">{own ? t('cert.print.perProgramSome', { n: own }) : t('cert.print.perProgramNone')}</span>
                            </summary>
                            <div className="mt-2 hidden grid-cols-[1fr_9rem_10rem] gap-3 pb-1 text-[12px] text-ink-3 sm:grid"><span /><span>{t('cert.print.photo')}</span><span>{t('cert.print.results')}</span></div>
                            <ul className="divide-y divide-line">
                                {programs.map((p) => (
                                    <li key={p.id} className="grid grid-cols-2 items-center gap-x-3 gap-y-2 py-2 sm:grid-cols-[1fr_9rem_10rem]">
                                        <p className="col-span-2 min-w-0 text-[14px] text-ink sm:col-span-1">{p.name}</p>
                                        <Select hideLabel label={`${t('cert.print.photo')}: ${p.name}`} value={data.program_photo[p.id] ?? p.photo} options={[{ value: 'inherit', label: t('cert.print.inherit') }, { value: 'on', label: t('cert.print.on') }, { value: 'off', label: t('cert.print.off') }]} onChange={(e) => setData('program_photo', { ...data.program_photo, [p.id]: e.target.value })} />
                                        <Select hideLabel label={`${t('cert.print.results')}: ${p.name}`} value={data.program_result_mode[p.id] ?? p.result_mode} options={[{ value: 'inherit', label: t('cert.print.inherit') }, ...resultOptions]} onChange={(e) => setData('program_result_mode', { ...data.program_result_mode, [p.id]: e.target.value })} />
                                    </li>
                                ))}
                            </ul>
                        </details>
                    ) : null}
                </Card>

                <Card className="flex flex-col gap-4">
                    <CardHeader title={t('cert.print.security')} description={t('cert.print.securityHint')} />
                    <Switch checked={data.qr_on} onChange={(v) => setData('qr_on', v)} label={t('cert.print.qr')} />
                    <Switch checked={data.verify_line} onChange={(v) => setData('verify_line', v)} label={t('cert.print.verifyLine')} description={t('cert.print.verifyLineHint')} />
                    <Switch checked={data.security_border} onChange={(v) => setData('security_border', v)} label={t('cert.print.border')} description={t('cert.print.borderHint')} />
                    <Input label={t('cert.print.watermark')} hint={t('cert.print.watermarkHint')} maxLength={40} value={data.watermark} onChange={(e) => setData('watermark', e.target.value)} error={errors.watermark} />
                    {sealUrl && !data.remove_seal ? (
                        <div className="flex items-center gap-4">
                            <img src={sealUrl} alt="" className="h-16 w-auto rounded-lg bg-white p-1" />
                            <Checkbox label={t('cert.set.remove')} checked={data.remove_seal} onChange={(e) => setData('remove_seal', e.target.checked)} />
                        </div>
                    ) : null}
                    <FileDrop label={t('cert.print.seal')} accept="image/png,image/jpeg,image/webp" maxSizeMb={1} files={data.seal ? [data.seal] : []} onChange={(f) => setData('seal', f[0] ?? null)} error={errors.seal} />
                </Card>

                <Card className="flex flex-col gap-4">
                    <CardHeader title={t('cert.print.serial')} description={t('cert.print.serialAbout')} />
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Input label={t('cert.print.serialFormat')} dir="ltr"  value={data.serial_format} onChange={(e) => setData('serial_format', e.target.value)} error={errors.serial_format} />
                        <Input label={t('cert.print.serialPad')} dir="ltr" inputMode="numeric" fieldClassName="max-w-32" value={data.serial_padding} onChange={(e) => setData('serial_padding', e.target.value.replace(/\D/g, ''))} error={errors.serial_padding} />
                    </div>
                    <p className="text-[13px] text-ink-2">{t('cert.print.serialExample')} <span dir="ltr" className="font-semibold tabular-nums text-ink">{example}</span></p>
                </Card>

                <Card className="flex flex-col gap-4">
                    <CardHeader title={t('doc.title')} description={t('doc.hint')} />
                    <Input label={t('cert.print.docFooter')} maxLength={160} value={data.document_footer} onChange={(e) => setData('document_footer', e.target.value)} error={errors.document_footer} />
                    <div className="flex items-end gap-2">
                        <input type="color" aria-label={t('cert.print.docAccent')} value={/^#[0-9a-f]{6}$/i.test(data.document_accent) ? data.document_accent : '#1f3a5f'} onChange={(e) => setData('document_accent', e.target.value)} className="h-11 w-14 shrink-0 cursor-pointer rounded-lg border border-line bg-surface p-1" />
                        <Input label={t('cert.print.docAccent')} dir="ltr" placeholder="#1f3a5f" maxLength={7} fieldClassName="flex-1" value={data.document_accent} onChange={(e) => setData('document_accent', e.target.value)} error={errors.document_accent} />
                    </div>
                </Card>

                <Card className="flex flex-col gap-4">
                    <CardHeader title={t('cert.print.public')} description={t('cert.print.publicHint')} />
                    <div className="grid gap-1 sm:grid-cols-2">
                        {PUBLIC_FIELDS.map((k) => (
                            <Checkbox key={k} label={t(`cert.print.pf.${k}` as 'cert.print.pf.program')} checked={data.verify_fields.includes(k)} onChange={(e) => setData('verify_fields', e.target.checked ? [...data.verify_fields, k] : data.verify_fields.filter((x) => x !== k))} />
                        ))}
                    </div>
                    <Switch checked={data.verified_copy} onChange={(v) => setData('verified_copy', v)} label={t('cert.print.copy')} description={t('cert.print.copyHint')} />
                </Card>
                <div><Button type="button" variant="ghost" icon={<RotateCcw className="size-4" aria-hidden />} onClick={reset} data-testid="cert-print-reset">{t('cert.print.reset')}</Button><p className="ps-4 text-[12px] text-ink-3">{t('cert.print.resetHint')}</p></div>
            </div>
    );
}
