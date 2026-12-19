import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Combobox, DateInput, MoneyInput, today, type ComboOption } from '@/components/form';
import type { Option } from '@/components/payroll/parts';
import { Button, Checkbox, Input, Modal, SegmentedControl, Select } from '@/components/ui';
import { useT } from '@/lib/i18n';

/** One short line of the current pay ("Rs 20,000 + 30% of fees · 10% held"), from "kind|value" pairs. */
export function PayChips({ pay }: { pay: string[] }) {
    const { t } = useT();
    if (!pay.length) return <span className="text-[13px] text-warning">{t('payroll.staff.noRules')}</span>;
    const v = Object.fromEntries(pay.map((p) => p.split('|') as [string, string]));
    const main = [v.base_salary, v.fee_share ? `${v.fee_share} ${t('payroll.staff.ofFees')}` : null, v.per_class ? `${v.per_class}/${t('payroll.staff.class')}` : null,
        v.per_hour ? `${v.per_hour}/${t('payroll.staff.hour')}` : null, v.per_student ? `${v.per_student}/${t('payroll.staff.student')}` : null].filter(Boolean);
    const extra = [v.allowance ? `+${v.allowance}` : null, v.security_retention ? `${v.security_retention} ${t('payroll.staff.held')}` : null].filter(Boolean);
    return (
        <span className="ltr-iso block text-[13.5px]">
            <span className="font-medium">{main.join(' + ') || '—'}</span>
            {extra.length ? <span className="block text-[12px] text-ink-3">{extra.join(' · ')}</span> : null}
        </span>
    );
}

export interface ProfileForm { name: string; designation: string; phone: string; cnic: string; bank_account: string; joined_on: string; left_on: string; is_active: boolean; notes: string }

export function ProfileModal({ open, onClose, branches, users, profile }: { open: boolean; onClose: () => void; branches: Option[]; users: Option[]; profile?: ProfileForm & { id: string } }) {
    const { t } = useT();
    const [user, setUser] = useState<ComboOption | null>(null);
    const [branch, setBranch] = useState(branches[0]?.value ?? '');
    const [f, setF] = useState<ProfileForm>(profile ?? { name: '', designation: 'Teacher', phone: '', cnic: '', bank_account: '', joined_on: today(), left_on: '', is_active: true, notes: '' });
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (p: Partial<ProfileForm>) => setF((c) => ({ ...c, ...p }));
    const save = () => {
        setBusy(true);
        const body = { ...f, left_on: f.left_on || null, user: user?.value ?? null, branch_id: branch || null };
        const opts = { preserveScroll: true, onError: (e: Record<string, string>) => setErrors(e), onSuccess: onClose, onFinish: () => setBusy(false) };
        if (profile) router.put(`/payroll/staff/${profile.id}`, body, opts);
        else router.post('/payroll/staff', body, opts);
    };
    return (
        <Modal open={open} onClose={onClose} size="lg" title={profile ? t('payroll.staff.edit') : t('payroll.staff.add')} description={profile ? undefined : t('payroll.staff.add.hint')}
            footer={<><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={save}>{t('common.save')}</Button></>}>
            <div className="grid gap-3 sm:grid-cols-2">
                {!profile && users.length ? (
                    <div className="sm:col-span-2">
                        <Combobox label={t('payroll.staff.user')} value={user} options={users} onChange={(o) => { setUser(o); if (o) set({ name: o.label }); }} />
                    </div>
                ) : null}
                <Input label={t('payroll.staff.name')} value={f.name} maxLength={120} onChange={(e) => set({ name: e.target.value })} error={errors.name} required />
                <Input label={t('payroll.staff.designation')} value={f.designation} maxLength={80} onChange={(e) => set({ designation: e.target.value })} error={errors.designation} />
                <Input label={t('payroll.staff.phone')} dir="ltr" value={f.phone} maxLength={20} onChange={(e) => set({ phone: e.target.value })} error={errors.phone} />
                <Input label={t('payroll.staff.cnic')} dir="ltr" value={f.cnic} maxLength={15} onChange={(e) => set({ cnic: e.target.value })} error={errors.cnic} />
                <Input label={t('payroll.staff.bank')} dir="ltr" value={f.bank_account} maxLength={60} onChange={(e) => set({ bank_account: e.target.value })} error={errors.bank_account} />
                <DateInput label={t('payroll.staff.joined')} value={f.joined_on} onChange={(v) => set({ joined_on: v })} error={errors.joined_on} required />
                {!profile && branches.length > 1 ? <Select label={t('payroll.branch')} value={branch} options={branches} onChange={(e) => setBranch(e.target.value)} error={errors.branch_id} /> : null}
                {profile ? <DateInput label={t('payroll.staff.left')} value={f.left_on} onChange={(v) => set({ left_on: v, is_active: v ? false : f.is_active })} error={errors.left_on} /> : null}
                <Input label={t('payroll.staff.notes')} value={f.notes} maxLength={500} onChange={(e) => set({ notes: e.target.value })} fieldClassName="sm:col-span-2" />
            </div>
        </Modal>
    );
}

