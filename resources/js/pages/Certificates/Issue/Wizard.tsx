import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Eye, Printer } from 'lucide-react';
import { Badge, Button, Card, Input, Modal, SegmentedControl, Select, Switch, Wizard, useDialog, type WizardStep } from '@/components/ui';
import { PdfPreview } from '@/components/print';
import { Reasons } from '@/components/certificates/Reasons';
import { TemplatePicker } from '@/components/certificates/TemplatePicker';
import { LANGUAGES, type Language, type Reason, type TemplateInfo } from '@/components/certificates/types';
import AppLayout from '@/layouts/AppLayout';
import { api, buildUrl } from '@/lib/http';
import { useT } from '@/lib/i18n';

interface Student {
    id: string;
    student: string;
    admission_no: string;
    program: string;
    ready: boolean;
    reasons: Reason[];
    percent: number | null;
    grade: string | null;
    courses: number;
}

interface Props {
    students: Student[];
    templates: TemplateInfo[];
    defaults: { template: string; language: Language; bw: boolean };
    signers: { name: string; title: string }[];
    verify_base: string;
    can_settings: boolean;
}

interface IssueResult {
    results: { enrollment_id: string; ok: boolean; serial?: string; issue_id?: string; message?: string }[];
    issued: number;
    failed: number;
}

