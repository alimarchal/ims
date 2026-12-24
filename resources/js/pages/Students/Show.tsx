import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import {
    ArchiveRestore, ArrowLeftRight, BadgeCheck, ChevronDown, CreditCard, FileText, GraduationCap, IdCard, MessageCircle,
    MoreHorizontal, Pencil, Ticket, Phone, Printer, Star, StickyNote, Trash2, Upload, UserRound, Users,
} from 'lucide-react';
import {
    Avatar, Badge, Button, Card, CardHeader, DescriptionList, EmptyState, IconButton, LinkButton, MenuItem, MenuSeparator,
    Modal, Popover, Select, Stat, StatusPill, Tabs, Textarea, useDialog,
} from '@/components/ui';
import { CameraCapture, FileDrop } from '@/components/form';
import { PdfPreview } from '@/components/print';
import { usePermission } from '@/lib/permissions';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatMoney, formatPhone, relativeTime } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import { CardPreview } from '@/components/students/CardPreview';
import { ContactsSheet, GuardiansSheet, ShareModal, StatusModal } from '@/components/students/ProfileDialogs';
import { missingDocuments, SINGLE_DOCUMENTS } from '@/components/students/documents';
import type { ContactRow, DocumentRow, DocumentType, StudentDetail, StudentOptions } from '@/components/students/types';
import { StatusDialog, type StatusTarget } from '@/components/lifecycle/StatusDialog';
import { StudentTimeline } from '@/components/lifecycle/StudentTimeline';
import { StudentProgress } from '@/components/lifecycle/StudentProgress';

interface Enrolment {
    id: string;
    program: { code: string; name: string } | null;
    pace: string | null;
    branch: string | null;
    teacher: string | null;
    enrolled_on: string;
    joining_date: string;
    status: string;
    courses: number;
    href: string | null;
}

interface Note {
    id: string;
    body: string;
    author: string | null;
    created_at: string | null;
    updated_at: string | null;
    mine: boolean;
}

interface Props {
    student: StudentDetail;
    enrolments: { items: Enrolment[]; totals: { billed: string; paid: string; due: string; overdue: string; scheduled: string }; statement_href: string | null };
    notes: Note[];
    options: StudentOptions;
    links: { profile_pdf: string; card_pdf: string; enrol: string | null; card_verify: string };
    can: { update: boolean; archive: boolean; transfer: boolean; documents: boolean; notes: boolean; enrol: boolean; lifecycle: boolean; fees: boolean; contacts: boolean };
}

type Tab = 'overview' | 'contacts' | 'enrolments' | 'progress' | 'documents' | 'notes' | 'history';

