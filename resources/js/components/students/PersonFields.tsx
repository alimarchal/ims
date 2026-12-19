import { Checkbox, Input, SegmentedControl, Select, Textarea } from '@/components/ui';
import { CnicInput, DateInput, FormSection, FullRow } from '@/components/form';
import { useT } from '@/lib/i18n';
import type { Opt, StudentOptions } from '@/components/students/types';

export interface PersonData {
    first_name: string;
    last_name: string;
    gender: 'male' | 'female' | 'other';
    dob: string;
    cnic: string;
    admitted_on: string;
    branch_id: string;
    qualification_id: string;
    district_id: string;
    blood_group_id: string;
    address: string;
    admission_type_id: string;
    computer_knowledge_id: string;
    referral_source_id: string;
    certification_required_id: string;
    /** Legacy "Applied for" ticks (interest; enrolments are made separately). */
    applied_program_ids: string[];
}

export const emptyPerson = (today: string): PersonData => ({
    first_name: '', last_name: '', gender: 'male', dob: '', cnic: '', admitted_on: today, branch_id: '', qualification_id: '', district_id: '',
    blood_group_id: '', address: '', admission_type_id: '', computer_knowledge_id: '', referral_source_id: '',
    certification_required_id: '', applied_program_ids: [],
});

interface Props {
    data: PersonData;
    set: <K extends keyof PersonData>(key: K, value: PersonData[K]) => void;
    errors: Record<string, string>;
    options: StudentOptions;
    today: string;
    branchRequired?: boolean;
    /** Which part to render (the wizard shows both; the edit page too). */
    part?: 'identity' | 'background' | 'all';
}

/** Person + legacy background fields (qualification, district, blood group, computer knowledge, admission type, referral source). */
export function PersonFields({ data, set, errors, options, today, branchRequired, part = 'all' }: Props) {
    const { t, pick } = useT();
    const opts = (list: Opt[]) => list.map((o) => ({ value: o.value, label: pick(o) }));
    return (
        <div className="flex flex-col gap-8">
            {part !== 'background' ? (
                <FormSection title={t('students.person.identity')} description={t('students.person.identityHint')}>
                    <Input label={t('students.person.firstName')} value={data.first_name} required maxLength={60} autoComplete="off" error={errors.first_name} onChange={(e) => set('first_name', e.target.value)} data-autofocus />
                    <Input label={t('students.person.lastName')} value={data.last_name} maxLength={60} autoComplete="off" error={errors.last_name} onChange={(e) => set('last_name', e.target.value)} />
                    <div className="flex flex-col gap-1.5">
                        <span className="text-[13px] font-medium text-ink-2">{t('students.person.gender')}</span>
                        <SegmentedControl
                            label={t('students.person.gender')}
                            value={data.gender}
                            onChange={(v) => set('gender', v)}
                            className="self-start"
                            options={[
                                { value: 'male', label: t('students.gender.male') },
                                { value: 'female', label: t('students.gender.female') },
                                { value: 'other', label: t('students.gender.other') },
                            ]}
                        />
                        {errors.gender ? <p className="text-[12px] text-danger">{errors.gender}</p> : null}
                    </div>
                    <DateInput label={t('students.person.dob')} value={data.dob} max={today} error={errors.dob} onChange={(v) => set('dob', v)} />
                    <CnicInput bForm label={t('students.person.cnic')} hint={t('students.person.cnicHint')} value={data.cnic} error={errors.cnic} onChange={(v) => set('cnic', v)} />
                    <DateInput label={t('students.person.admittedOn')} value={data.admitted_on} required error={errors.admitted_on} onChange={(v) => set('admitted_on', v)} />
                    {branchRequired ? (
                        <Select label={t('students.person.branch')} value={data.branch_id} required placeholder={t('students.choose')} options={opts(options.branches)} error={errors.branch_id} onChange={(e) => set('branch_id', e.target.value)} />
                    ) : null}
                </FormSection>
            ) : null}
            {part !== 'identity' ? (
                <FormSection title={t('students.person.background')} description={t('students.person.backgroundHint')}>
                    <Select label={t('students.person.qualification')} value={data.qualification_id} placeholder={t('students.choose')} options={opts(options.qualifications)} error={errors.qualification_id} onChange={(e) => set('qualification_id', e.target.value)} />
                    <Select label={t('students.person.district')} value={data.district_id} placeholder={t('students.choose')} options={opts(options.districts)} error={errors.district_id} onChange={(e) => set('district_id', e.target.value)} />
                    <Select label={t('students.person.bloodGroup')} value={data.blood_group_id} placeholder={t('students.choose')} options={opts(options.blood_groups)} error={errors.blood_group_id} onChange={(e) => set('blood_group_id', e.target.value)} />
                    <Select label={t('students.person.computerKnowledge')} value={data.computer_knowledge_id} placeholder={t('students.choose')} options={opts(options.computer_knowledge)} error={errors.computer_knowledge_id} onChange={(e) => set('computer_knowledge_id', e.target.value)} />
                    <Select label={t('students.person.admissionType')} value={data.admission_type_id} placeholder={t('students.choose')} options={opts(options.admission_types)} error={errors.admission_type_id} onChange={(e) => set('admission_type_id', e.target.value)} />
                    {options.certification_required?.length ? (
                        <Select label={t('students.person.certificationRequired')} value={data.certification_required_id} placeholder={t('students.choose')} options={opts(options.certification_required)} error={errors.certification_required_id} onChange={(e) => set('certification_required_id', e.target.value)} />
                    ) : null}
                    <Select label={t('students.person.referral')} value={data.referral_source_id} placeholder={t('students.choose')} options={opts(options.referral_sources)} error={errors.referral_source_id} onChange={(e) => set('referral_source_id', e.target.value)} />
                    {options.programs?.length ? (
                        <FullRow>
                            <fieldset>
                                <legend className="mb-1.5 text-[13px] font-medium text-ink-2">{t('students.person.appliedFor')}</legend>
                                <p className="mb-2 text-[12px] text-ink-3">{t('students.person.appliedForHint')}</p>
                                <div className="grid gap-x-4 gap-y-1 sm:grid-cols-2 lg:grid-cols-3" data-testid="applied-for">
                                    {options.programs.map((p) => (
                                        <Checkbox key={p.value} label={pick(p)} checked={data.applied_program_ids.includes(p.value)}
                                            onChange={(e) => set('applied_program_ids', e.target.checked ? [...data.applied_program_ids, p.value] : data.applied_program_ids.filter((x) => x !== p.value))} />
                                    ))}
                                </div>
                            </fieldset>
                        </FullRow>
                    ) : null}
                    <FullRow>
                        <Textarea label={t('students.person.address')} value={data.address} maxLength={255} rows={2} error={errors.address} onChange={(e) => set('address', e.target.value)} />
                    </FullRow>
                </FormSection>
            ) : null}
        </div>
    );
}