export default function IssueWizard({ students, templates, defaults, signers, verify_base, can_settings }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const ready = students.filter((s) => s.ready);
    const [template, setTemplate] = useState(defaults.template);
    const [language, setLanguage] = useState<Language>(defaults.language);
    const [bw, setBw] = useState(defaults.bw);
    const [photo, setPhoto] = useState<'' | '1' | '0'>('');
    const [resultMode, setResultMode] = useState<'' | 'none' | 'grade' | 'table'>('');
    const [remarks, setRemarks] = useState('');
    const extra = { photo: photo === '' ? undefined : photo, result_mode: resultMode || undefined, remarks: remarks.trim() || undefined };
    const [busy, setBusy] = useState(false);
    const [preview, setPreview] = useState<string | null>(null);
    const [done, setDone] = useState<IssueResult | null>(null);

    const previewUrl = (enrollment: string) => buildUrl('/certificates/issue/preview', { enrollment, template, language, bw: bw ? 1 : 0, ...extra });
    const nameOf = (id: string) => students.find((s) => s.id === id)?.student ?? '';

    const finish = async () => {
        setBusy(true);
        try {
            setDone(await api.post<IssueResult>('/certificates/issue', { enrollments: ready.map((s) => s.id), template, language, bw, ...extra }));
        } catch (e) {
            await dialog.error(e);
        } finally {
            setBusy(false);
        }
    };

    const steps: WizardStep[] = [
        {
            key: 'students',
            title: t('cert.issue.step.students'),
            validate: () => {
                if (ready.length === 0) {
                    void dialog.alert({ title: t('cert.elig.noneReady'), message: t('cert.elig.noneReadyHint'), tone: 'warning' });
                    return false;
                }
                return true;
            },
            render: () => (
                <Card flush>
                    <ul className="grid divide-y divide-line 2xl:grid-cols-2 2xl:[&>li]:border-b 2xl:[&>li]:border-line">
                        {students.map((s) => (
                            <li key={s.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate font-medium text-ink">{s.student}</p>
                                    <p className="truncate text-[12px] text-ink-3"><span className="ltr-iso">{s.admission_no}</span> · {s.program}</p>
                                </div>
                                {s.percent !== null ? <span className="ltr-iso text-[13px] text-ink-2">{s.percent}% <Badge>{s.grade}</Badge></span> : null}
                                <Reasons ready={s.ready} reasons={s.reasons} />
                            </li>
                        ))}
                        {students.length === 0 ? <li className="col-span-full px-4 py-6 text-center text-ink-3">{t('cert.issue.noStudents')}</li> : null}
                    </ul>
                </Card>
            ),
        },
        {
            key: 'design',
            title: t('cert.issue.step.design'),
            render: () => (
                <div className="flex flex-col gap-3">
                    <p className="text-[14px] text-ink-3">{t('cert.issue.designHint')}</p>
                    <TemplatePicker templates={templates} value={template} onChange={setTemplate} defaultKey={defaults.template} />
                </div>
            ),
        },
        {
            key: 'options',
            title: t('cert.issue.step.options'),
            render: () => (
                <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <Card className="flex flex-col gap-5">
                    <div className="flex flex-col gap-2">
                        <p className="text-[13px] font-medium text-ink-2">{t('cert.issue.language')}</p>
                        <SegmentedControl<Language>
                            label={t('cert.issue.language')}
                            value={language}
                            onChange={setLanguage}
                            options={LANGUAGES.map((l) => ({ value: l, label: t(`cert.lang.${l}` as 'cert.lang.en') }))}
                        />
                    </div>
                    <Switch checked={bw} onChange={setBw} label={t('cert.issue.bw')} description={t('cert.issue.bwHint')} />
                    <div className="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3">
                        <Select label={t('cert.print.photo')} value={photo} options={[{ value: '', label: t('cert.print.inherit') }, { value: '1', label: t('cert.print.on') }, { value: '0', label: t('cert.print.off') }]} onChange={(e) => setPhoto(e.target.value as typeof photo)} />
                        <Select label={t('cert.print.results')} value={resultMode} options={[{ value: '', label: t('cert.print.inherit') }, { value: 'none', label: t('cert.print.resNone') }, { value: 'grade', label: t('cert.print.resGrade') }, { value: 'table', label: t('cert.print.resTable') }]} onChange={(e) => setResultMode(e.target.value as typeof resultMode)} />
                    </div>
                    <Input label={t('cert.issue.remarks')} hint={t('cert.issue.remarksHint')} maxLength={120} value={remarks} onChange={(e) => setRemarks(e.target.value)} />
                </Card>
                <Card className="text-[13px] text-ink-2">
                        <p className="font-medium text-ink">{t('cert.issue.signers')}</p>
                        {signers.length === 0 ? (
                            <p className="mt-1 text-ink-3">{t('cert.issue.noSigners')}</p>
                        ) : (
                            <ul className="mt-1 list-inside list-disc">{signers.map((s) => <li key={s.name}>{s.name}{s.title ? `, ${s.title}` : ''}</li>)}</ul>
                        )}
                        {can_settings ? <Link href="/certificates/settings" className="mt-2 inline-block text-accent">{t('cert.issue.editSigners')}</Link> : null}
                        <p className="mt-2 text-ink-3">{t('cert.issue.verifyAt')} <span className="ltr-iso">{verify_base}/c/…</span></p>
                </Card>
                </div>
            ),
        },
        {
            key: 'confirm',
            title: t('cert.issue.step.confirm'),
            render: () => (
                <Card className="flex flex-col gap-4">
                    <p className="text-[15px] text-ink">{t('cert.issue.summary', { n: ready.length, design: templates.find((x) => x.key === template)?.name ?? template, lang: t(`cert.lang.${language}` as 'cert.lang.en') })}</p>
                    <ul className="grid gap-x-8 gap-y-1.5 lg:grid-cols-2 2xl:grid-cols-3">
                        {ready.slice(0, 8).map((s) => (
                            <li key={s.id} className="flex items-center gap-2 text-[14px]">
                                <span className="min-w-0 flex-1 truncate">{s.student}</span>
                                <Button size="sm" variant="tinted" icon={<Eye className="size-4" aria-hidden />} onClick={() => setPreview(s.id)}>{t('cert.issue.preview')}</Button>
                            </li>
                        ))}
                        {ready.length > 8 ? <li className="col-span-full text-[12px] text-ink-3">{t('cert.issue.andMore', { n: ready.length - 8 })}</li> : null}
                    </ul>
                    <p className="rounded-xl bg-warning-soft p-3 text-[13px] text-warning">{t('cert.issue.warn')}</p>
                </Card>
            ),
        },
    ];

    return (
        <AppLayout title={t('cert.issue.title')} subtitle={t('cert.issue.subtitle')} backHref="/certificates/eligible">
            <Wizard steps={steps} onFinish={finish} finishLabel={t('cert.issue.finish', { n: ready.length })} busy={busy} onCancel={() => router.get('/certificates/eligible')} />
            <PdfPreview open={preview !== null} onClose={() => setPreview(null)} title={preview ? nameOf(preview) : ''} src={preview ? previewUrl(preview) : null} />
            <Modal
                open={done !== null}
                onClose={() => router.get('/certificates')}
                dismissible={false}
                hideClose
                size="md"
                title={t('cert.issue.doneTitle', { n: done?.issued ?? 0 })}
                footer={<Button variant="primary" onClick={() => router.get('/certificates')}>{t('cert.issue.toRegister')}</Button>}
            >
                <ul className="flex flex-col divide-y divide-line">
                    {done?.results.map((r) => (
                        <li key={r.enrollment_id} className="flex items-center gap-2 py-2.5 text-[14px]">
                            <span className="min-w-0 flex-1">
                                <span className="block truncate font-medium text-ink">{nameOf(r.enrollment_id)}</span>
                                <span className={r.ok ? 'ltr-iso text-[12px] text-ink-3' : 'text-[12px] text-danger'}>{r.ok ? r.serial : r.message}</span>
                            </span>
                            {r.ok && r.issue_id ? (
                                <a className="inline-flex h-9 items-center gap-1.5 rounded-[10px] bg-active px-3 text-[13px] font-medium text-ink hover:bg-hover" href={`/certificates/${r.issue_id}/pdf`} target="_blank" rel="noreferrer">
                                    <Printer className="size-4" aria-hidden /> {t('print.title')}
                                </a>
                            ) : null}
                        </li>
                    ))}
                </ul>
            </Modal>
        </AppLayout>
    );
}
