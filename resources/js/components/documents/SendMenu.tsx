import { Mail, MessageCircle, MessageSquare, Send } from 'lucide-react';
import { Button, MenuItem, Popover, useDialog, useToast } from '@/components/ui';
import { api } from '@/lib/http';
import { useT } from '@/lib/i18n';

interface Sent {
    channel: 'whatsapp' | 'email' | 'sms';
    mode: 'link' | 'queued';
    url?: string;
    to: string;
    expires_days: number;
}

/** Small "Send" menu for an invoice or receipt: WhatsApp / e-mail / SMS link. Needs the contact's opt-in (the server refuses otherwise). */
export function SendMenu({ type, id }: { type: 'invoice' | 'receipt'; id: string }) {
    const { t } = useT();
    const dialog = useDialog();
    const toast = useToast();

    const send = async (channel: Sent['channel']) => {
        try {
            const r = await api.post<Sent>(`/documents/${type}/${id}/send`, { channel });
            if (r.mode === 'link' && r.url) {
                window.open(r.url, '_blank', 'noopener');
                toast.success(t('doc.send.opened', { to: r.to }));
            } else {
                toast.success(t('doc.send.queued', { to: r.to }));
            }
        } catch (e) {
            await dialog.error(e);
        }
    };

    return (
        <Popover role="menu" align="end" label={t('doc.send')} trigger={(p) => <Button {...p} variant="secondary" icon={<Send className="size-4" aria-hidden />}>{t('doc.send')}</Button>}>
            {({ close }) => (
                <>
                    <MenuItem icon={<MessageCircle className="size-4" aria-hidden />} onClick={() => { close(); void send('whatsapp'); }}>{t('doc.send.whatsapp')}</MenuItem>
                    <MenuItem icon={<Mail className="size-4" aria-hidden />} onClick={() => { close(); void send('email'); }}>{t('doc.send.email')}</MenuItem>
                    <MenuItem icon={<MessageSquare className="size-4" aria-hidden />} onClick={() => { close(); void send('sms'); }}>{t('doc.send.sms')}</MenuItem>
                </>
            )}
        </Popover>
    );
}
