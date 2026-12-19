import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Camera, CreditCard, IdCard, Phone, UserRound, Users } from 'lucide-react';
import { Card, DescriptionList, Wizard, useDialog, type WizardStep } from '@/components/ui';
import { CameraCapture, focusFirstError } from '@/components/form';
import AppLayout from '@/layouts/AppLayout';
import { formatCnic, formatDate, formatPhone } from '@/lib/format';
import { HttpError, http } from '@/lib/http';
import { useT, type MessageKey } from '@/lib/i18n';
import { ContactEditor } from '@/components/students/ContactEditor';
import { DuplicateModal } from '@/components/students/DuplicateModal';
import { GuardianEditor } from '@/components/students/GuardianEditor';
import { PersonFields, emptyPerson, type PersonData } from '@/components/students/PersonFields';
import { blankContact, contactPayload, guardianPayload, type ContactDraft, type DuplicateMatch, type GuardianDraft, type StudentOptions } from '@/components/students/types';

interface Props {
    options: StudentOptions;
    branch_required: boolean;
    today: string;
}

interface Created {
    uuid: string;
    admission_no: string;
    profile: string;
    redirect: string;
    enrol_available: boolean;
}

const STEP_OF: Array<[RegExp, number]> = [[/^contacts/, 1], [/^guardians/, 2], [/^(photo|cnic_front|cnic_back)$/, 3]];

