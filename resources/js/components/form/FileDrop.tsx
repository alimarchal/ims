import { useId, useRef, useState, type DragEvent, type ReactNode } from 'react';
import { FileText, UploadCloud, X } from 'lucide-react';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';

interface Props {
    label: string;
    files: File[];
    onChange: (files: File[]) => void;
    /** e.g. "image/*,application/pdf" */
    accept?: string;
    multiple?: boolean;
    /** Per-file limit in MB (checked client-side; the server validates again). */
    maxSizeMb?: number;
    hint?: ReactNode;
    error?: string;
    disabled?: boolean;
}

function accepts(file: File, accept?: string): boolean {
    if (!accept) return true;
    return accept.split(',').map((a) => a.trim().toLowerCase()).some((a) => {
        if (a.endsWith('/*')) return file.type.toLowerCase().startsWith(a.slice(0, -1));
        if (a.startsWith('.')) return file.name.toLowerCase().endsWith(a);
        return file.type.toLowerCase() === a;
    });
}

const sizeText = (b: number) => (b > 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);

/** Drag & drop or tap to choose. Validates type and size before upload; shows the chosen files with remove buttons. */
export function FileDrop({ label, files, onChange, accept, multiple, maxSizeMb = 5, hint, error, disabled }: Props) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const [over, setOver] = useState(false);
    const [local, setLocal] = useState<string | null>(null);

    const add = (list: FileList | null) => {
        if (!list) return;
        const incoming = Array.from(list);
        const bad = incoming.find((f) => !accepts(f, accept));
        const big = incoming.find((f) => f.size > maxSizeMb * 1048576);
        if (bad) return setLocal(t('file.badType', { name: bad.name }));
        if (big) return setLocal(t('file.tooBig', { name: big.name, mb: maxSizeMb }));
        setLocal(null);
        onChange(multiple ? [...files, ...incoming] : incoming.slice(0, 1));
    };

    const onDrop = (e: DragEvent) => {
        e.preventDefault();
        setOver(false);
        if (!disabled) add(e.dataTransfer.files);
    };

    const message = error ?? local;
    return (
        <div className="flex flex-col gap-1.5">
            <span id={`${id}-l`} className="text-[13px] font-medium text-ink-2">{label}</span>
            <button
                type="button"
                disabled={disabled}
                aria-labelledby={`${id}-l`}
                aria-describedby={message ? `${id}-e` : hint ? `${id}-h` : undefined}
                onClick={() => input.current?.click()}
                onDragOver={(e) => {
                    e.preventDefault();
                    setOver(true);
                }}
                onDragLeave={() => setOver(false)}
                onDrop={onDrop}
                className={cn(
                    'flex flex-col items-center justify-center gap-2 rounded-2xl border-[1.5px] border-dashed px-4 py-7 text-center transition',
                    over ? 'border-accent-solid bg-accent-soft' : 'border-line-strong bg-surface hover:bg-hover',
                    message && 'border-danger',
                    disabled && 'opacity-50',
                )}
            >
                <span className="grid size-11 place-items-center rounded-full bg-accent-soft text-accent">
                    <UploadCloud className="size-5" aria-hidden />
                </span>
                <span className="text-[14px] font-medium text-ink">{t('file.drop')}</span>
                <span className="text-[12px] text-ink-3">{t('file.limit', { mb: maxSizeMb })}</span>
            </button>
            <input ref={input} type="file" className="sr-only" tabIndex={-1} aria-hidden="true" accept={accept} multiple={multiple} onChange={(e) => { add(e.target.files); e.target.value = ''; }} />
            {files.length ? (
                <ul className="flex flex-col gap-1.5">
                    {files.map((f, i) => (
                        <li key={`${f.name}-${i}`} className="flex items-center gap-3 rounded-xl bg-surface-2 px-3 py-2 text-[13px]">
                            <FileText className="size-4 shrink-0 text-ink-3" aria-hidden />
                            <span className="min-w-0 flex-1 truncate text-ink">{f.name}</span>
                            <span className="shrink-0 text-ink-3 tabular-nums">{sizeText(f.size)}</span>
                            <button type="button" onClick={() => onChange(files.filter((_, j) => j !== i))} aria-label={t('filters.remove', { name: f.name })} className="grid size-7 place-items-center rounded-full text-ink-3 hover:bg-hover hover:text-danger">
                                <X className="size-3.5" aria-hidden />
                            </button>
                        </li>
                    ))}
                </ul>
            ) : null}
            {message ? (
                <p id={`${id}-e`} role="alert" className="text-[12px] text-danger">{message}</p>
            ) : hint ? (
                <p id={`${id}-h`} className="text-[12px] text-ink-3">{hint}</p>
            ) : null}
        </div>
    );
}
