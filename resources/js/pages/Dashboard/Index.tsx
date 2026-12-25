import { Banknote, CalendarPlus, CircleAlert, GraduationCap, HandCoins, Receipt, UserPlus, Users, Wallet, Award, Percent, Undo2, BookOpen } from 'lucide-react';
import type { ComponentProps } from 'react';
import { usePage } from '@inertiajs/react';
import { Stat as KitStat } from '@/components/ui';
import { Can } from '@/lib/permissions';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { compactMoney } from '@/components/dashboard/format';
import { GlobalSearchBox } from '@/components/dashboard/GlobalSearchBox';
import {
    AdmissionsTrend, AgeingCard, AiInsightsCard, BranchTable, ClassesCard, DistrictCard, DuesCard, FeesChart, GenderAgeCard, MethodCard,
    NewReturningCard, OccupancyCard, StudentsStatusCard, TopCard, UpcomingCard, monthStart, rq, num, useMethodLabel,
} from '@/components/dashboard/sections';
import { ChartCard, useReportHref } from '@/components/dashboard/ChartCard';
import { HBarChart } from '@/components/dashboard/charts/HBarChart';
import type { DashboardData } from '@/components/dashboard/types';
import type { SharedProps } from '@/types/core';

const GRID = 'grid gap-4 sm:grid-cols-2 xl:grid-cols-4';
const CARDS = 'mt-4 grid gap-4 lg:grid-cols-2 2xl:grid-cols-3 [&>*]:min-w-0';

function Stat(props: ComponentProps<typeof KitStat>) {
    return <KitStat {...props} href={useReportHref(props.href)} />;
}

export default function DashboardIndex({ dashboard: d, ai }: { dashboard: DashboardData; ai: boolean }) {
    const { t, locale } = useT();
    const branch = usePage<SharedProps>().props.branch.current;
    // head office with one branch chosen sees that branch only
    const subtitle = d.kind === 'owner' && branch ? t('dashboard.subtitle.branch', { name: branch.name }) : t(`dashboard.subtitle.${d.kind}` as const);

    return (
        <AppLayout title={t('dashboard.title')} subtitle={`${subtitle} · ${formatDate(d.today)}`}>
            <Can perm="search.use">
                <GlobalSearchBox className="mb-4 max-w-xl" />
            </Can>
            {d.kind === 'owner' || d.kind === 'manager' ? <Management d={d} ai={ai} /> : null}
            {d.kind === 'accountant' ? <Accountant d={d} /> : null}
            {d.kind === 'reception' ? <Reception d={d} /> : null}
            {d.kind === 'teacher' ? <Teacher d={d} /> : null}
            <p className="mt-6 text-center text-[12px] text-ink-3" data-locale={locale}>{t('dashboard.updated', { time: formatDate(d.generated_at, true) })}</p>
        </AppLayout>
    );
}

