import { useEffect, useId, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { X } from 'lucide-react';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';

export type ModalPlacement = 'center' | 'end' | 'start' | 'bottom';
export type ModalSize = 'sm' | 'md' | 'lg' | 'xl';

export interface ModalProps {
    open: boolean;
    onClose: () => void;
    title: ReactNode;
    description?: ReactNode;
    children?: ReactNode;
    footer?: ReactNode;
    /**
     * center = frosted dialog (bottom sheet below 640 px); end = side sheet from the end edge (bottom sheet on phones);
     * start = navigation drawer; bottom = bottom sheet everywhere.
     */
    placement?: ModalPlacement;
    size?: ModalSize;
    /** Icon shown above the title (alert-style dialogs). */
    icon?: ReactNode;
    /** Centre the header (alerts / confirmations, Apple style). */
    centered?: boolean;
    /** false = backdrop click and Escape do nothing (forced decisions). */
    dismissible?: boolean;
    /** Hide the close (X) button. */
    hideClose?: boolean;
    className?: string;
    'data-testid'?: string;
}

/* Open overlays (stacked ones count): while one is open the page is frozen (no scroll) and inert (no focus / clicks / SR). */
let openCount = 0;
function lockBackground(): () => void {
    const root = document.getElementById('app');
    openCount += 1;
    if (openCount === 1) {
        document.documentElement.style.overflow = 'hidden';
        root?.setAttribute('inert', '');
    }
    return () => {
        openCount = Math.max(0, openCount - 1);
        if (openCount === 0) {
            document.documentElement.style.overflow = '';
            root?.removeAttribute('inert');
        }
    };
}

const FOCUSABLE = 'a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])';
const widths: Record<ModalSize, string> = { sm: 'sm:w-[400px]', md: 'sm:w-[520px]', lg: 'sm:w-[720px]', xl: 'sm:w-[960px]' };
const sideWidths: Record<ModalSize, string> = { sm: 'md:w-[360px]', md: 'md:w-[440px]', lg: 'md:w-[560px]', xl: 'md:w-[720px]' };

/**
 * The one overlay primitive: translucent frosted panel (backdrop-filter) over a dimmed, blurred backdrop. Focus is trapped and
 * returned; Escape closes (unless `dismissible={false}`); the app root is made inert. Put `data-autofocus` on the field to focus first.
 */
export function Modal({
    open, onClose, title, description, children, footer, placement = 'center', size = 'md', icon, centered, dismissible = true, hideClose, className,
    'data-testid': testId,
}: ModalProps) {
    const panel = useRef<HTMLDivElement>(null);
    const titleId = useId();
    const descId = useId();
    const closeRef = useRef(onClose);
    closeRef.current = onClose;

    useEffect(() => {
        if (!open) return;
        const unlock = lockBackground();
        const returnTo = document.activeElement;
        const el = panel.current;
        // focus `[data-autofocus]` if the caller marked one, else the panel itself (no surprise keyboard / dropdown on phones)
        const first = el?.querySelector<HTMLElement>('[data-autofocus]') ?? el;
        first?.focus({ preventScroll: true });
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                e.stopPropagation();
                if (dismissible) closeRef.current();
                return;
            }
            if (e.key !== 'Tab' || !el) return;
            const items = Array.from(el.querySelectorAll<HTMLElement>(FOCUSABLE)).filter((n) => n.offsetParent !== null);
            const a = items[0];
            const b = items[items.length - 1];
            if (!a || !b) return;
            if (e.shiftKey && document.activeElement === a) {
                e.preventDefault();
                b.focus();
            } else if (!e.shiftKey && document.activeElement === b) {
                e.preventDefault();
                a.focus();
            }
        };
        document.addEventListener('keydown', onKey);
        return () => {
            document.removeEventListener('keydown', onKey);
            unlock();
            if (returnTo instanceof HTMLElement) returnTo.focus({ preventScroll: true });
        };
    }, [open, dismissible]);

    if (!open) return null;

    const center = placement === 'center';
    const side = placement === 'end';
    const drawer = placement === 'start';
    const bottom = placement === 'bottom';
    const sheetOnPhone = center || side || bottom;

    return createPortal(
        <div
            className={cn(
                'no-print fixed inset-0 z-50 flex',
                center && 'items-end justify-center sm:items-center sm:p-6',
                side && 'items-end justify-center md:items-stretch md:justify-end',
                drawer && 'justify-start',
                bottom && 'items-end justify-center',
            )}
            data-testid={testId}
        >
            {/* detail > 1 = the second click of a double click on the button that opened this dialog: not a wish to close it */}
            <div className="glass-scrim anim-fade absolute inset-0" onClick={dismissible ? (e) => { if (e.detail < 2) onClose(); } : undefined} aria-hidden />
            <div
                ref={panel}
                role={dismissible ? 'dialog' : 'alertdialog'}
                aria-modal="true"
                aria-labelledby={titleId}
                aria-describedby={description ? descId : undefined}
                tabIndex={-1}
                className={cn(
                    'glass relative flex max-h-[92dvh] w-full flex-col overflow-hidden shadow-[var(--shadow-lg)] outline-none',
                    sheetOnPhone && 'rounded-t-[22px] pb-safe',
                    center && cn('anim-dialog sm:max-h-[min(88dvh,900px)] sm:rounded-[20px] sm:pb-0', widths[size]),
                    side && cn('anim-sheet md:anim-slide md:h-full md:max-h-full md:rounded-none md:pb-0 md:border-s md:border-line', sideWidths[size]),
                    drawer && 'anim-drawer h-full max-h-full w-[300px] max-w-[86vw] border-e border-line',
                    bottom && 'anim-sheet max-h-[88dvh] sm:mx-auto sm:max-w-2xl',
                    className,
                )}
            >
                {sheetOnPhone ? <div className={cn('mx-auto mt-2 h-1 w-9 shrink-0 rounded-full bg-[var(--border-strong)]', center && 'sm:hidden', side && 'md:hidden')} aria-hidden /> : null}
                <div className={cn('flex shrink-0 gap-3 px-5 pt-4 pb-3 sm:px-6 sm:pt-5', centered ? 'flex-col items-center text-center' : 'items-start')}>
                    {icon ? <div className={cn('shrink-0', centered && 'mb-1')}>{icon}</div> : null}
                    <div className={cn('min-w-0 flex-1', centered && 'w-full')}>
                        <h2 id={titleId} className="text-[19px] leading-snug font-semibold tracking-tight text-ink">
                            {title}
                        </h2>
                        {description ? (
                            <div id={descId} className="mt-1 text-[14px] text-ink-2">
                                {description}
                            </div>
                        ) : null}
                    </div>
                    {!hideClose && dismissible && !centered ? (
                        <button type="button" onClick={onClose} aria-label={t('common.close')} className="-me-2 -mt-1 grid size-9 shrink-0 place-items-center rounded-full bg-active text-ink-2 transition hover:text-ink">
                            <X className="size-4" aria-hidden />
                        </button>
                    ) : null}
                </div>
                {children !== undefined && children !== null ? (
                    <div data-modal-body className="min-h-0 flex-1 overflow-auto overscroll-contain px-5 pb-5 sm:px-6 sm:pb-6">
                        {children}
                    </div>
                ) : null}
                {footer ? (
                    <div className={cn('flex shrink-0 flex-col-reverse gap-2 border-t border-line px-5 py-3.5 sm:flex-row sm:justify-end sm:px-6', centered && 'sm:justify-center')}>
                        {footer}
                    </div>
                ) : null}
            </div>
        </div>,
        document.body,
    );
}

/** Alias: a centred modal dialog. */
export const Dialog = Modal;

/** Side sheet (end edge on tablet/desktop, bottom sheet on phones): detail previews, quick-create forms, filters. */
export function Sheet(props: Omit<ModalProps, 'placement'> & { placement?: ModalPlacement }) {
    return <Modal placement="end" {...props} />;
}