export default function StudentsShow({ student, enrolments, notes, options, links, can }: Props) {
    const { t, pick } = useT();
    const perm = usePermission();
    const dialog = useDialog();
    const [tab, setTab] = useState<Tab>(() => (new URLSearchParams(window.location.search).get('tab') === 'progress' ? 'progress' : 'overview'));
    const [target, setTarget] = useState<StatusTarget | null>(null);
    const [version, setVersion] = useState(0);
    const [modal, setModal] = useState<null | 'status' | 'contacts' | 'guardians' | 'share' | 'profile' | 'card'>(null);
    const close = () => setModal(null);
    const archived = student.archived_at !== null;
    // the full dialog follows the enrolments (seats, fees); without that permission only the plain status change is left
    const changeStatus = can.lifecycle ? () => setTarget({ ids: [student.uuid] }) : can.update ? () => setModal('status') : null;

    const archive = async () => {
        const r = await dialog.confirm({ title: t('students.archive.title'), description: t('students.archive.body'), danger: true, confirmLabel: t('students.archive.do'), reason: { required: true, minLength: 3 } });
        if (r.confirmed) router.delete(`/students/${student.uuid}`, { data: { reason: r.reason } });
    };
    const restore = async () => {
        const r = await dialog.confirm({ title: t('students.archive.restoreTitle'), confirmLabel: t('students.archive.restore') });
        if (r.confirmed) router.post(`/students/${student.uuid}/restore`);
    };

    const actions = (
        <>
            {can.update && !archived ? <LinkButton href={`/students/${student.uuid}/edit`} icon={<Pencil className="size-4" aria-hidden />}>{t('common.edit')}</LinkButton> : null}
            <Popover
                label={t('students.more')}
                role="menu"
                align="end"
                trigger={(p) => <Button {...p} icon={<MoreHorizontal className="size-4" aria-hidden />} iconEnd={<ChevronDown className="size-3.5 opacity-60" aria-hidden />} data-testid="student-more">{t('students.more')}</Button>}
            >
                {({ close: closeMenu }) => (
                    <>
                        <MenuItem icon={<Printer className="size-4" aria-hidden />} onClick={() => { closeMenu(); setModal('profile'); }}>{t('students.print.profile')}</MenuItem>
                        <MenuItem icon={<IdCard className="size-4" aria-hidden />} onClick={() => { closeMenu(); setModal('card'); }}>{t('students.print.card')}</MenuItem>
                        <MenuItem icon={<MessageCircle className="size-4" aria-hidden />} onClick={() => { closeMenu(); setModal('share'); }}>{t('students.share.title')}</MenuItem>
                        {perm.can('promotions.send') ? <MenuItem icon={<Ticket className="size-4" aria-hidden />} onClick={() => { closeMenu(); router.visit(`/promotions/send?student=${student.uuid}`); }}>{t('promotions.send')}</MenuItem> : null}
                        {can.transfer && !archived ? (
                            <MenuItem icon={<ArrowLeftRight className="size-4" aria-hidden />} onClick={() => { closeMenu(); router.visit(`/students/${student.uuid}/transfer`); }}>{t('students.transfer.title')}</MenuItem>
                        ) : null}
                        {can.archive ? (
                            <>
                                <MenuSeparator />
                                {archived ? (
                                    <MenuItem icon={<ArchiveRestore className="size-4" aria-hidden />} onClick={() => { closeMenu(); void restore(); }}>{t('students.archive.restore')}</MenuItem>
                                ) : (
                                    <MenuItem danger icon={<Trash2 className="size-4" aria-hidden />} onClick={() => { closeMenu(); void archive(); }}>{t('students.archive.do')}</MenuItem>
                                )}
                            </>
                        ) : null}
                    </>
                )}
            </Popover>
            {links.enrol && can.enrol && !archived ? <LinkButton href={links.enrol} variant="primary" icon={<GraduationCap className="size-4" aria-hidden />}>{t('students.enrol')}</LinkButton> : null}
        </>
    );

    const tabs = [
        { key: 'overview' as const, label: t('students.tab.overview') },
        { key: 'contacts' as const, label: t('students.tab.contacts'), count: student.contacts.length },
        { key: 'enrolments' as const, label: t('students.tab.enrolments'), count: enrolments.items.length },
        { key: 'progress' as const, label: t('life.tab.progress') },
        { key: 'documents' as const, label: t('students.tab.documents'), count: student.documents.length },
        { key: 'notes' as const, label: t('students.tab.notes'), count: notes.length },
        { key: 'history' as const, label: t('life.tab.timeline') },
    ];

    return (
        <AppLayout title={student.name} backHref="/students" crumbs={[{ label: t('students.title'), href: '/students' }, { label: student.name }]} actions={actions}>
            <div className="grid gap-5 xl:grid-cols-[20rem_minmax(0,1fr)] xl:items-start [&>*]:min-w-0">
                <aside className="flex min-w-0 flex-col gap-4 xl:sticky xl:top-24" data-testid="student-summary">
                    <Card>
                        <div className="flex flex-wrap items-center gap-4 sm:gap-5 xl:flex-col xl:text-center">
                            <Avatar name={student.name} src={student.photo_url} size="xl" />
                            <div className="min-w-[13rem] flex-1 xl:w-full xl:min-w-0 xl:flex-none">
                                <div className="flex flex-wrap items-center gap-2 xl:justify-center">
                                    <span className="ltr-iso text-[15px] font-semibold whitespace-nowrap text-ink-2">{student.admission_no}</span>
                                    {student.status ? <StatusPill status={student.status.code} label={pick(student.status)} /> : null}
                                    {changeStatus && !archived ? <Button size="sm" variant="tinted" icon={<BadgeCheck className="size-4" aria-hidden />} onClick={changeStatus} data-testid="change-status">{t('students.status.change')}</Button> : null}
                                    {archived ? <Badge tone="danger">{t('students.archived')}</Badge> : null}
                                    {student.branch ? <Badge>{student.branch.name}</Badge> : null}
                                </div>
                                <p className="mt-1 text-[13px] text-ink-3">
                                    {t(`students.gender.${student.gender}` as MessageKey)}
                                    {student.age !== null ? ` · ${t('students.ageYears', { n: student.age })}` : ''}
                                    {` · ${t('students.admittedOn', { date: formatDate(student.admitted_on) })}`}
                                </p>
                            </div>
                            {can.fees ? (
                                <div className="grid w-full grid-cols-2 gap-3 sm:w-auto sm:min-w-72 xl:w-full xl:min-w-0 xl:grid-cols-1">
                                    <Stat label={t('students.fees.due')} value={<Money v={enrolments.totals.due} />} tone={Number(enrolments.totals.due) > 0 ? 'danger' : undefined} />
                                    <Stat label={t('students.fees.paid')} value={<Money v={enrolments.totals.paid} />} />
                                </div>
                            ) : null}
                        </div>
                    </Card>
                    {student.contacts.some((c) => c.is_primary) ? (
                        <Card className="hidden xl:block">
                            <ul className="flex flex-col gap-2">
                                {student.contacts.filter((c) => c.is_primary).map((c) => (
                                    <li key={c.id} className="flex items-center justify-between gap-3 text-[13px]">
                                        <span className="text-ink-3">{t(`students.contact.${c.kind}` as MessageKey)}</span>
                                        <span className="min-w-0 truncate"><ContactLink c={c} /></span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    ) : null}
                </aside>

                <div className="flex min-w-0 flex-col gap-5">
                    <Tabs label={t('students.profileTabs')} tabs={tabs} value={tab} onChange={setTab} />

                    {tab === 'overview' ? <Overview student={student} can={can} onGuardians={() => setModal('guardians')} /> : null}
                    {tab === 'contacts' ? <Contacts contacts={student.contacts} can={can.update && !archived} onEdit={() => setModal('contacts')} /> : null}
                    {tab === 'enrolments' ? <Enrolments data={enrolments} fees={can.fees} enrol={can.enrol && !archived ? links.enrol : null} /> : null}
                    {tab === 'progress' ? <StudentProgress key={version} studentId={student.uuid} /> : null}
                    {tab === 'documents' ? <Documents student={student} can={can.documents && !archived} types={options.document_types ?? []} /> : null}
                    {tab === 'notes' ? <Notes student={student} notes={notes} can={can.notes && !archived} canDelete={can.archive} /> : null}
                    {tab === 'history' ? <StudentTimeline key={version} studentId={student.uuid} enrolments={enrolments.items.map((e) => ({ id: e.id, program: e.program?.name ?? null }))} fees={can.fees} pdfHref={`/students/${student.uuid}/history.pdf`} /> : null}
                </div>
            </div>

            <StatusDialog target={target} onClose={() => setTarget(null)} onDone={() => { setTarget(null); setVersion((v) => v + 1); router.reload(); }} onMore={() => setTab('progress')} />
            <StatusModal open={modal === 'status'} onClose={close} student={student} options={options} />
            <ContactsSheet open={modal === 'contacts'} onClose={close} student={student} options={options} />
            <GuardiansSheet open={modal === 'guardians'} onClose={close} student={student} options={options} />
            <ShareModal open={modal === 'share'} onClose={close} student={student} />
            <PdfPreview open={modal === 'profile'} onClose={close} title={t('students.print.profile')} src={modal === 'profile' ? links.profile_pdf : null} downloadName={`admission-profile-${student.admission_no}.pdf`} />
            <CardPreview open={modal === 'card'} onClose={close} studentId={student.uuid} admissionNo={student.admission_no} />
        </AppLayout>
    );
}

function Overview({ student, can, onGuardians }: { student: StudentDetail; can: Props['can']; onGuardians: () => void }) {
    const { t, pick } = useT();
    const v = (x: { en: string; ur: string } | null) => (x ? pick(x) : '—');
    return (
        <div className="grid gap-5 2xl:grid-cols-[3fr_2fr] 2xl:items-start">
            <Card>
                <CardHeader title={t('students.section.personal')} icon={<UserRound className="size-4" aria-hidden />} />
                <DescriptionList
                    items={[
                        { label: t('students.person.firstName'), value: student.first_name },
                        { label: t('students.person.lastName'), value: student.last_name || '—' },
                        { label: t('students.person.dob'), value: student.dob ? formatDate(student.dob) : '—' },
                        { label: t('students.person.cnic'), value: student.cnic_formatted ? <span className="ltr-iso">{student.cnic_formatted}</span> : '—' },
                        { label: t('students.person.qualification'), value: v(student.qualification) },
                        { label: t('students.person.district'), value: v(student.district) },
                        { label: t('students.person.bloodGroup'), value: v(student.blood_group) },
                        { label: t('students.person.computerKnowledge'), value: v(student.computer_knowledge) },
                        { label: t('students.person.admissionType'), value: v(student.admission_type) },
                        { label: t('students.person.certificationRequired'), value: v(student.certification_required ?? null) },
                        { label: t('students.person.referral'), value: v(student.referral_source) },
                        { label: t('students.person.address'), value: student.address || '—' },
                        { label: t('students.createdBy'), value: student.created_by || '—' },
                    ]}
                />
            </Card>
            <Card>
                <CardHeader
                    title={t('students.wizard.guardians')}
                    icon={<Users className="size-4" aria-hidden />}
                    actions={can.update && !student.archived_at ? <Button size="sm" variant="ghost" icon={<Pencil className="size-3.5" aria-hidden />} onClick={onGuardians}>{t('common.edit')}</Button> : null}
                />
                {student.guardians.length === 0 ? (
                    <EmptyState icon={Users} title={t('students.guardian.none')} compact />
                ) : (
                    <ul className="flex flex-col divide-y divide-line">
                        {student.guardians.map((g) => (
                            <li key={g.guardian_id} className="py-3 first:pt-0 last:pb-0">
                                <p className="flex flex-wrap items-center gap-2 font-medium text-ink">
                                    {g.name}
                                    <span className="text-[13px] font-normal text-ink-3">{t(`students.rel.${g.relationship}` as MessageKey)}</span>
                                    {g.is_primary ? <Badge tone="accent">{t('students.guardian.primary')}</Badge> : null}
                                    {g.is_emergency ? <Badge tone="warning">{t('students.guardian.emergency')}</Badge> : null}
                                </p>
                                <p className="mt-1 flex flex-wrap gap-x-3 text-[13px] text-ink-2">
                                    {g.contacts.map((c) => <ContactLink key={c.id} c={c} />)}
                                    {g.occupation ? <span className="text-ink-3">{g.occupation}</span> : null}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </div>
    );
}

function ContactLink({ c }: { c: ContactRow }) {
    const href = c.kind === 'email' ? `mailto:${c.value}` : `tel:${c.value}`;
    return <a href={href} className="ltr-iso text-accent hover:underline">{c.kind === 'email' ? c.value : formatPhone(c.value) || c.display}</a>;
}

function Contacts({ contacts, can, onEdit }: { contacts: ContactRow[]; can: boolean; onEdit: () => void }) {
    const { t } = useT();
    const chip = (on: boolean, label: string) => (on ? <Badge tone="success">{label}</Badge> : null);
    return (
        <Card flush>
            <div className="flex items-center gap-3 border-b border-line px-5 py-3">
                <h2 className="flex-1 text-[15px] font-semibold">{t('students.tab.contacts')}</h2>
                {can ? <Button size="sm" variant="tinted" icon={<Pencil className="size-3.5" aria-hidden />} onClick={onEdit}>{t('students.contact.edit')}</Button> : null}
            </div>
            {contacts.length === 0 ? <EmptyState icon={Phone} title={t('students.contact.none')} compact /> : (
                <ul className="divide-y divide-line">
                    {contacts.map((c) => (
                        <li key={c.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
                            <div className="min-w-44 flex-1">
                                <p className="flex items-center gap-2 font-medium"><ContactLink c={c} />{c.is_primary ? <Star className="size-3.5 fill-current text-warning" aria-label={t('students.contact.primary')} /> : null}</p>
                                <p className="text-[12px] text-ink-3">{t(`students.contact.${c.kind}` as MessageKey)}{c.network ? ` · ${c.network}` : ''}{c.label ? ` · ${c.label}` : ''}</p>
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                {chip(c.sms_opt_in, 'SMS')}
                                {chip(c.whatsapp_opt_in, 'WhatsApp')}
                                {chip(c.email_opt_in, t('students.contact.email'))}
                                {!c.sms_opt_in && !c.whatsapp_opt_in && !c.email_opt_in ? <Badge>{t('students.contact.noConsent')}</Badge> : null}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

function Enrolments({ data, enrol, fees }: { data: Props['enrolments']; enrol: string | null; fees: boolean }) {
    const { t } = useT();
    return (
        <div className="flex flex-col gap-5">
            {fees ? <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
                <Stat label={t('students.fees.billed')} value={<Money v={data.totals.billed} />} />
                <Stat label={t('students.fees.paid')} value={<Money v={data.totals.paid} />} tone="success" />
                <Stat label={t('students.fees.due')} value={<Money v={data.totals.due} />} tone={Number(data.totals.due) > 0 ? 'warning' : undefined} />
                <Stat label={t('students.fees.overdue')} value={<Money v={data.totals.overdue} />} tone={Number(data.totals.overdue) > 0 ? 'danger' : undefined} />
            </div> : null}
            <Card flush>
                <div className="flex flex-wrap items-center gap-3 border-b border-line px-5 py-3">
                    <h2 className="flex-1 text-[15px] font-semibold">{t('students.tab.enrolments')}</h2>
                    {data.statement_href ? <LinkButton href={data.statement_href} size="sm" variant="ghost" icon={<FileText className="size-3.5" aria-hidden />}>{t('students.fees.statement')}</LinkButton> : null}
                    {enrol ? <LinkButton href={enrol} size="sm" variant="tinted" icon={<GraduationCap className="size-3.5" aria-hidden />}>{t('students.enrol')}</LinkButton> : null}
                </div>
                {data.items.length === 0 ? <EmptyState icon={GraduationCap} title={t('students.enrolments.none')} description={t('students.enrolments.noneHint')} compact /> : (
                    <ul className="divide-y divide-line">
                        {data.items.map((e) => {
                            const body = (
                                <>
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-medium text-ink">{e.program?.name ?? '—'}</p>
                                        <p className="text-[12px] text-ink-3">{[e.pace, t('students.enrolments.courses', { n: e.courses }), e.teacher, e.branch].filter(Boolean).join(' · ')}</p>
                                    </div>
                                    <p className="text-[13px] text-ink-2 max-sm:w-full">{t('students.enrolments.joining', { date: formatDate(e.joining_date) })}</p>
                                    <StatusPill status={e.status} />
                                </>
                            );
                            return (
                                <li key={e.id}>
                                    {e.href ? <Link href={e.href} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3 hover:bg-hover">{body}</Link>
                                        : <div className="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3">{body}</div>}
                                </li>
                            );
                        })}
                    </ul>
                )}
                <p className="border-t border-line px-5 py-2.5 text-[12px] text-ink-3">{t('students.enrolments.readonly')}</p>
            </Card>
        </div>
    );
}

function Documents({ student, can, types }: { student: StudentDetail; can: boolean; types: DocumentType[] }) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const [open, setOpen] = useState(false);
    const [kind, setKind] = useState('photo');
    const [file, setFile] = useState<File | null>(null);
    const [files, setFiles] = useState<File[]>([]);
    const [busy, setBusy] = useState(false);
    const [view, setView] = useState<DocumentRow | null>(null);
    const single = SINGLE_DOCUMENTS.includes(kind);
    const chosen = single ? file : (files[0] ?? null);
    const missing = can ? missingDocuments(types, student.documents.map((d) => d.kind)) : [];
    const upload = () => {
        if (!chosen) return;
        router.post(`/students/${student.uuid}/documents`, { kind, file: chosen }, {
            forceFormData: true, preserveScroll: true,
            onStart: () => setBusy(true), onFinish: () => setBusy(false),
            onSuccess: () => { setOpen(false); setFile(null); setFiles([]); },
            onError: (e) => void dialog.alert({ title: t('students.doc.failed'), message: Object.values(e).join(' '), tone: 'danger' }),
        });
    };
    const remove = async (d: DocumentRow) => {
        const r = await dialog.confirm({ title: t('students.doc.removeTitle'), description: pick(d.label), danger: true, confirmLabel: t('common.remove') });
        if (r.confirmed) router.delete(`/students/${student.uuid}/documents/${d.id}`, { preserveScroll: true });
    };
    return (
        <Card>
            <CardHeader title={t('students.tab.documents')} description={t('students.doc.privacy')} icon={<IdCard className="size-4" aria-hidden />}
                actions={can ? <Button size="sm" variant="tinted" icon={<Upload className="size-3.5" aria-hidden />} onClick={() => setOpen(true)}>{t('students.doc.add')}</Button> : null} />
            {missing.length > 0 ? <p className="mb-4 rounded-xl bg-warning-soft px-3.5 py-2.5 text-[13px] text-warning" data-testid="documents-missing">{t('students.doc.remind', { names: missing.map((m) => pick(m)).join(', ') })}</p> : null}
            {student.documents.length === 0 ? <EmptyState icon={CreditCard} title={t('students.doc.none')} compact /> : (
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    {student.documents.map((d) => (
                        <li key={d.id} className="overflow-hidden rounded-2xl border border-line bg-surface-2">
                            <button type="button" onClick={() => setView(d)} className="block aspect-[4/3] w-full bg-surface-3">
                                {d.mime.startsWith('image/') ? <img src={d.url} alt={pick(d.label)} loading="lazy" className="size-full object-cover" /> : <FileText className="mx-auto size-10 text-ink-3" aria-hidden />}
                            </button>
                            <div className="flex items-center gap-2 px-3 py-2">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-[13px] font-medium">{pick(d.label)}</p>
                                    <p className="text-[11px] text-ink-3">{d.created_at ? formatDate(d.created_at) : ''}</p>
                                </div>
                                {can ? <IconButton label={t('common.remove')} icon={<Trash2 className="size-4" aria-hidden />} onClick={() => void remove(d)} /> : null}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <Modal open={open} onClose={() => setOpen(false)} title={t('students.doc.add')} size="md"
                footer={<><Button onClick={() => setOpen(false)}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} disabled={!chosen} onClick={upload}>{t('common.save')}</Button></>}>
                <div className="flex flex-col gap-4">
                    <Select label={t('students.doc.kind')} value={kind} options={types.map((k) => ({ value: k.value, label: pick(k) }))} onChange={(e) => { setKind(e.target.value); setFile(null); setFiles([]); }} />
                    {!single ? (
                        <FileDrop label={t('students.doc.file')} files={files} onChange={setFiles} accept="image/*,application/pdf" maxSizeMb={10} />
                    ) : (
                        <CameraCapture label={pick(types.find((k) => k.value === kind)) || t('students.doc.file')} value={file} onChange={setFile} shape={kind === 'photo' ? 'portrait' : 'document'} maxPx={kind === 'photo' ? 800 : 1400} />
                    )}
                </div>
            </Modal>
            <Modal open={view !== null} onClose={() => setView(null)} title={view ? pick(view.label) : ''} size="lg"
                footer={view ? <a href={`${view.url}?download=1`} className="inline-flex h-11 items-center rounded-[11px] px-4 text-[15px] font-medium text-accent hover:bg-accent-soft lg:h-9 lg:text-sm">{t('students.doc.download')}</a> : null}>
                {view && view.mime.startsWith('image/') ? <img src={view.url} alt="" className="mx-auto max-h-[65dvh] rounded-xl object-contain" /> : view ? <iframe src={view.url} title="document" className="h-[65dvh] w-full rounded-xl" /> : null}
            </Modal>
        </Card>
    );
}

function Notes({ student, notes, can, canDelete }: { student: StudentDetail; notes: Note[]; can: boolean; canDelete: boolean }) {
    const { t } = useT();
    const dialog = useDialog();
    const [body, setBody] = useState('');
    const [busy, setBusy] = useState(false);
    const [editing, setEditing] = useState<{ id: string; body: string } | null>(null);
    const add = () => router.post(`/students/${student.uuid}/notes`, { body }, {
        preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setBody(''),
    });
    const save = () => editing && router.put(`/students/${student.uuid}/notes/${editing.id}`, { body: editing.body }, { preserveScroll: true, onSuccess: () => setEditing(null) });
    const remove = async (n: Note) => {
        const r = await dialog.confirm({ title: t('students.note.removeTitle'), danger: true, confirmLabel: t('common.delete') });
        if (r.confirmed) router.delete(`/students/${student.uuid}/notes/${n.id}`, { preserveScroll: true });
    };
    return (
        <div className="grid gap-5 2xl:grid-cols-[2fr_3fr]">
            {can ? (
                <Card className="self-start">
                    <CardHeader title={t('students.note.add')} icon={<StickyNote className="size-4" aria-hidden />} />
                    <Textarea label={t('students.note.body')} hideLabel value={body} rows={4} maxLength={5000} placeholder={t('students.note.placeholder')} onChange={(e) => setBody(e.target.value)} />
                    <div className="mt-3 flex justify-end"><Button variant="primary" loading={busy} disabled={!body.trim()} onClick={add}>{t('students.note.save')}</Button></div>
                </Card>
            ) : null}
            <Card flush className={can ? '' : '2xl:col-span-2'}>
                {notes.length === 0 ? <EmptyState icon={StickyNote} title={t('students.note.none')} compact /> : (
                    <ul className="divide-y divide-line">
                        {notes.map((n) => (
                            <li key={n.id} className="px-5 py-4">
                                <div className="mb-1 flex items-center gap-2 text-[12px] text-ink-3">
                                    <span className="font-medium text-ink-2">{n.author ?? '—'}</span>
                                    <span title={n.created_at ? formatDate(n.created_at, true) : ''}>{n.created_at ? relativeTime(n.created_at) : ''}</span>
                                    <span className="flex-1" />
                                    {can && n.mine ? <IconButton label={t('common.edit')} icon={<Pencil className="size-3.5" aria-hidden />} onClick={() => setEditing({ id: n.id, body: n.body })} /> : null}
                                    {can && (n.mine || canDelete) ? <IconButton label={t('common.delete')} icon={<Trash2 className="size-3.5" aria-hidden />} onClick={() => void remove(n)} /> : null}
                                </div>
                                {editing?.id === n.id ? (
                                    <div className="flex flex-col gap-2">
                                        <Textarea label={t('students.note.body')} hideLabel value={editing.body} rows={3} onChange={(e) => setEditing({ id: n.id, body: e.target.value })} />
                                        <div className="flex justify-end gap-2"><Button size="sm" onClick={() => setEditing(null)}>{t('common.cancel')}</Button><Button size="sm" variant="primary" onClick={save}>{t('common.save')}</Button></div>
                                    </div>
                                ) : <p className="text-[14px] whitespace-pre-wrap text-ink">{n.body}</p>}
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </div>
    );
}

/** Money for Stat tiles: never wraps "Rs" from the amount; smaller on phones. */
function Money({ v }: { v: string | number }) {
    return <span className="text-xl whitespace-nowrap sm:text-[28px]">{formatMoney(v)}</span>;
}