function Management({ d, ai }: { d: DashboardData; ai: boolean }) {
    const { t } = useT();
    const k = d.kpis;
    const m0 = num(k.admissions_month);
    const m1 = num(k.admissions_prev_month);
    const delta = m1 > 0 ? `${m0 >= m1 ? '+' : '-'}${Math.abs(Math.round(((m0 - m1) / m1) * 100))}%` : undefined;
    const from = monthStart(d.today);
    return (
        <>
            <div className={GRID}>
                <Stat label={t('dashboard.kpi.active')} value={formatNumber(num(k.active_students))} hint={t('dashboard.kpi.ofTotal', { n: formatNumber(num(k.total_students)) })} icon={<Users className="size-5" aria-hidden />} href="/students?filter[status]=active" />
                <Stat label={t('dashboard.kpi.admissionsMonth')} value={formatNumber(m0)} delta={delta} hint={t('dashboard.kpi.today', { n: formatNumber(num(k.admissions_today)) })} tone="success" icon={<UserPlus className="size-5" aria-hidden />} href={rq('admissions', { from, to: d.today })} />
                <Stat label={t('dashboard.kpi.collectedMonth')} value={compactMoney(k.collected_month)} hint={t('dashboard.kpi.dueOf', { amount: compactMoney(k.due_month) })} tone="success" icon={<Wallet className="size-5" aria-hidden />} href={rq('fee-collection', { from, to: d.today })} />
                <Stat label={t('dashboard.kpi.overdue')} value={compactMoney(k.overdue_amount)} hint={t('dashboard.kpi.invoices', { n: formatNumber(num(k.overdue_count)) })} tone="danger" icon={<CircleAlert className="size-5" aria-hidden />} href="/reports/defaulters" />
                <Stat label={t('dashboard.kpi.collectedToday')} value={compactMoney(k.collected_today)} tone="accent" icon={<Banknote className="size-5" aria-hidden />} href={rq('fee-collection', { from: d.today, to: d.today })} />
                <Stat label={t('dashboard.kpi.receivable')} value={compactMoney(k.receivable)} tone="warning" icon={<HandCoins className="size-5" aria-hidden />} href="/reports/defaulters" />
                <Stat label={t('dashboard.kpi.year')} value={compactMoney(k.collected_year)} hint={t('dashboard.kpi.dueOf', { amount: compactMoney(k.due_year) })} tone="info" icon={<Receipt className="size-5" aria-hidden />} href={rq('fee-collection', { group: 'day' })} />
                <Stat label={t('dashboard.kpi.certificates')} value={formatNumber(num(k.certificates_total))} hint={t('dashboard.kpi.thisMonth', { n: formatNumber(num(k.certificates_month)) })} tone="neutral" icon={<Award className="size-5" aria-hidden />} href="/certificates" />
            </div>
            <div className={CARDS}>
                {d.admissions ? <AdmissionsTrend data={d.admissions} /> : null}
                {d.fees ? <FeesChart months={d.fees.months} /> : null}
                {d.ageing ? <AgeingCard buckets={d.ageing} total={String(k.receivable)} /> : null}
                {d.today_by_method ? <MethodCard rows={d.today_by_method} title={t('dashboard.collection.today')} /> : null}
                {d.branches ? <BranchTable rows={d.branches} /> : null}
                {d.students ? <StudentsStatusCard s={d.students} /> : null}
                {d.students ? <GenderAgeCard s={d.students} /> : null}
                {d.students ? <DistrictCard s={d.students} /> : null}
                {d.new_returning ? <NewReturningCard nr={d.new_returning} /> : null}
                {d.top_programs ? <TopCard title={t('dashboard.top.programs')} rows={d.top_programs} /> : null}
                {d.top_courses ? <TopCard title={t('dashboard.top.courses')} rows={d.top_courses} /> : null}
                {d.occupancy ? <OccupancyCard occ={d.occupancy} /> : null}
                {d.upcoming ? <UpcomingCard up={d.upcoming} /> : null}
                {ai ? <AiInsightsCard /> : null}
            </div>
        </>
    );
}

