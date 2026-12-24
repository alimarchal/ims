import { useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Camera, CreditCard, IdCard, Phone, UserRound, Users } from 'lucide-react';
import { Card, DescriptionList, Wizard, useDialog, useToast, type WizardStep } from '@/components/ui';
import { CameraCapture, focusFirstError } from '@/components/form';
import { formatCnic, formatDate, formatPhone } from '@/lib/format';
import { HttpError, http } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';
import { ContactEditor } from '@/components/students/ContactEditor';
import { missingDocuments, type ExtraDocument } from '@/components/students/documents';
import { ExtraDocuments } from '@/components/students/ExtraDocuments';
import { DuplicateModal } from '@/components/students/DuplicateModal';
import { GuardianEditor } from '@/components/students/GuardianEditor';
import { PersonFields, emptyPerson, type PersonData } from '@/components/students/PersonFields';
import {
    blankContact, contactFromRow, contactPayload, guardianFromRow, guardianPayload,
    type ContactDraft, type DuplicateMatch, type GuardianDraft, type StudentDetail, type StudentOptions,
} from '@/components/students/types';

/** An inquiry that becomes an admission (LeadService::prefill); `referral` is a code, `programs` a comma list of ids. */
export type AdmissionPrefill = Partial<Record<'first_name' | 'last_name' | 'mobile' | 'email' | 'branch_id' | 'referral' | 'programs' | 'lead', string>>;

interface Props {
    options: StudentOptions;
    today: string;
    prefill?: AdmissionPrefill | null;
    branchRequired?: boolean;
    /** Given = edit that student with the same steps; otherwise this is a new admission. */
    student?: StudentDetail;
    /** Edit only: hide contact and guardian steps (teacher portal switch) / the photo step (no students.documents). */
    canContacts?: boolean;
    canDocuments?: boolean;
}

interface Created {
    profile: string;
    redirect: string;
    enrol_available: boolean;
}

type StepKey = 'person' | 'contacts' | 'guardians' | 'photo' | 'review';
type DocKind = 'photo' | 'cnic_front' | 'cnic_back';
/** File = chosen now, null = remove the stored one, undefined = unchanged. */
type DocState = Record<DocKind, File | null | undefined>;

const DOC_KINDS: DocKind[] = ['photo', 'cnic_front', 'cnic_back'];
const STEP_OF: Array<[RegExp, StepKey]> = [[/^contacts/, 'contacts'], [/^guardians/, 'guardians'], [/^(photo|cnic_front|cnic_back|file|kind|documents.*)$/, 'photo']];

const personFrom = (s: StudentDetail): PersonData => ({
    first_name: s.first_name,
    last_name: s.last_name ?? '',
    gender: s.gender,
    dob: s.dob ?? '',
    cnic: s.cnic ?? '',
    admitted_on: s.admitted_on,
    branch_id: s.branch?.id ?? '',
    qualification_id: s.qualification?.id ?? '',
    district_id: s.district?.id ?? '',
    blood_group_id: s.blood_group?.id ?? '',
    address: s.address ?? '',
    admission_type_id: s.admission_type?.id ?? '',
    computer_knowledge_id: s.computer_knowledge?.id ?? '',
    referral_source_id: s.referral_source?.id ?? '',
    certification_required_id: s.certification_required?.id ?? '',
    applied_program_ids: s.applied_program_ids ?? [],
});

