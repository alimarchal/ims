import type { ReactNode } from 'react';
import { Mail, MessageCircle, MessageSquare, type LucideIcon } from 'lucide-react';
import { Badge } from '@/components/ui';
import { cn } from '@/lib/cn';
import { useT, type MessageKey } from '@/lib/i18n';

export type Channel = 'sms' | 'whatsapp' | 'email';

const ICONS: Record<string, LucideIcon> = { sms: MessageSquare, whatsapp: MessageCircle, email: Mail };

export function ChannelBadge({ channel }: { channel: string }) {
    const { t } = useT();
    const Icon = ICONS[channel] ?? MessageSquare;
    return (
        <Badge tone={channel === 'whatsapp' ? 'success' : channel === 'email' ? 'info' : 'neutral'} icon={<Icon className="size-3.5" aria-hidden />}>
            {t(`messaging.channel.${channel}` as MessageKey)}
        </Badge>
    );
}

/** Message text bubble: dir=auto so Urdu renders right-to-left and English left-to-right whatever the UI language. */
export function Bubble({ text, subject, tone = 'wa', className }: { text: string; subject?: string | null; tone?: 'wa' | 'sms' | 'email'; className?: string }) {
    return (
        <div
            className={cn(
                'max-w-full rounded-[16px] px-3.5 py-2.5 text-[14px] leading-relaxed whitespace-pre-wrap break-words shadow-[var(--shadow-xs)]',
                tone === 'wa' && 'bg-success-soft text-ink',
                tone === 'sms' && 'bg-surface-3 text-ink',
                tone === 'email' && 'border border-line bg-surface text-ink',
                className,
            )}
            dir="auto"
        >
            {subject ? <p className="mb-1.5 border-b border-line pb-1.5 font-semibold">{subject}</p> : null}
            {text || <span className="text-ink-3">…</span>}
        </div>
    );
}

/** Replace {placeholders} with sample values (same rule as the server renderer). */
export function renderSample(text: string, vars: Record<string, string>): string {
    return text.replace(/\{([a-z_]+)\}/g, (_m, k: string) => vars[k] ?? '').trim();
}

export function Chip({ children, onClick, title }: { children: ReactNode; onClick?: () => void; title?: string }) {
    return (
        <button
            type="button"
            title={title}
            onClick={onClick}
            className="inline-flex h-8 items-center rounded-full border border-line bg-surface-2 px-3 text-[12px] font-medium text-ink-2 transition hover:bg-hover active:bg-active"
        >
            {children}
        </button>
    );
}

/** Insert text at the cursor of a textarea (or append) and return the new value. */
export function insertAtCursor(el: HTMLTextAreaElement | null, current: string, token: string): { value: string; caret: number } {
    if (!el) return { value: `${current}${token}`, caret: current.length + token.length };
    const s = el.selectionStart ?? current.length;
    const e = el.selectionEnd ?? current.length;
    return { value: current.slice(0, s) + token + current.slice(e), caret: s + token.length };
}
