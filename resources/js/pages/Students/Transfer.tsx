import { useState } from 'react';
import { router } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, Building2 } from 'lucide-react';
import { Card, DescriptionList, RadioGroup, Textarea, Wizard, type WizardStep } from '@/components/ui';
import { DateInput, focusFirstError } from '@/components/form';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface BranchRow {
    id: string;
    name: string;
    code: string;
    city: string | null;
    address: string | null;
    current: boolean;
}

interface Props {
    student: { uuid: string; name: string; admission_no: string; admitted_on: string; branch: { id: string; name: string; code: string }; open_enrolments: number };
    branches: BranchRow[];
    today: string;
}

/** Branch transfer: 1 choose branch, 2 date + reason, 3 review & confirm. */
export default function StudentsTransfer({ student, branches, today }: Props) {
    const { t } = useT();
    const [to, setTo] = useState('');
    const [date, setDate] = useState(today);
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const target = branches.find((b) => b.id === to);
    const choices = branches.filter((b) => !b.current);

    const fail = (e: Record<string, string>) => {
        setErrors(e);
        focusFirstError();
        return false;
    };
    const steps: WizardStep[] = [
        {
            key: 'branch',
            title: t('students.transfer.step1'),
            validate: () => (to ? true : fail({ to_branch_id: t('students.transfer.pick') })),
            render: () => (
                <Card>
                    <p className="mb-4 text-[14px] text-ink-2">{t('students.transfer.from', { branch: student.branch.name })}</p>
                    {choices.length === 0 ? <p className="text-[14px] text-ink-3">{t('students.transfer.noBranches')}</p> : (
                        <RadioGroup label={t('students.transfer.to')} variant="cards" columns={3} value={to} onChange={setTo} error={errors.to_branch_id}
                            options={choices.map((b) => ({ value: b.id, label: b.name, description: [b.code, b.city, b.address].filter(Boolean).join(' · '), icon: <Building2 className="size-5" aria-hidden /> }))} />
                    )}
                </Card>
            ),
        },
        {
            key: 'details',
            title: t('students.transfer.step2'),
            validate: () => {
                const e: Record<string, string> = {};
                if (!date) e.effective_on = t('students.v.required');
                else if (date > today) e.effective_on = t('students.transfer.noFuture');
                else if (date < student.admitted_on) e.effective_on = t('students.transfer.beforeAdmission');
                if (reason.trim().length < 3) e.reason = t('students.transfer.reasonRequired');
                return Object.keys(e).length ? fail(e) : true;
            },
            render: () => (
                <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem] xl:items-start">
                <Card>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <DateInput label={t('students.transfer.effective')} value={date} min={student.admitted_on} max={today} required error={errors.effective_on} onChange={setDate} />
                        <div className="sm:col-span-2">
                            <Textarea label={t('students.transfer.reason')} value={reason} rows={3} maxLength={255} required error={errors.reason} onChange={(e) => setReason(e.target.value)} />
                        </div>
                    </div>
                </Card>
                <Card>
                    <DescriptionList columns={1} items={[
                        { label: t('students.col.name'), value: `${student.name} (${student.admission_no})` },
                        { label: t('students.transfer.to'), value: `${student.branch.name} → ${target?.name ?? ''}` },
                    ]} />
                </Card>
                </div>
            ),
        },
        {
            key: 'review',
            title: t('students.transfer.step3'),
            render: () => (
                <Card>
                    <div className="mb-5 flex flex-wrap items-center gap-3 text-[17px] font-semibold">
                        <span>{student.branch.name}</span>
                        <ArrowRight className="size-5 text-ink-3 rtl:rotate-180" aria-hidden />
                        <span className="text-accent">{target?.name}</span>
                    </div>
                    <DescriptionList items={[
                        { label: t('students.col.name'), value: `${student.name} (${student.admission_no})` },
                        { label: t('students.transfer.effective'), value: formatDate(date) },
                        { label: t('students.transfer.reason'), value: reason },
                    ]} />
                    {student.open_enrolments > 0 ? (
                        <p className="mt-5 flex gap-2 rounded-xl bg-warning-soft px-3 py-2.5 text-[13px] text-warning">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0" aria-hidden />
                            {t('students.transfer.openEnrolments', { n: student.open_enrolments })}
                        </p>
                    ) : null}
                </Card>
            ),
        },
    ];

    const submit = () => {
        router.post(`/students/${student.uuid}/transfer`, { to_branch_id: to, effective_on: date, reason }, {
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onError: (e) => setErrors(e as Record<string, string>),
        });
    };

    return (
        <AppLayout title={t('students.transfer.title')} subtitle={`${student.name} · ${student.admission_no}`} backHref={`/students/${student.uuid}`}
            crumbs={[{ label: t('students.title'), href: '/students' }, { label: student.name, href: `/students/${student.uuid}` }, { label: t('students.transfer.title') }]}>
            <Wizard steps={steps} onFinish={submit} busy={busy} finishLabel={t('students.transfer.confirm')} onCancel={() => router.visit(`/students/${student.uuid}`)} />
        </AppLayout>
    );
}
