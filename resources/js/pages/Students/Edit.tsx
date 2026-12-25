import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';
import { StudentWizard } from '@/components/students/StudentWizard';
import type { StudentDetail, StudentOptions } from '@/components/students/types';

interface Props {
    student: StudentDetail;
    options: StudentOptions;
    today: string;
    can: { contacts: boolean; documents: boolean };
}

/** The same steps as New admission, prefilled. Any step can be opened and saved; status and branch have their own flows. */
export default function StudentsEdit({ student, options, today, can }: Props) {
    const { t } = useT();
    return (
        <AppLayout title={t('students.editTitle')} subtitle={`${student.name} · ${student.admission_no}`} backHref={`/students/${student.uuid}`}
            crumbs={[{ label: t('students.title'), href: '/students' }, { label: student.name, href: `/students/${student.uuid}` }, { label: t('common.edit') }]}>
            <StudentWizard student={student} options={options} today={today} canContacts={can.contacts} canDocuments={can.documents} />
        </AppLayout>
    );
}
