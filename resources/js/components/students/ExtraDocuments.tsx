import { useState } from 'react';
import { FileText, X } from 'lucide-react';
import { FileDrop } from '@/components/form';
import { IconButton, Select } from '@/components/ui';
import { SINGLE_DOCUMENTS, type ExtraDocument } from '@/components/students/documents';
import type { DocumentRow, DocumentType } from '@/components/students/types';
import { useT } from '@/lib/i18n';

interface Props {
    types: DocumentType[];
    stored: DocumentRow[];
    value: ExtraDocument[];
    onChange: (next: ExtraDocument[]) => void;
    errors: Record<string, string>;
}

const MAX = 10;

/** Wizard: files of the institute's own document types (domicile, result card ...) besides the photo and the CNIC. */
export function ExtraDocuments({ types, stored, value, onChange, errors }: Props) {
    const { t, pick } = useT();
    const choices = types.filter((d) => !SINGLE_DOCUMENTS.includes(d.value));
    const [kind, setKind] = useState((choices.find((d) => d.required) ?? choices[0])?.value ?? '');
    const saved = stored.filter((d) => !SINGLE_DOCUMENTS.includes(d.kind));
    if (choices.length === 0) return null;
    const name = (code: string) => pick(types.find((d) => d.value === code)) || code;
    const add = (files: File[]) => onChange([...value, ...files.map((file) => ({ key: crypto.randomUUID?.() ?? `${Date.now()}-${file.name}`, kind, file }))].slice(0, MAX));
    const failed = Object.entries(errors).find(([k]) => k.startsWith('documents') || k === 'file' || k === 'kind')?.[1];

    return (
        <section className="mt-8 border-t border-line pt-6" data-testid="extra-documents">
            <h3 className="text-[15px] font-semibold text-ink">{t('students.doc.more')}</h3>
            <p className="mt-0.5 mb-4 text-[13px] text-ink-3">{t('students.doc.moreHelp')}</p>
            <div className="grid items-start gap-5 md:grid-cols-[minmax(0,18rem)_minmax(0,1fr)]">
                <Select label={t('students.doc.kind')} value={kind} options={choices.map((d) => ({ value: d.value, label: pick(d) }))} onChange={(e) => setKind(e.target.value)} />
                {value.length < MAX ? <FileDrop key={`${kind}-${value.length}`} label={t('students.doc.file')} files={[]} onChange={add} accept="image/*,application/pdf" maxSizeMb={10} /> : null}
            </div>
            {failed ? <p role="alert" className="mt-2 text-[13px] text-danger">{failed}</p> : null}
            {value.length + saved.length > 0 ? (
                <ul className="mt-4 grid gap-2 md:grid-cols-2">
                    {saved.map((d) => (
                        <li key={d.id} className="flex min-h-11 items-center gap-3 rounded-xl bg-surface-2 px-3.5 py-2 text-[14px]">
                            <FileText className="size-4 shrink-0 text-ink-3" aria-hidden />
                            <a href={d.url} target="_blank" rel="noreferrer" className="min-w-0 flex-1 truncate font-medium text-accent">{pick(d.label)}</a>
                            <span className="text-[12px] text-ink-3">{t('students.doc.stored')}</span>
                        </li>
                    ))}
                    {value.map((d) => (
                        <li key={d.key} className="flex min-h-11 items-center gap-3 rounded-xl bg-surface-2 px-3.5 py-2 text-[14px]">
                            <FileText className="size-4 shrink-0 text-ink-3" aria-hidden />
                            <span className="min-w-0 flex-1 truncate"><b className="font-medium">{name(d.kind)}</b> <span className="text-ink-3">{d.file.name}</span></span>
                            <IconButton size="sm" variant="ghost" label={t('common.remove')} icon={<X className="size-4" aria-hidden />} onClick={() => onChange(value.filter((x) => x !== d))} />
                        </li>
                    ))}
                </ul>
            ) : null}
        </section>
    );
}