export function useSubmit(onClose: () => void) {
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const post = (url: string, body: Record<string, unknown>) => {
        setBusy(true);
        router.post(url, body as never, { preserveScroll: true, onError: (e) => setErrors(e as Record<string, string>), onSuccess: onClose, onFinish: () => setBusy(false) });
    };
    return { busy, errors, post };
}

export function Footer({ onClose, onSave, busy, label }: { onClose: () => void; onSave: () => void; busy: boolean; label?: string }) {
    const { t } = useT();
    return <><Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button><Button variant="primary" loading={busy} onClick={onSave}>{label ?? t('common.save')}</Button></>;
}

export function AbsenceModal({ url, onClose, people }: { url: string; onClose: () => void; people?: Option[] }) {
    const { t } = useT();
    const { busy, errors, post } = useSubmit(onClose);
    const [person, setPerson] = useState(people?.[0]?.value ?? '');
    const [date, setDate] = useState(today());
    const [kind, setKind] = useState<'leave' | 'absent' | 'missed_class'>('absent');
    const [paid, setPaid] = useState(false);
    const [classes, setClasses] = useState('1');
    const [amount, setAmount] = useState('');
    const [reason, setReason] = useState('');
    const save = () => post(url, { profile_id: people ? person : undefined, absent_on: date, kind, is_paid: paid, classes_missed: Number(classes) || 0, deduct_amount: amount || null, reason: reason || null });
    return (
        <Modal open onClose={onClose} title={t('payroll.absence.add')} footer={<Footer onClose={onClose} onSave={save} busy={busy} />}>
            <div className="flex flex-col gap-3">
                {people ? <Select label={t('payroll.absence.person')} value={person} onChange={(e) => setPerson(e.target.value)} options={people} error={errors.profile_id} /> : null}
                <SegmentedControl label={t('payroll.absence.kind')} value={kind} onChange={setKind} options={(['absent', 'leave', 'missed_class'] as const).map((k) => ({ value: k, label: t(`payroll.absence.${k}`) }))} />
                <div className="grid grid-cols-2 gap-3">
                    <DateInput label={t('payroll.date')} value={date} max={today()} onChange={setDate} error={errors.absent_on} />
                    <Input type="number" dir="ltr" min={0} max={24} label={t('payroll.absence.classes')} value={classes} onChange={(e) => setClasses(e.target.value)} error={errors.classes_missed} />
                </div>
                <Checkbox label={t('payroll.absence.paid')} checked={paid} onChange={(e) => setPaid(e.target.checked)} />
                {!paid ? <MoneyInput label={t('payroll.absence.amount')} value={amount} onChange={setAmount} error={errors.deduct_amount} /> : null}
                <Input label={t('payroll.absence.reason')} value={reason} maxLength={255} onChange={(e) => setReason(e.target.value)} error={errors.reason} />
            </div>
        </Modal>
    );
}