/** Admission wizard: person -> contacts -> guardians -> photo & CNIC -> review. Ends at the enrolment screen (billing). */
export default function StudentsCreate({ options, branch_required, today }: Props) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const [step, setStep] = useState(0);
    const [person, setPerson] = useState<PersonData>(() => emptyPerson(today));
    const [contacts, setContacts] = useState<ContactDraft[]>(() => [blankContact('mobile', true)]);
    const [guardians, setGuardians] = useState<GuardianDraft[]>([]);
    const [photo, setPhoto] = useState<File | null>(null);
    const [cnicFront, setCnicFront] = useState<File | null>(null);
    const [cnicBack, setCnicBack] = useState<File | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [saving, setSaving] = useState(false);
    const [dups, setDups] = useState<{ matches: DuplicateMatch[]; resolve: (ok: boolean) => void } | null>(null);
    const [confirmed, setConfirmed] = useState(false);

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
            const res = await http<{ matches: DuplicateMatch[] }>('POST', '/students/check-duplicates', { body: { cnic: cnic || null, phones } });
            const relevant = confirmed ? res.matches.filter((m) => m.match === 'cnic') : res.matches;
            if (relevant.length === 0) return true;
            return await new Promise<boolean>((resolve) => setDups({ matches: relevant, resolve }));
        } catch (e) {
            void dialog.error(e);
            return false;
        }
    };

    const validatePerson = async (): Promise<boolean> => {
        const e: Record<string, string> = {};
        if (!person.first_name.trim()) e.first_name = t('students.v.required');
        if (person.cnic && person.cnic.length !== 13) e.cnic = t('students.v.cnic');
        if (!person.admitted_on) e.admitted_on = t('students.v.required');
        if (person.dob && person.admitted_on && person.dob >= person.admitted_on) e.dob = t('students.v.dob');
        if (branch_required && !person.branch_id) e.branch_id = t('students.v.required');
        if (Object.keys(e).length) return fail(e);
        setErrors({});
        return checkDuplicates(person.cnic, []);
    };

    const phoneOk = (c: ContactDraft) => (c.kind === 'email' ? /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(c.value) : c.kind === 'mobile' ? /^\+923\d{9}$/.test(c.value) : /^\+92[2-9]\d{8,9}$/.test(c.value));

    const validateContacts = async (): Promise<boolean> => {
        const e: Record<string, string> = {};
        const filled = contacts.filter((c) => c.value.trim() !== '');
        contacts.forEach((c, i) => {
            if (c.value.trim() !== '' && !phoneOk(c)) e[`contacts.${i}.value`] = c.kind === 'mobile' ? t('students.v.mobile') : c.kind === 'email' ? t('students.v.email') : t('students.v.landline');
        });
        if (filled.length === 0) e['contacts.0.value'] = t('students.v.oneContact');
        if (Object.keys(e).length) return fail(e);
        setErrors({});
        return checkDuplicates(person.cnic, filled.filter((c) => c.kind === 'mobile').map((c) => c.value));
    };

    const validateGuardians = (): boolean => {
        const e: Record<string, string> = {};
        guardians.forEach((g, i) => {
            if (!g.name.trim()) e[`guardians.${i}.name`] = t('students.v.required');
            if (g.cnic && g.cnic.length !== 13) e[`guardians.${i}.cnic`] = t('students.v.cnic');
            g.contacts.forEach((c, j) => {
                if (c.value.trim() !== '' && !phoneOk(c)) e[`guardians.${i}.contacts.${j}.value`] = c.kind === 'email' ? t('students.v.email') : t('students.v.mobile');
            });
        });
        if (Object.keys(e).length) return fail(e);
        setErrors({});
        return true;
    };

    const save = async () => {
        const fd = new FormData();
        const payload = {
            ...person,
            branch_id: person.branch_id || null,
            contacts: contactPayload(contacts),
            guardians: guardianPayload(guardians),
            confirm_duplicates: confirmed,
        };
        fd.append('payload', JSON.stringify(payload));
        if (photo) fd.append('photo', photo);
        if (cnicFront) fd.append('cnic_front', cnicFront);
        if (cnicBack) fd.append('cnic_back', cnicBack);
        setSaving(true);
        try {
            const res = await http<Created>('POST', '/students', { body: fd });
            router.visit(res.enrol_available ? res.redirect : res.profile);
        } catch (e) {
            if (e instanceof HttpError && e.status === 422 && Object.keys(e.errors).length) {
                const errs = e.firstErrors;
                const first = Object.keys(errs)[0] ?? '';
                setStep(STEP_OF.find(([re]) => re.test(first))?.[1] ?? 0);
                fail(errs);
                void dialog.alert({ title: t('students.v.fixTitle'), message: Object.values(errs).slice(0, 3).join(' '), tone: 'warning' });
            } else if (e instanceof HttpError && (e.reason === 'duplicate_cnic' || e.reason === 'duplicate_phone')) {
                setStep(e.reason === 'duplicate_cnic' ? 0 : 1);
                const ok = await checkDuplicates(person.cnic, contactPayload(contacts).filter((c) => c.kind === 'mobile').map((c) => c.value));
                if (!ok) void dialog.rule({ reason: e.reason, message: e.message });
            } else if (e instanceof HttpError && e.reason) {
                void dialog.rule({ reason: e.reason, message: e.message });
            } else {
                void dialog.error(e);
            }
        } finally {
            setSaving(false);
        }
    };

    const lookup = (list: StudentOptions[keyof StudentOptions], id: string) => pick((list ?? []).find((o) => o.value === id)) || '—';
    const filledContacts = contacts.filter((c) => c.value);

    const steps: WizardStep[] = useMemo(
        () => [
            {
                key: 'person',
                title: t('students.wizard.person'),
                description: t('students.wizard.personHint'),
                validate: validatePerson,
                render: () => (
                    <Card>
                        <PersonFields data={person} set={setP} errors={errors} options={options} today={today} branchRequired={branch_required} />
                    </Card>
                ),
            },
            {
                key: 'contacts',
                title: t('students.wizard.contacts'),
                description: t('students.wizard.contactsHint'),
                validate: validateContacts,
                render: () => (
                    <Card>
                        <h2 className="mb-1 text-[17px] font-semibold text-ink">{t('students.wizard.contacts')}</h2>
                        <p className="mb-4 text-[13px] text-ink-3">{t('students.contact.help')}</p>
                        <ContactEditor value={contacts} onChange={setContacts} networks={options.networks} prefix="contacts" errors={errors} />
                    </Card>
                ),
            },
            {
                key: 'guardians',
                title: t('students.wizard.guardians'),
                description: t('students.wizard.guardiansHint'),
                validate: validateGuardians,
                render: () => (
                    <Card>
                        <h2 className="mb-1 text-[17px] font-semibold text-ink">{t('students.wizard.guardians')}</h2>
                        <p className="mb-4 text-[13px] text-ink-3">{t('students.guardian.help')}</p>
                        <GuardianEditor value={guardians} onChange={setGuardians} networks={options.networks} errors={errors} />
                    </Card>
                ),
            },
            {
                key: 'photo',
                title: t('students.wizard.photo'),
                description: t('students.wizard.photoHint'),
                render: () => (
                    <Card>
                        <div className="grid gap-8 md:grid-cols-3">
                            <CameraCapture label={t('students.doc.photo')} value={photo} onChange={setPhoto} shape="portrait" error={errors.photo} hint={t('students.doc.photoHint')} />
                            <CameraCapture label={t('students.doc.cnic_front')} value={cnicFront} onChange={setCnicFront} shape="document" maxPx={1400} error={errors.cnic_front} />
                            <CameraCapture label={t('students.doc.cnic_back')} value={cnicBack} onChange={setCnicBack} shape="document" maxPx={1400} error={errors.cnic_back} />
                        </div>
                        <p className="mt-6 text-[12px] text-ink-3">{t('students.doc.privacy')}</p>
                    </Card>
                ),
            },
            {
                key: 'review',
                title: t('students.wizard.review'),
                description: t('students.wizard.reviewHint'),
                render: () => (
                    <div className="grid gap-4 lg:grid-cols-2">
                        <Card>
                            <h2 className="mb-4 flex items-center gap-2 text-[15px] font-semibold"><UserRound className="size-4 text-ink-3" aria-hidden />{t('students.wizard.person')}</h2>
                            <DescriptionList
                                items={[
                                    { label: t('students.person.name'), value: `${person.first_name} ${person.last_name}`.trim() },
                                    { label: t('students.person.gender'), value: t(`students.gender.${person.gender}` as MessageKey) },
                                    { label: t('students.person.dob'), value: person.dob ? formatDate(person.dob) : '—' },
                                    { label: t('students.person.cnic'), value: person.cnic ? <span className="ltr-iso">{formatCnic(person.cnic)}</span> : '—' },
                                    { label: t('students.person.admittedOn'), value: formatDate(person.admitted_on) },
                                    ...(branch_required ? [{ label: t('students.person.branch'), value: lookup(options.branches, person.branch_id) }] : []),
                                    { label: t('students.person.qualification'), value: lookup(options.qualifications, person.qualification_id) },
                                    { label: t('students.person.district'), value: lookup(options.districts, person.district_id) },
                                ]}
                            />
                        </Card>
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
                            <h2 className="mt-6 mb-3 flex items-center gap-2 text-[15px] font-semibold"><Camera className="size-4 text-ink-3" aria-hidden />{t('students.wizard.photo')}</h2>
                            <p className="flex flex-wrap gap-3 text-[13px] text-ink-2">
                                <span className="inline-flex items-center gap-1"><UserRound className="size-3.5" aria-hidden />{photo ? t('students.doc.added') : t('students.doc.missing')}</span>
                                <span className="inline-flex items-center gap-1"><IdCard className="size-3.5" aria-hidden />{cnicFront ? t('students.doc.added') : t('students.doc.missing')}</span>
                                <span className="inline-flex items-center gap-1"><CreditCard className="size-3.5" aria-hidden />{cnicBack ? t('students.doc.added') : t('students.doc.missing')}</span>
                            </p>
                        </Card>
                    </div>
                ),
            },
        ],
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [person, contacts, guardians, photo, cnicFront, cnicBack, errors, options, confirmed, t],
    );

    return (
        <AppLayout title={t('students.new')} subtitle={t('students.newHint')} backHref="/students" crumbs={[{ label: t('students.title'), href: '/students' }, { label: t('students.new') }]}>
            <Wizard steps={steps} step={step} onStepChange={setStep} onFinish={save} busy={saving} finishLabel={t('students.wizard.finish')} onCancel={() => router.visit('/students')} />
            <DuplicateModal
                open={dups !== null}
                matches={dups?.matches ?? []}
                onClose={() => {
                    dups?.resolve(false);
                    setDups(null);
                }}
                onContinue={() => {
                    setConfirmed(true);
                    dups?.resolve(true);
                    setDups(null);
                }}
            />
        </AppLayout>
    );
}
