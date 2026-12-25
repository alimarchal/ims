import { useId, type FormEvent, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import type { FilterDef, RowAction } from '@/components/datalist';
import { Badge, Button, Modal, useDialog, type ModalSize } from '@/components/ui';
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

/** Status filter of every catalogue list: only active rows are listed unless another status is chosen. */
export function statusFilter(): FilterDef {
    return { key: 'status', label: t('catalog.status'), type: 'select', options: [
        { value: 'active', label: t('catalog.active') }, { value: 'inactive', label: t('catalog.inactive') }, { value: 'all', label: t('catalog.statusAll') },
    ] };
}

/** Master data is switched off, never deleted: confirm before deactivating, activate at once. PATCHes `{url}/status`. */
export function useActivator() {
    const dialog = useDialog();
    return async (url: string, name: string, isActive: boolean, body: string = t('catalog.deactivate.body')) => {
        if (isActive) {
            const r = await dialog.confirm({ title: t('catalog.deactivate.title', { what: name }), description: body, confirmLabel: t('catalog.deactivate') });
            if (!r.confirmed) return;
        }
        router.patch(`${url}/status`, { is_active: !isActive }, { preserveScroll: true });
    };
}

/** Row menu entry that switches a row off or back on. */
export const activeAction = (isActive: boolean, onClick: () => void): RowAction => ({ key: 'status', label: isActive ? t('catalog.deactivate') : t('catalog.activate'), danger: isActive, onClick });

/** Confirm then DELETE through Inertia (holidays only; master data uses useActivator). */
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

export function ActiveBadge({ active }: { active: boolean }) {
    return <Badge tone={active ? 'success' : 'neutral'}>{active ? t('catalog.active') : t('catalog.inactive')}</Badge>;
}

/** NVQF levels 1-8 for dropdowns and filters. */
export const nvqfOptions = () => Array.from({ length: 8 }, (_, i) => ({ value: String(i + 1), label: t('catalog.nvqfN', { n: i + 1 }) }));
