import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Eye, Printer, X } from 'lucide-react';
import { Button, Card, Checkbox, Input, Modal, SegmentedControl, Select, Switch, Textarea, Wizard, useDialog, type WizardStep } from '@/components/ui';
import { CnicInput } from '@/components/form';
import { PdfPreview } from '@/components/print';
import { TemplatePicker } from '@/components/certificates/TemplatePicker';
import { LANGUAGES, type Language, type TemplateInfo } from '@/components/certificates/types';
import AppLayout from '@/layouts/AppLayout';
import { api, httpBlob } from '@/lib/http';
import { useT } from '@/lib/i18n';

interface TypeInfo { key: string; title: string; fields: string[]; template: string; serial_prefix: string }
interface Props {
    types: TypeInfo[];
    field_labels: Record<string, string>;
    templates: TemplateInfo[];
    defaults: { language: Language; bw: boolean; photo: boolean };
    signers: { name: string; title: string }[];
    type: string;
    can_settings: boolean;
}
interface Picked { id: string; name: string; admission_no: string }
interface Result { results: { row: number; name: string; ok: boolean; serial?: string; issue_id?: string; message?: string }[]; issued: number; failed: number }
type Mode = 'student' | 'manual' | 'bulk';

export default function SpecialWizard({ types, field_labels, templates, defaults, signers, type: initialType, can_settings }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const [type, setType] = useState(initialType);
    const info = types.find((x) => x.key === type) ?? types[0]!;
    const [fields, setFields] = useState<Record<string, string[]>>(() => Object.fromEntries(types.map((x) => [x.key, x.fields])));
    const shown = fields[type] ?? info.fields;
    const has = (f: string) => shown.includes(f);

    const [mode, setMode] = useState<Mode>('manual');
    const [picked, setPicked] = useState<Picked[]>([]);
    const [q, setQ] = useState('');
    const [hits, setHits] = useState<Picked[] | null>(null);
    const [name, setName] = useState('');
    const [nameUr, setNameUr] = useState('');
    const [father, setFather] = useState('');
    const [organisation, setOrganisation] = useState('');
    const [cnic, setCnic] = useState('');
    const [photoFile, setPhotoFile] = useState<File | null>(null);
    const [list, setList] = useState('');
    const [ev, setEv] = useState({ title: '', title_ur: '', start: '', end: '', venue: '', hours: '', position: '', remarks: '' });
    const [template, setTemplate] = useState(info.template);
    const [language, setLanguage] = useState<Language>(defaults.language);
    const [bw, setBw] = useState(defaults.bw);
    const [photo, setPhoto] = useState(defaults.photo);
    const [signerRows, setSignerRows] = useState<{ name: string; title: string }[]>([]);
    const [busy, setBusy] = useState(false);
    const [preview, setPreview] = useState<string | null>(null);
    const [done, setDone] = useState<Result | null>(null);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => { setTemplate(types.find((x) => x.key === type)?.template ?? template); /* eslint-disable-next-line react-hooks/exhaustive-deps */ }, [type]);
    useEffect(() => {
        if (mode !== 'student' || q.trim().length < 2) { setHits(null); return; }
        if (timer.current) clearTimeout(timer.current);
        timer.current = setTimeout(() => { api.get<{ data: Picked[] }>('/certificates/special/students', { q }).then((r) => setHits(r.data)).catch(() => setHits([])); }, 250);
        return () => { if (timer.current) clearTimeout(timer.current); };
    }, [q, mode]);
    useEffect(() => () => { if (preview) URL.revokeObjectURL(preview); }, [preview]);

    const setE = (k: keyof typeof ev) => (e: { target: { value: string } }) => setEv((p) => ({ ...p, [k]: e.target.value }));
    const body = (): FormData => {
        const f = new FormData();
        const put = (k: string, v: string | number | boolean | undefined | null) => { if (v !== undefined && v !== null && v !== '') f.append(k, typeof v === 'boolean' ? (v ? '1' : '0') : String(v)); };
        put('type', type); put('template', template); put('language', language); put('bw', bw); put('photo', photo); put('mode', mode);
        (Object.keys(ev) as (keyof typeof ev)[]).forEach((k) => put(k, ev[k]));
        if (shown.length === 0) f.append('fields', '');
        shown.forEach((k, i) => put(`fields[${i}]`, k));
        signerRows.forEach((s, i) => { put(`signers[${i}][name]`, s.name); put(`signers[${i}][title]`, s.title); });
        if (mode === 'student') picked.forEach((p, i) => put(`student_ids[${i}]`, p.id));
        if (mode === 'manual') { put('name', name); put('name_ur', nameUr); put('father', father); put('organisation', organisation); put('cnic', cnic); if (photoFile) f.append('photo_file', photoFile); }
        if (mode === 'bulk') put('list', list);
        return f;
    };

    const recipientsOk = mode === 'student' ? picked.length > 0 : mode === 'manual' ? name.trim() !== '' : list.trim() !== '';
    const count = mode === 'student' ? picked.length : mode === 'manual' ? 1 : list.split(/\r?\n/).filter((l, i) => l.trim() !== '' && !(i === 0 && /^"?(name|full name|student|recipient)"?\s*([,;|\t]|$)/i.test(l.trim()))).length;

    const showPreview = async () => {
        try {
            const { blob } = await httpBlob('POST', '/certificates/special/preview', { body: body() });
            setPreview(URL.createObjectURL(blob));
        } catch (e) { await dialog.error(e); }
    };
    const finish = async () => {
        setBusy(true);
        try { setDone(await api.post<Result>('/certificates/special', body())); } catch (e) { await dialog.error(e); } finally { setBusy(false); }
    };
    const saveFields = async () => {
        try { await api.put('/certificates/special/fields', { type, fields: shown }); void dialog.alert({ title: t('cert.sp.saved'), message: '', tone: 'success' }); } catch (e) { await dialog.error(e); }
    };

    const steps: WizardStep[] = [
        {
            key: 'who', title: t('cert.sp.step.who'),
            validate: () => { if (!recipientsOk) { void dialog.alert({ title: t('cert.sp.needRecipient'), message: '', tone: 'warning' }); return false; } return true; },
            render: () => (
                <div className="flex flex-col gap-4">
                    <div className="grid items-start gap-4 md:grid-cols-[minmax(0,24rem)_auto] md:justify-start">
                        <Select label={t('cert.sp.type')} value={type} options={types.map((x) => ({ value: x.key, label: x.title }))} onChange={(e) => setType(e.target.value)} hint={t('cert.sp.series', { prefix: info.serial_prefix })} />
                        <SegmentedControl<Mode> className="md:mt-6" label={t('cert.sp.recipient')} value={mode} onChange={setMode} options={[{ value: 'manual', label: t('cert.sp.mode.manual') }, { value: 'student', label: t('cert.sp.mode.student') }, { value: 'bulk', label: t('cert.sp.mode.bulk') }]} />
                    </div>
                    {mode === 'manual' ? (
                        <Card className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                            <Input label={t('cert.sp.name')} value={name} maxLength={80} onChange={(e) => setName(e.target.value)} />
                            <Input label={t('cert.sp.nameUr')} dir="rtl" value={nameUr} maxLength={80} onChange={(e) => setNameUr(e.target.value)} />
                            {has('organisation') ? <Input label={t('cert.sp.father')} value={father} maxLength={80} onChange={(e) => setFather(e.target.value)} /> : null}
                            {has('organisation') ? <Input label={t('cert.sp.organisation')} value={organisation} maxLength={100} onChange={(e) => setOrganisation(e.target.value)} /> : null}
                            {has('cnic') ? <CnicInput label={t('cert.sp.cnic')} value={cnic} onChange={setCnic} /> : null}
                            <div className="flex flex-col gap-1">
                                <label className="text-[13px] font-medium text-ink-2" htmlFor="sp-photo">{t('cert.sp.photoFile')}</label>
                                <input id="sp-photo" type="file" accept="image/jpeg,image/png,image/webp" onChange={(e) => { const f = e.target.files?.[0] ?? null; setPhotoFile(f); if (f) setPhoto(true); }} className="text-[13px]" />
                            </div>
                        </Card>
                    ) : null}
                    {mode === 'student' ? (
                        <Card className="flex flex-col gap-3">
                            <Input fieldClassName="max-w-xl" label={t('cert.sp.studentSearch')} value={q} onChange={(e) => setQ(e.target.value)} />
                            {hits?.length === 0 ? <p className="text-[13px] text-ink-3">{t('combo.none')}</p> : null}
                            {hits?.length ? (
                                <ul className="max-w-xl divide-y divide-line rounded-xl bg-surface-2">
                                    {hits.map((h) => (
                                        <li key={h.id}><button type="button" className="flex w-full items-center gap-2 px-3 py-2 text-start text-[14px] hover:bg-hover" onClick={() => { if (!picked.some((p) => p.id === h.id)) setPicked([...picked, h]); setQ(''); }}>
                                            <span className="flex-1 truncate">{h.name}</span><span className="ltr-iso text-[12px] text-ink-3">{h.admission_no}</span></button></li>
                                    ))}
                                </ul>
                            ) : null}
                            <ul className="flex flex-wrap gap-2">
                                {picked.map((p) => (
                                    <li key={p.id} className="inline-flex items-center gap-1.5 rounded-full bg-active px-3 py-1 text-[13px]">{p.name}<button type="button" aria-label={t('cert.set.remove')} onClick={() => setPicked(picked.filter((x) => x.id !== p.id))}><X className="size-3.5" aria-hidden /></button></li>
                                ))}
                            </ul>
                        </Card>
                    ) : null}
                    {mode === 'bulk' ? (
                        <Card className="flex flex-col gap-2">
                            <Textarea label={t('cert.sp.list')} hint={t('cert.sp.listHint')} rows={8} value={list} onChange={(e) => setList(e.target.value)} />
                            <p className="text-[12px] text-ink-3">{t('cert.sp.count', { n: count })}</p>
                        </Card>
                    ) : null}
                </div>
            ),
        },
        {
            key: 'event', title: t('cert.sp.step.event'),
            validate: () => { if (ev.title.trim() === '') { void dialog.alert({ title: t('cert.sp.needTitle'), message: '', tone: 'warning' }); return false; } return true; },
            render: () => (
                <Card className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div className="grid gap-3 sm:grid-cols-2 2xl:grid-cols-4">
                        <Input label={t('cert.sp.eventTitle')} value={ev.title} maxLength={140} onChange={setE('title')} />
                        <Input label={t('cert.sp.eventTitleUr')} dir="rtl" value={ev.title_ur} maxLength={140} onChange={setE('title_ur')} />
                        {has('dates') ? <Input type="date" label={t('cert.sp.start')} value={ev.start} onChange={setE('start')} /> : null}
                        {has('dates') ? <Input type="date" label={t('cert.sp.end')} value={ev.end} onChange={setE('end')} /> : null}
                        {has('venue') ? <Input label={field_labels.venue ?? 'Venue'} value={ev.venue} maxLength={100} onChange={setE('venue')} /> : null}
                        {has('hours') ? <Input label={field_labels.hours ?? 'Hours'} value={ev.hours} maxLength={10} onChange={setE('hours')} /> : null}
                        {has('position') ? <Input label={field_labels.position ?? 'Position'} value={ev.position} maxLength={80} onChange={setE('position')} /> : null}
                        {has('remarks') ? <Input label={field_labels.remarks ?? 'Remarks'} value={ev.remarks} maxLength={160} onChange={setE('remarks')} /> : null}
                    </div>
                    <div className="rounded-xl bg-surface-2 p-3">
                        <p className="mb-2 text-[13px] font-medium text-ink">{t('cert.sp.fieldsShown')}</p>
                        <div className="flex flex-wrap gap-x-5 gap-y-2">
                            {Object.entries(field_labels).map(([k, label]) => (
                                <Checkbox key={k} label={label} checked={has(k)} onChange={(e) => setFields({ ...fields, [type]: e.target.checked ? [...shown, k] : shown.filter((x) => x !== k) })} />
                            ))}
                        </div>
                        {can_settings ? <Button className="mt-3" size="sm" variant="tinted" onClick={() => void saveFields()}>{t('cert.sp.saveFields')}</Button> : null}
                    </div>
                </Card>
            ),
        },
        {
            key: 'design', title: t('cert.issue.step.design'),
            render: () => (
                <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_24rem]">
                    <TemplatePicker templates={templates} value={template} onChange={setTemplate} defaultKey={info.template} />
                    <Card className="flex flex-col gap-4">
                        <SegmentedControl<Language> label={t('cert.issue.language')} value={language} onChange={setLanguage} options={LANGUAGES.map((l) => ({ value: l, label: t(`cert.lang.${l}` as 'cert.lang.en') }))} />
                        <Switch checked={bw} onChange={setBw} label={t('cert.issue.bw')} description={t('cert.issue.bwHint')} />
                        <Switch checked={photo} onChange={setPhoto} label={t('cert.sp.photoOn')} description={t('cert.sp.photoHint')} />
                        <div className="rounded-xl bg-surface-2 p-3 text-[13px] text-ink-2">
                            <p className="font-medium text-ink">{t('cert.sp.signers')}</p>
                            <p className="mt-1 text-ink-3">{signerRows.length === 0 ? (signers.length ? signers.map((s) => s.name).join(', ') : t('cert.issue.noSigners')) : t('cert.sp.signersCustom')}</p>
                            {signerRows.map((s, i) => (
                                <div key={i} className="mt-2 grid gap-2 sm:grid-cols-2">
                                    <Input label={t('cert.set.signerName')} value={s.name} onChange={(e) => setSignerRows(signerRows.map((r, j) => (j === i ? { ...r, name: e.target.value } : r)))} />
                                    <Input label={t('cert.set.signerTitle')} value={s.title} onChange={(e) => setSignerRows(signerRows.map((r, j) => (j === i ? { ...r, title: e.target.value } : r)))} />
                                </div>
                            ))}
                            {signerRows.length < 3 ? <Button className="mt-2" size="sm" variant="tinted" onClick={() => setSignerRows([...signerRows, { name: '', title: '' }])}>{t('cert.sp.addSigner')}</Button> : null}
                        </div>
                    </Card>
                </div>
            ),
        },
        {
            key: 'confirm', title: t('cert.issue.step.confirm'),
            render: () => (
                <Card className="flex flex-col gap-4">
                    <p className="text-[15px] text-ink">{t('cert.sp.summary', { n: count, type: info.title, title: ev.title })}</p>
                    <div><Button variant="tinted" icon={<Eye className="size-4" aria-hidden />} onClick={() => void showPreview()}>{t('cert.issue.preview')}</Button></div>
                    <p className="rounded-xl bg-warning-soft p-3 text-[13px] text-warning">{t('cert.issue.warn')}</p>
                </Card>
            ),
        },
    ];

    return (
        <AppLayout title={t('cert.sp.title')} subtitle={t('cert.sp.subtitle')} backHref="/certificates">
            <Wizard steps={steps} onFinish={finish} finishLabel={t('cert.sp.finish', { n: count })} busy={busy} onCancel={() => router.get('/certificates')} />
            <PdfPreview open={preview !== null} onClose={() => setPreview(null)} title={ev.title} src={preview} />
            <Modal
                open={done !== null}
                onClose={() => router.get('/certificates')}
                dismissible={false}
                hideClose
                size="md"
                title={t('cert.issue.doneTitle', { n: done?.issued ?? 0 })}
                footer={<Button variant="primary" onClick={() => router.get('/certificates')}>{t('cert.issue.toRegister')}</Button>}
            >
                <ul className="divide-y divide-line">
                    {done?.results.map((r) => (
                        <li key={r.row} className="flex items-center gap-2 py-2.5 text-[14px]">
                            <span className="min-w-0 flex-1"><span className="block truncate font-medium text-ink">{r.name}</span><span className={r.ok ? 'ltr-iso text-[12px] text-ink-3' : 'text-[12px] text-danger'}>{r.ok ? r.serial : r.message}</span></span>
                            {r.ok && r.issue_id ? <a className="inline-flex h-9 items-center gap-1.5 rounded-[10px] bg-active px-3 text-[13px] font-medium text-ink hover:bg-hover" href={`/certificates/${r.issue_id}/pdf`} target="_blank" rel="noreferrer"><Printer className="size-4" aria-hidden /> {t('print.title')}</a> : null}
                        </li>
                    ))}
                </ul>
            </Modal>
        </AppLayout>
    );
}
