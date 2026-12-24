import { AtSign, Mail, MessageCircle, MessageSquareText, Phone, Plus, Smartphone, Star, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button, IconButton, Input, SegmentedControl, Select } from '@/components/ui';
import { EmailInput, PhoneInput, phoneNetwork } from '@/components/form';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { blankContact, type ContactDraft, type ContactKind, type Opt } from '@/components/students/types';

/** Small on/off pill (opt-ins, primary): lighter than a full switch row, 44px touch target on phones. */
export function ToggleChip({ on, onChange, icon, children, disabled }: { on: boolean; onChange: (v: boolean) => void; icon?: ReactNode; children: ReactNode; disabled?: boolean }) {
    return (
        <button
            type="button"
            aria-pressed={on}
            disabled={disabled}
            onClick={() => onChange(!on)}
            className={cn(
                'inline-flex h-11 items-center gap-1.5 rounded-full px-3 text-[13px] font-medium transition lg:h-8',
                on ? 'bg-accent-soft text-accent shadow-[inset_0_0_0_1px_var(--accent-solid)]' : 'bg-active text-ink-3 hover:text-ink',
                disabled && 'opacity-40',
            )}
        >
            {icon}
            {children}
        </button>
    );
}

interface Props {
    value: ContactDraft[];
    onChange: (next: ContactDraft[]) => void;
    networks: Opt[];
    /** Error key prefix, e.g. `contacts` or `guardians.0.contacts`. */
    prefix: string;
    errors: Record<string, string>;
    max?: number;
    /** Compact = no label field, used for guardians. */
    compact?: boolean;
}

