import { Checkbox, Field } from '@/components/ui';

interface Props { label: string; hint?: string; value: string[]; onChange: (v: string[]) => void; options: { value: string; label: string }[]; error?: string }

/** A short checklist; nothing ticked means "everywhere" (the hint says so). */
export function MultiPick({ label, hint, value, onChange, options, error }: Props) {
    const toggle = (id: string, on: boolean) => onChange(on ? [...value, id] : value.filter((x) => x !== id));
    return (
        <Field id={`mp-${label}`} label={label} hint={hint} error={error}>
            <div className="max-h-40 overflow-auto rounded-xl border border-line px-3 py-2">
                {options.length === 0 ? <p className="text-[13px] text-ink-3">—</p> : options.map((o) => (
                    <Checkbox key={o.value} label={o.label} checked={value.includes(o.value)} onChange={(e) => toggle(o.value, e.target.checked)} />
                ))}
            </div>
        </Field>
    );
}