/** Admission / edit wizard: person -> contacts -> guardians -> photo & CNIC -> review. */
export function StudentWizard({ options, today, prefill, branchRequired = false, student, canContacts = true, canDocuments = true }: Props) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const toast = useToast();
    const editing = student !== undefined;
    const [initial] = useState(() => {
        const contacts = !student ? [{ ...blankContact('mobile', true), value: prefill?.mobile ?? '' }, ...(prefill?.email ? [{ ...blankContact('email', true), value: prefill.email }] : [])] : student.contacts.length ? student.contacts.map(contactFromRow) : [blankContact('mobile', true)];
        return { contacts, guardians: student ? student.guardians.map(guardianFromRow) : [] };
    });
    const [step, setStep] = useState(0);
    const [person, setPerson] = useState<PersonData>(() => (student ? personFrom(student) : {
        ...emptyPerson(today),
        first_name: prefill?.first_name ?? '', last_name: prefill?.last_name ?? '', branch_id: prefill?.branch_id ?? '',
        referral_source_id: options.referral_sources.find((r) => r.code === prefill?.referral)?.value ?? '',
        applied_program_ids: prefill?.programs?.split(',').filter((id) => options.programs?.some((x) => x.value === id)) ?? [],
    }));
    const [contacts, setContacts] = useState<ContactDraft[]>(initial.contacts);
    const [guardians, setGuardians] = useState<GuardianDraft[]>(initial.guardians);
    const [docs, setDocs] = useState<DocState>({ photo: undefined, cnic_front: undefined, cnic_back: undefined });
    const [extra, setExtra] = useState<ExtraDocument[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [dups, setDups] = useState<{ matches: DuplicateMatch[]; resolve: (ok: boolean) => void } | null>(null);
    // a ref: save() sends the confirmation in the same run in which the user gave it
    const confirmed = useRef(false);

    const stepKeys: StepKey[] = ['person', ...(canContacts ? (['contacts', 'guardians'] as const) : []), ...(canDocuments ? (['photo'] as const) : []), 'review'];
    const goTo = (key: StepKey) => setStep(Math.max(0, stepKeys.indexOf(key)));

    const contactsChanged = JSON.stringify(contactPayload(contacts)) !== JSON.stringify(contactPayload(initial.contacts));
    const guardiansChanged = JSON.stringify(guardianPayload(guardians)) !== JSON.stringify(guardianPayload(initial.guardians))
        || guardians.some((g) => g.name.trim() === '' && g.guardian_id !== null);

    const stored = (kind: DocKind) => student?.documents.find((d) => d.kind === kind) ?? null;
    const shownDoc = (kind: DocKind): File | string | null => (docs[kind] === undefined ? (stored(kind)?.url ?? null) : docs[kind]);
    const setDoc = (kind: DocKind) => (file: File | null) => setDocs((d) => ({ ...d, [kind]: file }));

    const setP = <K extends keyof PersonData>(key: K, value: PersonData[K]) => {
        setPerson((p) => ({ ...p, [key]: value }));
        setErrors((e) => (key in e ? Object.fromEntries(Object.entries(e).filter(([k]) => k !== key)) : e));
    };
    const fail = (errs: Record<string, string>): boolean => {
        setErrors(errs);
        focusFirstError();
        return false;
    };

    /** Ask the server who already has this CNIC / these numbers (any branch). Resolves true when it is fine to continue. */
    const checkDuplicates = async (cnic: string, phones: string[]): Promise<boolean> => {
        if (!cnic && phones.length === 0) return true;
        try {
            const res = await http<{ matches: DuplicateMatch[] }>('POST', '/students/check-duplicates', { body: { cnic: cnic || null, phones, except: student?.uuid ?? null } });
            const relevant = confirmed.current ? res.matches.filter((m) => m.match === 'cnic') : res.matches;
            if (relevant.length === 0) return true;
            return await new Promise<boolean>((resolve) => setDups({ matches: relevant, resolve }));
        } catch (e) {
            void dialog.error(e);
            return false;
        }
    };
    /** Editing: only what is new on this record can collide. */
    const newCnic = () => (editing && person.cnic === (student.cnic ?? '') ? '' : person.cnic);
    /** Mobiles and landlines: the server compares both. */
    const numbers = () => contactPayload(contacts).filter((c) => c.kind !== 'email').map((c) => c.value);
    const newPhones = () => {
        const had = new Set(student?.contacts.map((c) => c.value) ?? []);
        return numbers().filter((n) => !had.has(n));
    };

    const personErrors = () => {
        const e: Record<string, string> = {};
        if (!person.first_name.trim()) e.first_name = t('students.v.required');
        if (person.cnic && person.cnic.length !== 13 && (!editing || newCnic() !== '')) e.cnic = t('students.v.cnic');
        if (!person.admitted_on) e.admitted_on = t('students.v.required');
        if (person.dob && person.admitted_on && person.dob >= person.admitted_on) e.dob = t('students.v.dob');
        if (branchRequired && !person.branch_id) e.branch_id = t('students.v.required');
        return e;
    };

    const phoneOk = (c: ContactDraft) => (c.kind === 'email' ? /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(c.value) : c.kind === 'mobile' ? /^\+923\d{9}$/.test(c.value) : /^\+92[2-9]\d{8,9}$/.test(c.value));

    const contactErrors = () => {
        const e: Record<string, string> = {};
        contacts.forEach((c, i) => {
            if (c.value.trim() !== '' && !phoneOk(c)) e[`contacts.${i}.value`] = c.kind === 'mobile' ? t('students.v.mobile') : c.kind === 'email' ? t('students.v.email') : t('students.v.landline');
        });
        if (!contacts.some((c) => c.value.trim() !== '')) e['contacts.0.value'] = t('students.v.oneContact');
        return e;
    };

    const guardianErrors = () => {
        const e: Record<string, string> = {};
        guardians.forEach((g, i) => {
            if (!g.name.trim()) e[`guardians.${i}.name`] = t('students.v.required');
            if (g.cnic && g.cnic.length !== 13) e[`guardians.${i}.cnic`] = t('students.v.cnic');
            g.contacts.forEach((c, j) => {
                if (c.value.trim() !== '' && !phoneOk(c)) e[`guardians.${i}.contacts.${j}.value`] = c.kind === 'email' ? t('students.v.email') : t('students.v.mobile');
            });
        });
        return e;
    };

    const passes = (e: Record<string, string>) => {
        if (Object.keys(e).length) return fail(e);
        setErrors({});
        return true;
    };

    /** Show the server's answer on the step it belongs to. */
    const showError = async (e: unknown) => {
        if (e instanceof HttpError && e.status === 422 && Object.keys(e.errors).length) {
            const errs = e.firstErrors;
            const first = Object.keys(errs)[0] ?? '';
            goTo(STEP_OF.find(([re]) => re.test(first))?.[1] ?? 'person');
            fail(errs);
            void dialog.alert({ title: t('students.v.fixTitle'), message: Object.values(errs).slice(0, 3).join(' '), tone: 'warning' });
        } else if (e instanceof HttpError && (e.reason === 'duplicate_cnic' || e.reason === 'duplicate_phone')) {
            goTo(e.reason === 'duplicate_cnic' ? 'person' : 'contacts');
            const ok = await checkDuplicates(person.cnic, numbers());
            if (ok) confirmed.current = true;
            else void dialog.rule({ reason: e.reason, message: e.message });
        } else if (e instanceof HttpError && e.reason) {
            void dialog.rule({ reason: e.reason, message: e.message });
        } else {
            void dialog.error(e);
        }
    };

    const create = async () => {
        const fd = new FormData();
        const payload = {
            ...person,
            branch_id: person.branch_id || null,
            contacts: contactPayload(contacts),
            guardians: guardianPayload(guardians),
            confirm_duplicates: confirmed.current,
        };
        fd.append('payload', JSON.stringify(payload));
        for (const kind of DOC_KINDS) {
            const file = docs[kind];
            if (file) fd.append(kind, file);
        }
        extra.forEach((d, i) => {
            fd.append(`documents[${i}][kind]`, d.kind);
            fd.append(`documents[${i}][file]`, d.file);
        });
        setSaving(true);
        try {
            const res = await http<Created>('POST', '/students', { body: fd });
            router.visit(res.enrol_available ? res.redirect : res.profile);
        } catch (e) {
            await showError(e);
        } finally {
            setSaving(false);
        }
    };

    /** Save from any step. Lists that were not touched are not sent, so nothing in them can be duplicated or lost. */
    const update = async () => {
        if (!student) return;
        const checks: Array<[StepKey, Record<string, string>]> = [
            ['person', personErrors()],
            ['contacts', canContacts && contactsChanged ? contactErrors() : {}],
            ['guardians', canContacts && guardiansChanged ? guardianErrors() : {}],
        ];
        const bad = checks.find(([, e]) => Object.keys(e).length > 0);
        if (bad) {
            goTo(bad[0]);
            fail(bad[1]);
            return;
        }
        setErrors({});
        setSaving(true);
        try {
            if (!(await checkDuplicates(newCnic(), contactsChanged ? newPhones() : []))) return;
            const { branch_id: _branch, ...fields } = person;
            await http('PUT', `/students/${student.uuid}`, {
                body: {
                    ...fields,
                    ...(canContacts && contactsChanged ? { contacts: contactPayload(contacts) } : {}),
                    ...(canContacts && guardiansChanged ? { guardians: guardianPayload(guardians) } : {}),
                    confirm_duplicates: confirmed.current,
                },
            });
            for (const kind of canDocuments ? DOC_KINDS : []) {
                const file = docs[kind];
                const old = stored(kind);
                if (file) {
                    const fd = new FormData();
                    fd.append('kind', kind);
                    fd.append('file', file);
                    await http('POST', `/students/${student.uuid}/documents`, { body: fd });
                } else if (file === null && old) {
                    await http('DELETE', `/students/${student.uuid}/documents/${old.id}`);
                }
            }
            for (const d of canDocuments ? extra : []) {
                const fd = new FormData();
                fd.append('kind', d.kind);
                fd.append('file', d.file);
                await http('POST', `/students/${student.uuid}/documents`, { body: fd });
                setExtra((list) => list.filter((x) => x !== d)); // saved: a retry after an error must not send it twice
            }
            toast.success(t('students.saved'));
            router.visit(`/students/${student.uuid}`);
        } catch (e) {
            await showError(e);
        } finally {
            setSaving(false);
        }
    };

    const lookup = (list: StudentOptions[keyof StudentOptions], id: string) => pick((list ?? []).find((o) => o.value === id)) || '—';
    const docTypes = options.document_types ?? [];
    const docName = (kind: string) => pick(docTypes.find((d) => d.value === kind)) || t(`students.doc.${kind}` as MessageKey);
    const missingDocs = missingDocuments(docTypes, [...DOC_KINDS.filter((k) => shownDoc(k)), ...extra.map((d) => d.kind), ...(student?.documents ?? []).map((d) => d.kind).filter((k) => !DOC_KINDS.some((x) => x === k))]);
    const filledContacts = contacts.filter((c) => c.value);
    const branchName = branchRequired ? lookup(options.branches, person.branch_id) : student?.branch?.name;

    const steps: WizardStep[] = useMemo(
        () => {
            const all: Record<StepKey, WizardStep> = {
                person: {
                    key: 'person',
                    title: t('students.wizard.person'),
                    description: t('students.wizard.personHint'),
                    validate: editing ? undefined : async () => passes(personErrors()) && (await checkDuplicates(person.cnic, [])),
                    render: () => (
                        <Card>
                            <PersonFields data={person} set={setP} errors={errors} options={options} today={today} branchRequired={branchRequired} />
                        </Card>
                    ),
                },
                contacts: {
                    key: 'contacts',
                    title: t('students.wizard.contacts'),
                    description: t('students.wizard.contactsHint'),
                    validate: editing ? undefined : async () => passes(contactErrors()) && (await checkDuplicates(person.cnic, newPhones())),
                    render: () => (
                        <Card>
                            <h2 className="mb-1 text-[17px] font-semibold text-ink">{t('students.wizard.contacts')}</h2>
                            <p className="mb-4 text-[13px] text-ink-3">{t('students.contact.help')}</p>
                            <ContactEditor value={contacts} onChange={setContacts} networks={options.networks} prefix="contacts" errors={errors} />
                        </Card>
                    ),
                },
                guardians: {
                    key: 'guardians',
                    title: t('students.wizard.guardians'),
                    description: t('students.wizard.guardiansHint'),
                    validate: editing ? undefined : () => passes(guardianErrors()),
                    render: () => (
                        <Card>
                            <h2 className="mb-1 text-[17px] font-semibold text-ink">{t('students.wizard.guardians')}</h2>
                            <p className="mb-4 text-[13px] text-ink-3">{t('students.guardian.help')}</p>
                            <GuardianEditor value={guardians} onChange={setGuardians} networks={options.networks} errors={errors} />
                        </Card>
                    ),
                },
                photo: {
                    key: 'photo',
                    title: t('students.wizard.photo'),
                    description: t('students.wizard.photoHint'),
                    render: () => (
                        <Card>
                            <div className="grid gap-8 md:grid-cols-3">
                                <CameraCapture label={docName('photo')} value={shownDoc('photo')} onChange={setDoc('photo')} shape="portrait" error={errors.photo} hint={t('students.doc.photoHint')} />
                                <CameraCapture label={docName('cnic_front')} value={shownDoc('cnic_front')} onChange={setDoc('cnic_front')} shape="document" maxPx={1400} error={errors.cnic_front} />
                                <CameraCapture label={docName('cnic_back')} value={shownDoc('cnic_back')} onChange={setDoc('cnic_back')} shape="document" maxPx={1400} error={errors.cnic_back} />
                            </div>
                            <ExtraDocuments types={docTypes} stored={student?.documents ?? []} value={extra} onChange={setExtra} errors={errors} />
                            {missingDocs.length > 0 ? <p className="mt-5 rounded-xl bg-warning-soft px-3.5 py-2.5 text-[13px] text-warning">{t('students.doc.remind', { names: missingDocs.map((m) => pick(m)).join(', ') })}</p> : null}
                            <p className="mt-6 text-[12px] text-ink-3">{t('students.doc.privacy')}</p>
                        </Card>
                    ),
                },
                review: {
                    key: 'review',
                    title: t('students.wizard.review'),
                    description: editing ? t('students.wizard.editReviewHint') : t('students.wizard.reviewHint'),
                    render: () => (
                        <div className="grid items-start gap-4 lg:grid-cols-2 2xl:grid-cols-3">
                            <Card>
                                <h2 className="mb-4 flex items-center gap-2 text-[15px] font-semibold"><UserRound className="size-4 text-ink-3" aria-hidden />{t('students.wizard.person')}</h2>
                                <DescriptionList
                                    items={[
                                        { label: t('students.person.name'), value: `${person.first_name} ${person.last_name}`.trim() },
                                        { label: t('students.person.gender'), value: t(`students.gender.${person.gender}` as MessageKey) },
                                        { label: t('students.person.dob'), value: person.dob ? formatDate(person.dob) : '—' },
                                        { label: t('students.person.cnic'), value: person.cnic ? <span className="ltr-iso">{formatCnic(person.cnic)}</span> : '—' },
                                        { label: t('students.person.admittedOn'), value: formatDate(person.admitted_on) },
                                        ...(branchName ? [{ label: t('students.person.branch'), value: branchName }] : []),
                                        { label: t('students.person.qualification'), value: lookup(options.qualifications, person.qualification_id) },
                                        { label: t('students.person.district'), value: lookup(options.districts, person.district_id) },
                                    ]}
                                />
                            </Card>
                            {canContacts ? (
                                <Card>
                                    <h2 className="mb-4 flex items-center gap-2 text-[15px] font-semibold"><Phone className="size-4 text-ink-3" aria-hidden />{t('students.wizard.contacts')}</h2>
                                    <ul className="flex flex-col gap-2 text-[14px]">
                                        {filledContacts.map((c) => (
                                            <li key={c.key} className="flex flex-wrap items-center gap-2">
                                                <span className="ltr-iso font-medium">{c.kind === 'email' ? c.value : formatPhone(c.value)}</span>
                                                {c.is_primary ? <span className="text-[12px] text-accent">{t('students.contact.primary')}</span> : null}
                                                <span className="text-[12px] text-ink-3">{[c.sms_opt_in && 'SMS', c.whatsapp_opt_in && 'WhatsApp', c.email_opt_in && t('students.contact.email')].filter(Boolean).join(' · ')}</span>
                                            </li>
                                        ))}
                                    </ul>
                                    <h2 className="mt-6 mb-3 flex items-center gap-2 text-[15px] font-semibold"><Users className="size-4 text-ink-3" aria-hidden />{t('students.wizard.guardians')}</h2>
                                    {guardians.length === 0 ? <p className="text-[13px] text-ink-3">{t('students.guardian.none')}</p> : (
                                        <ul className="flex flex-col gap-1 text-[14px]">
                                            {guardians.map((g) => <li key={g.key}>{g.name} <span className="text-ink-3">({t(`students.rel.${g.relationship}` as MessageKey)})</span></li>)}
                                        </ul>
                                    )}
                                </Card>
                            ) : null}
                            {canDocuments ? (
                                <Card>
                                    <h2 className="mb-3 flex items-center gap-2 text-[15px] font-semibold"><Camera className="size-4 text-ink-3" aria-hidden />{t('students.wizard.photo')}</h2>
                                    <p className="flex flex-wrap gap-3 text-[13px] text-ink-2">
                                        {([['photo', UserRound], ['cnic_front', IdCard], ['cnic_back', CreditCard]] as const).map(([kind, Icon]) => (
                                            <span key={kind} className="inline-flex items-center gap-1"><Icon className="size-3.5" aria-hidden />{docName(kind)}: {shownDoc(kind) ? t('students.doc.added') : t('students.doc.missing')}</span>
                                        ))}
                                        {extra.map((d) => <span key={d.key}>{docName(d.kind)}: {t('students.doc.added')}</span>)}
                                    </p>
                                    {missingDocs.length > 0 ? <p className="mt-3 text-[13px] text-warning">{t('students.doc.remind', { names: missingDocs.map((m) => pick(m)).join(', ') })}</p> : null}
                                </Card>
                            ) : null}
                        </div>
                    ),
                },
            };
            return stepKeys.map((k) => all[k]);
        },
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [person, contacts, guardians, docs, extra, errors, options, canContacts, canDocuments, t],
    );

    return (
        <>
            <Wizard
                steps={steps}
                step={step}
                onStepChange={setStep}
                onFinish={editing ? update : create}
                busy={saving}
                free={editing}
                finishLabel={editing ? t('students.saveChanges') : t('students.wizard.finish')}
                onCancel={() => router.visit(student ? `/students/${student.uuid}` : '/students')}
            />
            <DuplicateModal
                open={dups !== null}
                matches={dups?.matches ?? []}
                onClose={() => {
                    dups?.resolve(false);
                    setDups(null);
                }}
                onContinue={() => {
                    confirmed.current = true;
                    dups?.resolve(true);
                    setDups(null);
                }}
            />
        </>
    );
}
