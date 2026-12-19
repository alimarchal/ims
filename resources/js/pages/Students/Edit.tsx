import { useForm } from '@inertiajs/react';
import { Button, Card, LinkButton } from '@/components/ui';
import { FormActions } from '@/components/form';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import { PersonFields, type PersonData } from '@/components/students/PersonFields';
import type { StudentDetail, StudentOptions } from '@/components/students/types';

interface Props {
    student: StudentDetail;
    options: StudentOptions;
    today: string;
}

/** Person + background fields. Contacts and guardians are edited from the profile (side sheets); status and branch have their own flows. */
export default function StudentsEdit({ student, options, today }: Props) {
    const { t } = useT();
    const form = useForm<PersonData>({
        first_name: student.first_name,
        last_name: student.last_name ?? '',
        gender: student.gender,
        dob: student.dob ?? '',
        cnic: student.cnic ?? '',
        admitted_on: student.admitted_on,
        branch_id: student.branch?.id ?? '',
        qualification_id: student.qualification?.id ?? '',
        district_id: student.district?.id ?? '',
        blood_group_id: student.blood_group?.id ?? '',
        address: student.address ?? '',
        admission_type_id: student.admission_type?.id ?? '',
        computer_knowledge_id: student.computer_knowledge?.id ?? '',
        referral_source_id: student.referral_source?.id ?? '',
        certification_required_id: student.certification_required?.id ?? '',
        applied_program_ids: student.applied_program_ids ?? [],
    });
    const submit = () => {
        form.transform(({ branch_id: _b, ...d }) => d);
        form.put(`/students/${student.uuid}`, { preserveScroll: true });
    };
    return (
        <AppLayout title={t('students.editTitle')} subtitle={`${student.name} · ${student.admission_no}`} backHref={`/students/${student.uuid}`} narrow
            crumbs={[{ label: t('students.title'), href: '/students' }, { label: student.name, href: `/students/${student.uuid}` }, { label: t('common.edit') }]}>
            <form noValidate onSubmit={(e) => { e.preventDefault(); submit(); }} className="flex flex-col gap-5">
                <Card>
                    <PersonFields data={form.data} set={(k, v) => form.setData((d) => ({ ...d, [k]: v }))} errors={form.errors as Record<string, string>} options={options} today={today} />
                </Card>
                <FormActions>
                    <LinkButton href={`/students/${student.uuid}`}>{t('common.cancel')}</LinkButton>
                    <Button type="submit" variant="primary" loading={form.processing}>{t('common.save')}</Button>
                </FormActions>
            </form>
        </AppLayout>
    );
}
