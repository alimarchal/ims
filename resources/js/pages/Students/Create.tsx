import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import { StudentWizard, type AdmissionPrefill } from '@/components/students/StudentWizard';
import type { StudentOptions } from '@/components/students/types';

interface Props {
    options: StudentOptions;
    branch_required: boolean;
    today: string;
    prefill: AdmissionPrefill | null;
}

/** Admission wizard. Ends at the enrolment screen (billing). */
export default function StudentsCreate({ options, branch_required, today, prefill }: Props) {
    const { t } = useT();
    return (
        <AppLayout title={t('students.new')} subtitle={t('students.newHint')} backHref="/students" crumbs={[{ label: t('students.title'), href: '/students' }, { label: t('students.new') }]}>
            <StudentWizard key={prefill?.lead ?? 'new'} prefill={prefill} options={options} today={today} branchRequired={branch_required} />
        </AppLayout>
    );
}