function Accountant({ d }: { d: DashboardData }) {
    const { t } = useT();
    const k = d.kpis;
    const label = useMethodLabel();
    const from = monthStart(d.today);
    const cashBank = (rows: DashboardData['month_by_method']) => (rows ?? []).map((r) => ({ key: r.method, label: label(r.method), value: num(r.amount), display: compactMoney(r.amount) }));
    return (
        <>
            <div className={GRID}>
                <Stat label={t('dashboard.kpi.receivable')} value={compactMoney(k.receivable)} tone="warning" icon={<HandCoins className="size-5" aria-hidden />} href="/reports/defaulters" />
                <Stat label={t('dashboard.kpi.overdue')} value={compactMoney(k.overdue_amount)} hint={t('dashboard.kpi.invoices', { n: formatNumber(num(k.overdue_count)) })} tone="danger" icon={<CircleAlert className="size-5" aria-hidden />} href="/reports/defaulters" />
                <Stat label={t('dashboard.kpi.collectedToday')} value={compactMoney(k.collected_today)} tone="success" icon={<Banknote className="size-5" aria-hidden />} href={rq('fee-collection', { from: d.today, to: d.today })} />
                <Stat label={t('dashboard.kpi.collectedMonth')} value={compactMoney(k.collected_month)} hint={t('dashboard.kpi.dueOf', { amount: compactMoney(k.due_month) })} tone="success" icon={<Wallet className="size-5" aria-hidden />} href={rq('fee-collection', { from, to: d.today, group: 'method' })} />
                <Stat label={t('dashboard.kpi.year')} value={compactMoney(k.collected_year)} tone="info" icon={<Receipt className="size-5" aria-hidden />} href={rq('fee-collection', { group: 'day' })} />
                <Stat label={t('dashboard.kpi.refunds')} value={compactMoney(k.refunds_month)} tone="neutral" icon={<Undo2 className="size-5" aria-hidden />} />
                <Stat label={t('dashboard.kpi.discounts')} value={compactMoney(k.discounts_month)} tone="neutral" icon={<Percent className="size-5" aria-hidden />} href={rq('discounts', { from, to: d.today })} />
            </div>
            <div className={CARDS}>
                {d.fees ? <FeesChart months={d.fees.months} /> : null}
                {d.ageing ? <AgeingCard buckets={d.ageing} total={String(k.receivable)} /> : null}
                {d.today_by_method ? <MethodCard rows={d.today_by_method} title={t('dashboard.collection.today')} /> : null}
                {d.month_by_method ? <MethodCard rows={d.month_by_method} title={t('dashboard.collection.month')} /> : null}
                <ChartCard title={t('dashboard.positions.title')} description={t('dashboard.positions.subtitle')} href={rq('fee-collection', { group: 'method' })}>
                    <HBarChart label={t('dashboard.positions.title')} tone="success" empty={t('dashboard.noData')} rows={cashBank(d.year_by_method)} />
                </ChartCard>
                {d.defaulters ? <DuesCard rows={d.defaulters} title={t('dashboard.dues.title')} /> : null}
            </div>
        </>
    );
}

function Reception({ d }: { d: DashboardData }) {
    const { t } = useT();
    const k = d.kpis;
    return (
        <>
            <div className={GRID}>
                <Stat label={t('dashboard.kpi.admissionsToday')} value={formatNumber(num(k.admissions_today))} hint={t('dashboard.kpi.thisMonth', { n: formatNumber(num(k.admissions_month)) })} tone="success" icon={<UserPlus className="size-5" aria-hidden />} href={rq('admissions', { from: d.today, to: d.today })} />
                {k.collected_today !== undefined ? <Stat label={t('dashboard.kpi.collectedToday')} value={compactMoney(k.collected_today)} hint={t('dashboard.kpi.mine', { amount: compactMoney(k.collected_mine_today) })} icon={<Banknote className="size-5" aria-hidden />} /> : null}
                {k.overdue_amount !== undefined ? <Stat label={t('dashboard.kpi.overdue')} value={compactMoney(k.overdue_amount)} hint={t('dashboard.kpi.invoices', { n: formatNumber(num(k.overdue_count)) })} tone="danger" icon={<CircleAlert className="size-5" aria-hidden />} /> : null}
                <Stat label={t('dashboard.kpi.startingToday')} value={formatNumber((d.starting_today ?? []).reduce((a, c) => a + c.students, 0))} tone="info" icon={<CalendarPlus className="size-5" aria-hidden />} />
            </div>
            <div className={CARDS}>
                {d.dues ? <DuesCard rows={d.dues} title={t('dashboard.dues.followUp')} /> : null}
                {d.starting_today ? <ClassesCard rows={d.starting_today} title={t('dashboard.classes.starting')} /> : null}
                {d.today_by_method ? <MethodCard rows={d.today_by_method} title={t('dashboard.collection.today')} /> : null}
                {d.upcoming ? <UpcomingCard up={d.upcoming} /> : null}
            </div>
        </>
    );
}

function Teacher({ d }: { d: DashboardData }) {
    const { t } = useT();
    const k = d.kpis;
    return (
        <>
            <div className={GRID}>
                <Stat label={t('dashboard.kpi.classesToday')} value={formatNumber(num(k.classes_today))} icon={<BookOpen className="size-5" aria-hidden />} />
                <Stat label={t('dashboard.kpi.studentsToday')} value={formatNumber(num(k.students_today))} tone="success" icon={<GraduationCap className="size-5" aria-hidden />} />
            </div>
            <div className="mt-4">{d.classes ? <ClassesCard rows={d.classes} title={t('dashboard.classes.today')} description={formatDate(d.today)} /> : null}</div>
        </>
    );
}
