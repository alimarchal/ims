import { AlertTriangle, Award, Banknote, Bell, CalendarClock, CheckCircle2, GraduationCap, Info, MessageSquare, Receipt, Siren, Tags, XCircle, type LucideIcon } from 'lucide-react';
import { cn } from '@/lib/cn';
import { formatDate } from '@/lib/format';
import { getLocale, t } from '@/lib/i18n';
import type { AppNotification } from '@/lib/notifications';
import type { SoundLevel } from '@/lib/sound';

export const LEVEL_ICON: Record<SoundLevel, LucideIcon> = { success: CheckCircle2, error: XCircle, warning: AlertTriangle, info: Info, urgent: Siren };

/** Soft tinted chip + text colour per level (tokens only, dark mode works). */
export const LEVEL_TONE: Record<SoundLevel, string> = {
    success: 'bg-success-soft text-success',
    error: 'bg-danger-soft text-danger',
    warning: 'bg-warning-soft text-warning',
    info: 'bg-info-soft text-info',
    urgent: 'bg-accent-soft text-accent',
};

const TOPIC_ICON: Record<string, LucideIcon> = { payments: Banknote, students: GraduationCap, certificates: Award, messages: MessageSquare, invoices: Receipt, fees: Tags, schedule: CalendarClock };

export function notificationIcon(n: Pick<AppNotification, 'icon' | 'level'>): LucideIcon {
    return (n.icon && TOPIC_ICON[n.icon]) || LEVEL_ICON[n.level] || Bell;
}

export function levelLabel(level: SoundLevel): string {
    return t(`notif.level.${level}` as const);
}

export function pickText(v: { en: string; ur?: string } | undefined): string {
    if (!v) return '';
    return getLocale() === 'ur' && v.ur ? v.ur : v.en;
}

/** Day heading: Today / Yesterday / 19-Dec-2026. */
export function dayLabel(iso: string): string {
    const d = new Date(iso);
    const key = (x: Date) => `${x.getFullYear()}-${x.getMonth()}-${x.getDate()}`;
    const now = new Date();
    const yest = new Date(now.getTime() - 86_400_000);
    if (key(d) === key(now)) return t('notif.today');
    if (key(d) === key(yest)) return t('notif.yesterday');
    return formatDate(d);
}

export function groupByDay(items: AppNotification[]): Array<{ label: string; items: AppNotification[] }> {
    const groups: Array<{ label: string; items: AppNotification[] }> = [];
    for (const n of items) {
        const label = dayLabel(n.created_at);
        const last = groups[groups.length - 1];
        if (last && last.label === label) last.items.push(n);
        else groups.push({ label, items: [n] });
    }
    return groups;
}

export function timeOf(iso: string): string {
    return formatDate(new Date(iso), true).split(' ').pop() ?? '';
}

export function LevelBadge({ level, className }: { level: SoundLevel; className?: string }) {
    const Icon = notificationIcon({ icon: null, level });
    return (
        <span className={cn('inline-flex h-6 items-center gap-1 rounded-full px-2.5 text-[12px] font-medium', LEVEL_TONE[level], className)}>
            <Icon className="size-3.5" aria-hidden />
            {levelLabel(level)}
        </span>
    );
}
