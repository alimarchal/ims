import { useId, type FormEvent, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { Button, Modal, useDialog, type ModalSize } from '@/components/ui';
import { formatMoney } from '@/lib/format';
import { t, type MessageKey } from '@/lib/i18n';

export interface Named {
    id: string;
    name: string;
    name_ur?: string | null;
    code?: string;
}

/** Modal that wraps one small form: title, fields, Cancel + Save. Errors stay on the fields; rule errors arrive as flash modals. */
export function FormModal({ open, onClose, title, description, children, onSubmit, busy, submitLabel, size = 'md', danger }: {
    open: boolean;
    onClose: () => void;
    title: string;
    description?: ReactNode;
    children: ReactNode;
    onSubmit: () => void;
    busy?: boolean;
    submitLabel?: string;
    size?: ModalSize;
    danger?: boolean;
}) {
    const id = useId();
    const submit = (e: FormEvent) => {
        e.preventDefault();
        onSubmit();
    };
    return (
        <Modal
            open={open}
            onClose={onClose}
            title={title}
            description={description}
            size={size}
            footer={
                <>
                    <Button variant="ghost" onClick={onClose}>{t('common.cancel')}</Button>
                    <Button type="submit" form={id} variant={danger ? 'danger' : 'primary'} loading={busy}>{submitLabel ?? t('common.save')}</Button>
                </>
            }
        >
            <form id={id} onSubmit={submit} noValidate className="flex flex-col gap-4">
                {children}
            </form>
        </Modal>
    );
}

/** Confirm (frosted modal) then DELETE through Inertia; a "still in use" refusal comes back as a rule modal. */
export function useDeleter() {
    const dialog = useDialog();
    return async (url: string, what: string, extra?: { description?: string }) => {
        const r = await dialog.confirm({ title: t('catalog.delete.title', { what }), description: extra?.description ?? t('catalog.delete.body'), danger: true, confirmLabel: t('common.delete') });
        if (r.confirmed) router.delete(url, { preserveScroll: true });
    };
}

/** Name in the current language (falls back to English when no Urdu name was entered). */
export function nm(l: { name: string; name_ur?: string | null } | null | undefined, ur: boolean): string {
    if (!l) return '';
    return ur && l.name_ur ? l.name_ur : l.name;
}

export const kindKey = (prefix: string, kind: string): MessageKey => `${prefix}.${kind}` as MessageKey;

export function Money({ value, className }: { value: string | number | null | undefined; className?: string }) {
    return <span className={`ltr-iso tabular-nums ${className ?? ''}`}>{value === null || value === undefined ? '—' : formatMoney(value)}</span>;
}
