import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { CalendarClock, CircleDollarSign, Inbox, PhoneCall, UserPlus } from 'lucide-react';
import { Badge, Card, CardHeader, EmptyState, LinkButton } from '@/components/ui';
import { ApptStatus, LeadStatus, Phone } from '@/components/crm/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatMoney, relativeTime } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Props {
    today: string;
    appointments: { id: string; kind: string; status: string; name: string; phone: string | null; time: string; duration: number; staff: string | null; lead_id: string | null }[];
    follow_ups: { id: string; name: string; phone: string | null; due: string | null; status: string; assignee: string | null }[];
    unassigned: { id: string; name: string; phone: string | null; created_at: string }[];
    fees: { id: string; student_id: string; student: string; due: string | null; balance: number }[];
    can: { manage: boolean; appointments: boolean; invoices: boolean; students: boolean };
}

function Section({ icon, title, count, children }: { icon: ReactNode; title: string; count: number; children: ReactNode }) {
    return (
        <Card>
            <CardHeader icon={icon} title={title} actions={<Badge tone={count > 0 ? 'accent' : 'neutral'}>{count}</Badge>} />
            {children}
        </Card>
    );
}

/** Receptionist's daily list: who is coming, who to call back, who nobody has picked up yet, which fees are due. */
export default function Today({ today, appointments, follow_ups, unassigned, fees, can }: Props) {
    const { t } = useT();
    const nothing = appointments.length + follow_ups.length + unassigned.length + fees.length === 0;

    return (
        <AppLayout title={t('crm.today.title')} subtitle={formatDate(today)} backHref="/crm/leads" crumbs={[{ label: t('crm.leads.title'), href: '/crm/leads' }, { label: t('crm.today.title') }]}
            actions={can.appointments ? <LinkButton href="/crm/appointments" variant="secondary" icon={<CalendarClock className="size-4" />}>{t('crm.appt.calendar')}</LinkButton> : undefined}>
            {nothing ? <EmptyState title={t('crm.today.allDone')} description={t('crm.today.allDoneHint')} /> : (
                <div className="grid gap-4 lg:grid-cols-2">
                    <Section icon={<CalendarClock className="size-4" />} title={t('crm.today.appointments')} count={appointments.length}>
                        {appointments.length === 0 ? <p className="text-[13px] text-ink-3">{t('crm.today.noAppointments')}</p> : (
                            <ul className="divide-y divide-line">
                                {appointments.map((a) => (
                                    <li key={a.id} className="flex items-center gap-3 py-2.5">
                                        <span className="w-14 shrink-0 text-[15px] font-semibold tabular-nums" dir="ltr">{a.time}</span>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-[14px] font-medium">{a.lead_id ? <Link href={`/crm/leads/${a.lead_id}`} className="hover:underline">{a.name}</Link> : a.name}</p>
                                            <p className="truncate text-[12px] text-ink-3">{t(`crm.appt.kind.${a.kind}` as MessageKey)} · {a.duration} {t('crm.min')}{a.staff ? ` · ${a.staff}` : ''}</p>
                                        </div>
                                        <ApptStatus status={a.status} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>

                    <Section icon={<PhoneCall className="size-4" />} title={t('crm.today.followUps')} count={follow_ups.length}>
                        {follow_ups.length === 0 ? <p className="text-[13px] text-ink-3">{t('crm.today.noFollowUps')}</p> : (
                            <ul className="divide-y divide-line">
                                {follow_ups.map((l) => (
                                    <li key={l.id} className="flex items-center gap-3 py-2.5">
                                        <div className="min-w-0 flex-1">
                                            <Link href={`/crm/leads/${l.id}`} className="block truncate text-[14px] font-medium hover:underline">{l.name}</Link>
                                            <p className="text-[12px] text-ink-3"><Phone value={l.phone} />{l.due && l.due < today ? <span className="ms-2 text-danger">{t('crm.today.overdue', { date: formatDate(l.due) })}</span> : null}</p>
                                        </div>
                                        <LeadStatus status={l.status} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>

                    <Section icon={<Inbox className="size-4" />} title={t('crm.today.unassigned')} count={unassigned.length}>
                        {unassigned.length === 0 ? <p className="text-[13px] text-ink-3">{t('crm.today.noUnassigned')}</p> : (
                            <ul className="divide-y divide-line">
                                {unassigned.map((l) => (
                                    <li key={l.id} className="flex items-center gap-3 py-2.5">
                                        <UserPlus className="size-4 shrink-0 text-ink-3" aria-hidden />
                                        <div className="min-w-0 flex-1">
                                            <Link href={`/crm/leads/${l.id}`} className="block truncate text-[14px] font-medium hover:underline">{l.name}</Link>
                                            <p className="text-[12px] text-ink-3"><Phone value={l.phone} /> · {relativeTime(l.created_at)}</p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Section>

                    {can.invoices ? (
                        <Section icon={<CircleDollarSign className="size-4" />} title={t('crm.today.fees')} count={fees.length}>
                            {fees.length === 0 ? <p className="text-[13px] text-ink-3">{t('crm.today.noFees')}</p> : (
                                <ul className="divide-y divide-line">
                                    {fees.map((f) => (
                                        <li key={f.id} className="flex items-center gap-3 py-2.5">
                                            <div className="min-w-0 flex-1">
                                                {can.students ? <Link href={`/students/${f.student_id}`} className="block truncate text-[14px] font-medium hover:underline">{f.student}</Link> : <span className="block truncate text-[14px] font-medium">{f.student}</span>}
                                                <p className={`text-[12px] ${f.due && f.due < today ? 'text-danger' : 'text-ink-3'}`}>{t('crm.today.due', { date: f.due ? formatDate(f.due) : '' })}</p>
                                            </div>
                                            <span className="text-[14px] font-semibold tabular-nums">{formatMoney(f.balance)}</span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <div className="mt-3"><LinkButton href="/billing/defaulters" variant="ghost" size="sm">{t('crm.today.allDefaulters')}</LinkButton></div>
                        </Section>
                    ) : null}
                </div>
            )}
        </AppLayout>
    );
}