/** Any number of mobiles / landlines / e-mails with per-channel consent (SMS, WhatsApp, e-mail) and one primary per kind. */
export function ContactEditor({ value, onChange, networks, prefix, errors, max = 12, compact }: Props) {
    const { t, pick } = useT();
    const update = (i: number, patch: Partial<ContactDraft>) => {
        let next = value.map((c, j) => (j === i ? { ...c, ...patch } : c));
        const row = next[i];
        if (row && patch.is_primary) next = next.map((c, j) => (j !== i && c.kind === row.kind ? { ...c, is_primary: false } : c));
        onChange(next);
    };
    const setKind = (i: number, kind: ContactKind) => {
        const fresh = blankContact(kind, !value.some((c, j) => j !== i && c.kind === kind && c.is_primary));
        update(i, { kind, value: '', phone_network_id: '', sms_opt_in: fresh.sms_opt_in, whatsapp_opt_in: fresh.whatsapp_opt_in, email_opt_in: fresh.email_opt_in, is_primary: fresh.is_primary });
    };
    const add = (kind: ContactKind) => onChange([...value, blankContact(kind, !value.some((c) => c.kind === kind))]);
    const remove = (i: number) => {
        const gone = value[i];
        let next = value.filter((_, j) => j !== i);
        if (gone?.is_primary) {
            const firstSame = next.findIndex((c) => c.kind === gone.kind);
            if (firstSame >= 0) next = next.map((c, j) => (j === firstSame ? { ...c, is_primary: true } : c));
        }
        onChange(next);
    };
    const guessNetwork = (e164: string): string => {
        const name = phoneNetwork(e164.replace(/^\+92/, ''));
        if (!name) return '';
        return networks.find((n) => n.en.toLowerCase() === name.toLowerCase() || n.code === name.toLowerCase())?.value ?? '';
    };

    return (
        <div className="@container">
        <div className={cn('grid items-start gap-3', !compact && value.length > 1 && '@4xl:grid-cols-2')}>
            {value.map((c, i) => {
                const err = errors[`${prefix}.${i}.value`] ?? errors[`${prefix}.${i}.kind`];
                return (
                    <div key={c.key} className="rounded-2xl bg-surface-2 p-3 sm:p-4" data-testid="contact-row">
                        <div className="flex flex-wrap items-center gap-2">
                            <SegmentedControl
                                label={t('students.contact.kind')}
                                size="sm"
                                value={c.kind}
                                onChange={(k) => setKind(i, k as ContactKind)}
                                options={[
                                    { value: 'mobile', label: t('students.contact.mobile') },
                                    { value: 'landline', label: t('students.contact.landline') },
                                    { value: 'email', label: t('students.contact.email') },
                                ]}
                            />
                            <div className="flex-1" />
                            <IconButton label={t('common.remove')} icon={<Trash2 className="size-4" aria-hidden />} onClick={() => remove(i)} disabled={value.length <= 1 && prefix === 'contacts'} />
                        </div>
                        <div className={cn('mt-3 grid gap-3', c.kind === 'mobile' ? 'sm:grid-cols-[1fr_11rem]' : '', !compact && c.kind !== 'mobile' && 'sm:grid-cols-[1fr_11rem]')}>
                            {c.kind === 'email' ? (
                                <EmailInput
                                    label={t('students.contact.emailAddress')}
                                    autoComplete="off"
                                    maxLength={120}
                                    leading={<AtSign className="size-4" aria-hidden />}
                                    value={c.value}
                                    error={err}
                                    onChange={(v) => update(i, { value: v })}
                                />
                            ) : (
                                <PhoneInput
                                    kind={c.kind === 'landline' ? 'landline' : 'mobile'}
                                    label={c.kind === 'mobile' ? t('students.contact.mobileNumber') : t('students.contact.landlineNumber')}
                                    value={c.value}
                                    error={err}
                                    showNetwork={false}
                                    onChange={(v, info) => update(i, { value: v, ...(c.kind === 'mobile' && info.valid && !c.phone_network_id ? { phone_network_id: guessNetwork(v) } : {}) })}
                                />
                            )}
                            {c.kind === 'mobile' ? (
                                <Select
                                    label={t('students.contact.network')}
                                    value={c.phone_network_id}
                                    placeholder={t('students.choose')}
                                    options={networks.map((n) => ({ value: n.value, label: pick(n) }))}
                                    onChange={(e) => update(i, { phone_network_id: e.target.value })}
                                />
                            ) : !compact ? (
                                <Input label={t('students.contact.label')} value={c.label} maxLength={30} placeholder={t('students.contact.labelHint')} onChange={(e) => update(i, { label: e.target.value })} />
                            ) : null}
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2" role="group" aria-label={t('students.contact.channels')}>
                            <ToggleChip on={c.is_primary} onChange={(v) => update(i, { is_primary: v || !value.some((o, j) => j !== i && o.kind === c.kind) })} icon={<Star className="size-3.5" aria-hidden />}>
                                {t('students.contact.primary')}
                            </ToggleChip>
                            {c.kind === 'mobile' ? (
                                <>
                                    <ToggleChip on={c.sms_opt_in} onChange={(v) => update(i, { sms_opt_in: v })} icon={<MessageSquareText className="size-3.5" aria-hidden />}>
                                        {t('students.contact.sms')}
                                    </ToggleChip>
                                    <ToggleChip on={c.whatsapp_opt_in} onChange={(v) => update(i, { whatsapp_opt_in: v })} icon={<MessageCircle className="size-3.5" aria-hidden />}>
                                        {t('students.contact.whatsapp')}
                                    </ToggleChip>
                                </>
                            ) : null}
                            {c.kind === 'email' ? (
                                <ToggleChip on={c.email_opt_in} onChange={(v) => update(i, { email_opt_in: v })} icon={<Mail className="size-3.5" aria-hidden />}>
                                    {t('students.contact.emailOptIn')}
                                </ToggleChip>
                            ) : null}
                        </div>
                    </div>
                );
            })}
            {value.length < max ? (
                <div className="col-span-full flex flex-wrap gap-2">
                    <Button variant="tinted" size="sm" icon={<Smartphone className="size-4" aria-hidden />} onClick={() => add('mobile')}>
                        {t('students.contact.addMobile')}
                    </Button>
                    {!compact ? (
                        <Button variant="ghost" size="sm" icon={<Phone className="size-4" aria-hidden />} onClick={() => add('landline')}>
                            {t('students.contact.addLandline')}
                        </Button>
                    ) : null}
                    <Button variant="ghost" size="sm" icon={<Plus className="size-4" aria-hidden />} onClick={() => add('email')}>
                        {t('students.contact.addEmail')}
                    </Button>
                </div>
            ) : null}
        </div>
        </div>
    );
}
