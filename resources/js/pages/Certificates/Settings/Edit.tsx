import { useState, type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { Button, Card, CardHeader, Checkbox, IconButton, Input, SegmentedControl, Select, Switch, Tabs, Textarea } from '@/components/ui';
import { FileDrop, FormActions } from '@/components/form';
import { LivePreview } from '@/components/certificates/LivePreview';
import { LANGUAGES, type Language, type Option } from '@/components/certificates/types';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import GradingTab from './GradingTab';
import PrintTab, { type CatalogItem, type ExtraField, type ProgramPrint } from './PrintTab';

interface Settings {
    require_fee_clearance: boolean;
    require_pass: boolean;
    require_marks: boolean;
    pass_percent: number;
    grade_bands: { min: number; grade: string }[];
    verify_name_display: 'masked' | 'hidden' | 'full';
    verification_base_url: string;
    effective_base_url: string;
    default_template: string;
    default_language: Language;
    default_bw: boolean;
    registration_text: string;
    digest_recipients: string;
    logo_url: string | null;
    company_logo: boolean;
    signers: { name: string; title: string; image_url: string | null }[];
    seal_url: string | null;
    serial_format: string;
    serial_padding: number;
    document_footer: string;
    document_accent: string;
    verify_fields: string[];
    verified_copy: boolean;
    extra_fields: ExtraField[];
    photo_default: boolean;
    photo_shape: 'rect' | 'circle';
    photo_scale: number;
    qr_on: boolean;
    verify_line: boolean;
    security_border: boolean;
    watermark: string;
    result_mode: 'none' | 'grade' | 'table';
    programs: ProgramPrint[];
}

const TABS = ['branding', 'print', 'rules', 'verify', 'grading'] as const;
type Tab = (typeof TABS)[number];

export default function CertificateSettings({ settings: s, templates, extra_catalog }: { settings: Settings; templates: Option[]; extra_catalog: CatalogItem[] }) {
    const { t } = useT();
    const [tab, setTab] = useState<Tab>(() => TABS.find((k) => k === new URLSearchParams(window.location.search).get('tab')) ?? 'branding');
    const form = useForm({
        require_fee_clearance: s.require_fee_clearance,
        require_pass: s.require_pass,
        require_marks: s.require_marks,
        pass_percent: String(s.pass_percent),
        grade_bands: s.grade_bands.map((b) => ({ min: String(b.min), grade: b.grade })),
        verify_name_display: s.verify_name_display,
        verification_base_url: s.verification_base_url,
        default_template: s.default_template,
        default_language: s.default_language,
        default_bw: s.default_bw,
        registration_text: s.registration_text,
        digest_recipients: s.digest_recipients,
        logo: null as File | null,
        remove_logo: false,
        signers: s.signers.map((x) => ({ name: x.name, title: x.title, image: null as File | null, remove_image: false })),
        extra_fields: s.extra_fields,
        photo_default: s.photo_default,
        photo_shape: s.photo_shape,
        photo_scale: s.photo_scale,
        qr_on: s.qr_on,
        verify_line: s.verify_line,
        security_border: s.security_border,
        watermark: s.watermark,
        result_mode: s.result_mode,
        document_footer: s.document_footer,
        document_accent: s.document_accent,
        serial_format: s.serial_format,
        serial_padding: String(s.serial_padding),
        verify_fields: s.verify_fields,
        verified_copy: s.verified_copy,
        program_photo: {} as Record<string, string>,
        program_result_mode: {} as Record<string, string>,
        seal: null as File | null,
        remove_seal: false,
    });
    const [signerCount, setSignerCount] = useState(() => Math.max(1, ...s.signers.map((x, i) => (x.name ? i + 1 : 0))));
    const d = form.data;
    const preview = (
        <aside className="order-first min-w-0 xl:sticky xl:top-20 xl:order-last">
            <LivePreview
                templates={templates}
                initial={d.default_template}
                settings={{
                    extra_fields: d.extra_fields, photo_default: d.photo_default, photo_shape: d.photo_shape, photo_scale: d.photo_scale, qr_on: d.qr_on, verify_line: d.verify_line,
                    security_border: d.security_border, watermark: d.watermark, result_mode: d.result_mode, registration_text: d.registration_text,
                    signers: d.signers.map((x) => ({ name: x.name, title: x.title })),
                }}
            />
        </aside>
    );
    const err = form.errors as Record<string, string | undefined>;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/certificates/settings', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.setData((d) => ({ ...d, logo: null, remove_logo: false, seal: null, remove_seal: false, signers: d.signers.map((x) => ({ ...x, image: null, remove_image: false })) }));
            },
            onError: (errors) => {
                const keys = Object.keys(errors);
                if (keys.some((k) => ['logo', 'registration_text'].includes(k) || k.startsWith('signers'))) setTab('branding');
                else if (keys.some((k) => k.startsWith('extra_fields') || ['watermark', 'seal', 'serial_format', 'serial_padding', 'verify_fields'].includes(k))) setTab('print');
                else if (keys.some((k) => ['verification_base_url', 'verify_name_display', 'digest_recipients'].includes(k))) setTab('verify');
                else setTab('rules');
            },
        });
    };

    const setSigner = (i: number, patch: Partial<(typeof form.data.signers)[number]>) =>
        form.setData('signers', form.data.signers.map((x, j) => (j === i ? { ...x, ...patch } : x)));

    return (
        <AppLayout title={t('cert.set.title')} subtitle={t('cert.set.subtitle')} crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}>
            <form onSubmit={submit} className="flex flex-col gap-5" noValidate>
                <Tabs<Tab>
                    label={t('cert.set.title')}
                    value={tab}
                    onChange={setTab}
                    tabs={[{ key: 'branding', label: t('cert.set.branding') }, { key: 'print', label: t('cert.set.print') }, { key: 'rules', label: t('cert.set.rules') }, { key: 'verify', label: t('cert.set.verify') }, { key: 'grading', label: t('cert.grade.tab') }]}
                />

                {tab === 'branding' ? (
                    <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_26rem]">
                    <div className="flex min-w-0 flex-col gap-5">
                        <Card className="flex flex-col gap-4">
                            <CardHeader title={t('cert.set.logo')} description={s.company_logo ? t('cert.set.logoCompany') : t('cert.set.logoHint')} />
                            {s.logo_url && !form.data.remove_logo ? (
                                <div className="flex items-center gap-4">
                                    <img src={s.logo_url} alt="" className="h-16 w-auto rounded-lg bg-white p-1" />
                                    <Checkbox label={t('cert.set.remove')} checked={form.data.remove_logo} onChange={(e) => form.setData('remove_logo', e.target.checked)} />
                                </div>
                            ) : null}
                            <FileDrop label={t('cert.set.logoUpload')} accept="image/png,image/jpeg,image/webp" maxSizeMb={1} files={form.data.logo ? [form.data.logo] : []} onChange={(f) => form.setData('logo', f[0] ?? null)} error={err.logo} />
                            <Input label={t('cert.set.registration')} hint={t('cert.set.registrationHint')} value={form.data.registration_text} maxLength={200} onChange={(e) => form.setData('registration_text', e.target.value)} error={err.registration_text} />
                        </Card>
                        <Card className="flex flex-col gap-5">
                            <CardHeader title={t('cert.set.signers')} description={t('cert.set.signersHint')} />
                            <div className="flex flex-col gap-4">
                            {form.data.signers.slice(0, signerCount).map((sg, i) => (
                                <div key={i} className="flex min-w-0 flex-col gap-3 rounded-xl bg-surface-2 p-3.5">
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Input label={t('cert.set.signerName', { n: i + 1 })} value={sg.name} maxLength={80} onChange={(e) => setSigner(i, { name: e.target.value })} error={err[`signers.${i}.name`]} />
                                        <Input label={t('cert.set.signerTitle')} value={sg.title} maxLength={80} onChange={(e) => setSigner(i, { title: e.target.value })} error={err[`signers.${i}.title`]} />
                                    </div>
                                    {s.signers[i]?.image_url && !sg.remove_image ? (
                                        <div className="flex items-center gap-4">
                                            <img src={s.signers[i].image_url ?? ''} alt="" className="h-12 w-auto rounded-md bg-white p-1" />
                                            <Checkbox label={t('cert.set.remove')} checked={sg.remove_image} onChange={(e) => setSigner(i, { remove_image: e.target.checked })} />
                                        </div>
                                    ) : null}
                                    <FileDrop label={t('cert.set.signature')} accept="image/png,image/jpeg,image/webp" maxSizeMb={1} files={sg.image ? [sg.image] : []} onChange={(f) => setSigner(i, { image: f[0] ?? null })} error={err[`signers.${i}.image`]} />
                                </div>
                            ))}
                            </div>
                            {signerCount < 3 ? <div><Button type="button" size="sm" variant="tinted" icon={<Plus className="size-4" aria-hidden />} onClick={() => setSignerCount(signerCount + 1)}>{t('cert.set.addSigner')}</Button></div> : null}
                        </Card>
                    </div>
                    {preview}
                    </div>
                ) : null}

                {tab === 'print' ? (
                    <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_26rem]">
                    <PrintTab
                        data={form.data}
                        setData={(k, v) => form.setData(k as never, v as never)}
                        errors={err}
                        catalog={extra_catalog}
                        templates={templates}
                        programs={s.programs}
                        sealUrl={s.seal_url}
                    />
                    {preview}
                    </div>
                ) : null}

                {tab === 'rules' ? (
                    <div className="grid items-start gap-5 xl:grid-cols-2">
                        <Card className="flex flex-col gap-4">
                            <CardHeader title={t('cert.set.eligibility')} description={t('cert.set.eligibilityHint')} />
                            <Switch checked={form.data.require_fee_clearance} onChange={(v) => form.setData('require_fee_clearance', v)} label={t('cert.set.feeClearance')} description={t('cert.set.feeClearanceHint')} />
                            <Switch checked={form.data.require_pass} onChange={(v) => form.setData('require_pass', v)} label={t('cert.set.requirePass')} description={t('cert.set.requirePassHint')} />
                            <Switch checked={form.data.require_marks} onChange={(v) => form.setData('require_marks', v)} label={t('cert.set.requireMarks')} description={t('cert.set.requireMarksHint')} />
                        </Card>
                        <Card className="flex flex-col gap-4">
                            <CardHeader title={t('cert.set.grading')} description={t('cert.set.gradingHint')} />
                            <Input label={t('cert.set.passMark')} inputMode="decimal" dir="ltr" fieldClassName="max-w-40" trailing="%" value={form.data.pass_percent} onChange={(e) => form.setData('pass_percent', e.target.value.replace(/[^0-9.]/g, ''))} error={err.pass_percent} />
                            <div className="flex flex-col gap-2">
                                <p className="text-[13px] font-medium text-ink-2">{t('cert.set.bands')}</p>
                                {form.data.grade_bands.map((b, i) => (
                                    <div key={i} className="flex items-end gap-2">
                                        <Input hideLabel={i > 0} label={t('cert.set.bandMin')} dir="ltr" inputMode="decimal" fieldClassName="w-28" value={b.min} onChange={(e) => form.setData('grade_bands', form.data.grade_bands.map((x, j) => (j === i ? { ...x, min: e.target.value.replace(/[^0-9.]/g, '') } : x)))} error={err[`grade_bands.${i}.min`]} />
                                        <Input hideLabel={i > 0} label={t('cert.set.bandGrade')} fieldClassName="w-32" maxLength={10} value={b.grade} onChange={(e) => form.setData('grade_bands', form.data.grade_bands.map((x, j) => (j === i ? { ...x, grade: e.target.value } : x)))} error={err[`grade_bands.${i}.grade`]} />
                                        <IconButton label={t('common.remove')} variant="ghost" disabled={form.data.grade_bands.length <= 1} onClick={() => form.setData('grade_bands', form.data.grade_bands.filter((_, j) => j !== i))} icon={<Trash2 className="size-4" aria-hidden />} />
                                    </div>
                                ))}
                                <div><Button type="button" size="sm" variant="tinted" icon={<Plus className="size-4" aria-hidden />} disabled={form.data.grade_bands.length >= 10} onClick={() => form.setData('grade_bands', [...form.data.grade_bands, { min: '', grade: '' }])}>{t('cert.set.addBand')}</Button></div>
                            </div>
                        </Card>
                    </div>
                ) : null}

                {tab === 'verify' ? (
                    <div className="grid items-start gap-5 lg:grid-cols-2 2xl:grid-cols-3">
                        <Card className="flex flex-col gap-4">
                            <CardHeader title={t('cert.set.verification')} description={t('cert.set.verificationHint')} />
                            <Input label={t('cert.set.baseUrl')} dir="ltr" placeholder={s.effective_base_url} hint={t('cert.set.baseUrlHint', { url: s.effective_base_url })} value={form.data.verification_base_url} onChange={(e) => form.setData('verification_base_url', e.target.value)} error={err.verification_base_url} />
                            <div className="flex flex-col gap-2">
                                <p className="text-[13px] font-medium text-ink-2">{t('cert.set.nameDisplay')}</p>
                                <SegmentedControl<Settings['verify_name_display']> label={t('cert.set.nameDisplay')} value={form.data.verify_name_display} onChange={(v) => form.setData('verify_name_display', v)} options={[{ value: 'masked', label: t('cert.set.nameMasked') }, { value: 'hidden', label: t('cert.set.nameHidden') }, { value: 'full', label: t('cert.set.nameFull') }]} />
                                <p className="text-[12px] text-ink-3">{t('cert.set.nameHint')}</p>
                            </div>
                        </Card>
                        <Card className="flex flex-col gap-4">
                            <CardHeader title={t('cert.set.defaults')} />
                            <Select label={t('cert.issue.design')} value={form.data.default_template} options={templates} onChange={(e) => form.setData('default_template', e.target.value)} error={err.default_template} />
                            <SegmentedControl<Language> label={t('cert.issue.language')} value={form.data.default_language} onChange={(v) => form.setData('default_language', v)} options={LANGUAGES.map((l) => ({ value: l, label: t(`cert.lang.${l}` as 'cert.lang.en') }))} />
                            <Switch checked={form.data.default_bw} onChange={(v) => form.setData('default_bw', v)} label={t('cert.issue.bw')} />
                        </Card>
                        <Card className="flex flex-col gap-3">
                            <CardHeader title={t('cert.set.digest')} description={t('cert.set.digestHint')} />
                            <Textarea label={t('cert.set.recipients')} rows={3} dir="ltr" placeholder="name@example.com" value={form.data.digest_recipients} onChange={(e) => form.setData('digest_recipients', e.target.value)} error={err.digest_recipients} />
                        </Card>
                    </div>
                ) : null}

                {tab === 'grading' ? <GradingTab /> : null}

                {tab === 'grading' ? null : (
                    <FormActions>
                        <Button type="submit" variant="primary" loading={form.processing}>{t('common.save')}</Button>
                    </FormActions>
                )}
            </form>
        </AppLayout>
    );
}
