import { HeartPulse, Star, Trash2, UserPlus } from 'lucide-react';
import { Button, IconButton, Input, Select } from '@/components/ui';
import { CnicInput } from '@/components/form';
import { cn } from '@/lib/cn';
import { useT, type MessageKey } from '@/lib/i18n';
import { ContactEditor, ToggleChip } from '@/components/students/ContactEditor';
import { RELATIONSHIPS, blankGuardian, type GuardianDraft, type Opt, type Relationship } from '@/components/students/types';

interface Props {
    value: GuardianDraft[];
    onChange: (next: GuardianDraft[]) => void;
    networks: Opt[];
    errors: Record<string, string>;
    max?: number;
}

/** Father / mother / husband ... Siblings share a guardian automatically when the guardian CNIC matches an existing one. */
export function GuardianEditor({ value, onChange, networks, errors, max = 4 }: Props) {
    const { t } = useT();
    const update = (i: number, patch: Partial<GuardianDraft>) => {
        let next = value.map((g, j) => (j === i ? { ...g, ...patch } : g));
        if (patch.is_primary) next = next.map((g, j) => (j !== i ? { ...g, is_primary: false } : g));
        onChange(next);
    };
    const remove = (i: number) => {
        const next = value.filter((_, j) => j !== i);
        if (next.length && !next.some((g) => g.is_primary)) next[0] = { ...next[0]!, is_primary: true };
        onChange(next);
    };

    return (
        <div className="@container">
        <div className={cn('grid items-start gap-4', value.length > 1 && '@5xl:grid-cols-2')}>
            {value.map((g, i) => (
                <section key={g.key} className="rounded-2xl border border-line p-4 sm:p-5" data-testid="guardian-card">
                    <div className="mb-3 flex items-center gap-2">
                        <h3 className="flex-1 text-[15px] font-semibold text-ink">{t('students.guardian.n', { n: i + 1 })}</h3>
                        <IconButton label={t('common.remove')} icon={<Trash2 className="size-4" aria-hidden />} onClick={() => remove(i)} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Select
                            label={t('students.guardian.relationship')}
                            value={g.relationship}
                            required
                            options={RELATIONSHIPS.map((r) => ({ value: r, label: t(`students.rel.${r}` as MessageKey) }))}
                            onChange={(e) => update(i, { relationship: e.target.value as Relationship })}
                        />
                        <Input label={t('students.guardian.name')} value={g.name} required maxLength={120} error={errors[`guardians.${i}.name`]} onChange={(e) => update(i, { name: e.target.value })} />
                        <CnicInput label={t('students.guardian.cnic')} labelAside={t('common.optional')} value={g.cnic} error={errors[`guardians.${i}.cnic`]} onChange={(v) => update(i, { cnic: v })} />
                        <Input label={t('students.guardian.occupation')} labelAside={t('common.optional')} value={g.occupation} maxLength={80} onChange={(e) => update(i, { occupation: e.target.value })} />
                    </div>
                    <div className="mt-3 flex flex-wrap gap-2">
                        <ToggleChip on={g.is_primary} onChange={(v) => update(i, { is_primary: v || value.length === 1 })} icon={<Star className="size-3.5" aria-hidden />}>
                            {t('students.guardian.primary')}
                        </ToggleChip>
                        <ToggleChip on={g.is_emergency} onChange={(v) => update(i, { is_emergency: v })} icon={<HeartPulse className="size-3.5" aria-hidden />}>
                            {t('students.guardian.emergency')}
                        </ToggleChip>
                    </div>
                    <div className="mt-4">
                        <p className="mb-2 text-[13px] font-medium text-ink-2">{t('students.guardian.contacts')}</p>
                        <ContactEditor value={g.contacts} onChange={(contacts) => update(i, { contacts })} networks={networks} prefix={`guardians.${i}.contacts`} errors={errors} max={4} compact />
                    </div>
                </section>
            ))}
            {value.length < max ? (
                <div className="col-span-full">
                    <Button variant="tinted" icon={<UserPlus className="size-4" aria-hidden />} onClick={() => onChange([...value, blankGuardian(value.length === 0)])}>
                        {t('students.guardian.add')}
                    </Button>
                </div>
            ) : null}
        </div>
        </div>
    );
}
