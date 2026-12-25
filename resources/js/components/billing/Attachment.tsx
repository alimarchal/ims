import { FileDrop } from '@/components/form';
import { api } from '@/lib/http';
import { useT } from '@/lib/i18n';

/** Optional proof of a payment (slip, cheque photo, transfer screenshot). The server checks type and size again. */
export function AttachmentField({ file, onChange, disabled }: { file: File | null; onChange: (f: File | null) => void; disabled?: boolean }) {
    const { t } = useT();
    return (
        <FileDrop label={t('billing.attach')} files={file ? [file] : []} onChange={(f) => onChange(f[0] ?? null)} disabled={disabled}
            accept="image/jpeg,image/png,image/webp,application/pdf" maxSizeMb={5} hint={t('billing.attach.hint')} />
    );
}

/** The receipt exists already, so a failed upload never costs the payment: the caller reports it and goes on. */
export function uploadAttachment(paymentId: string, file: File): Promise<{ id: string }> {
    const body = new FormData();
    body.append('file', file);
    return api.post<{ id: string }>(`/payments/${paymentId}/attachments`, body);
}
