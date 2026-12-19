import { Link } from '@inertiajs/react';
import { Copy, ExternalLink, RotateCcw } from 'lucide-react';
import { Badge, Button, Modal } from '@/components/ui';
import { useT } from '@/lib/i18n';
import type { DuplicateMatch } from '@/components/students/types';

interface Props {
    open: boolean;
    matches: DuplicateMatch[];
    onClose: () => void;
    /** Shown only when every match is a phone match (siblings may share a number). */
    onContinue?: () => void;
}

/** "Already admitted?" Apple-style blurred modal: open the existing record, or continue when it is a different person. */
export function DuplicateModal({ open, matches, onClose, onContinue }: Props) {
    const { t } = useT();
    const hard = matches.some((m) => m.match === 'cnic');
    return (
        <Modal
            open={open}
            onClose={onClose}
            centered
            icon={<span className="grid size-12 place-items-center rounded-full bg-warning-soft text-warning"><Copy className="size-6" aria-hidden /></span>}
            title={hard ? t('students.dup.titleCnic') : t('students.dup.titlePhone')}
            description={hard ? t('students.dup.bodyCnic') : t('students.dup.bodyPhone')}
            data-testid="duplicate-modal"
            footer={
                <>
                    <Button onClick={onClose} data-autofocus>{t('students.dup.back')}</Button>
                    {!hard && onContinue ? (
                        <Button variant="primary" onClick={onContinue}>{t('students.dup.continue')}</Button>
                    ) : null}
                </>
            }
        >
            <ul className="flex flex-col gap-2">
                {matches.map((m) => (
                    <li key={m.uuid} className="flex flex-wrap items-center gap-3 rounded-xl bg-surface-2 px-3 py-2.5">
                        <div className="min-w-0 flex-1">
                            <p className="truncate font-medium text-ink">{m.name}</p>
                            <p className="truncate text-[12px] text-ink-3"><span className="ltr-iso">{m.admission_no}</span>{m.branch ? ` · ${m.branch}` : ''}</p>
                        </div>
                        <Badge tone={m.match === 'cnic' ? 'danger' : 'warning'}>{m.match === 'cnic' ? t('students.dup.sameCnic') : t('students.dup.samePhone')}</Badge>
                        {m.openable && m.returning ? (
                            <Link href={`/enrollments/create?student=${m.uuid}`} className="inline-flex h-9 items-center gap-1 rounded-[10px] bg-accent-soft px-2.5 text-[13px] font-medium text-accent hover:bg-accent-soft/70" data-testid="readmit-link">
                                <RotateCcw className="size-3.5" aria-hidden />
                                {t('life.returning')}
                            </Link>
                        ) : null}
                        {m.openable ? (
                            <Link href={`/students/${m.uuid}`} className="inline-flex h-9 items-center gap-1 rounded-[10px] px-2.5 text-[13px] font-medium text-accent hover:bg-accent-soft">
                                {t('students.dup.open')}
                                <ExternalLink className="size-3.5" aria-hidden />
                            </Link>
                        ) : (
                            <span className="text-[12px] text-ink-3">{t('students.dup.otherBranch')}</span>
                        )}
                    </li>
                ))}
            </ul>
        </Modal>
    );
}
