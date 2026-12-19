import { forwardRef, type ButtonHTMLAttributes, type ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { cn } from '@/lib/cn';

export type ButtonVariant = 'primary' | 'secondary' | 'tinted' | 'ghost' | 'danger' | 'danger-ghost';
export type ButtonSize = 'sm' | 'md' | 'lg';

export interface ButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
    variant?: ButtonVariant;
    size?: ButtonSize;
    icon?: ReactNode;
    iconEnd?: ReactNode;
    loading?: boolean;
    /** Full width (phones: primary actions). */
    block?: boolean;
}

const variants: Record<ButtonVariant, string> = {
    primary: 'bg-accent-solid text-white shadow-[0_1px_2px_rgb(0_0_0/0.12)] hover:brightness-110 active:brightness-95',
    secondary: 'bg-surface text-ink shadow-[var(--shadow-sm)] hover:bg-hover active:bg-active',
    tinted: 'bg-accent-soft text-accent hover:brightness-95 active:brightness-90 dark:hover:brightness-125',
    ghost: 'text-ink-2 hover:bg-hover hover:text-ink active:bg-active',
    danger: 'bg-danger-solid text-white shadow-[0_1px_2px_rgb(0_0_0/0.12)] hover:brightness-110 active:brightness-95',
    'danger-ghost': 'text-danger hover:bg-danger-soft active:bg-danger-soft',
};

/** Touch-friendly heights: phones, and tablets (coarse pointer) at any width, get the 44 px target for md/lg. */
const sizes: Record<ButtonSize, string> = {
    sm: 'h-8 px-3 text-[13px] gap-1.5 rounded-[9px]',
    md: 'h-11 px-4 text-[15px] gap-2 rounded-[11px] lg:h-9 lg:text-sm lg:rounded-[10px] lg:pointer-coarse:h-11',
    lg: 'h-12 px-5 text-[16px] gap-2 rounded-[12px] lg:h-11 lg:text-[15px]',
};

export function buttonClass(variant: ButtonVariant = 'secondary', size: ButtonSize = 'md', block?: boolean, className?: string): string {
    return cn(
        'inline-flex shrink-0 select-none items-center justify-center font-medium whitespace-nowrap transition duration-150 active:scale-[0.97] disabled:pointer-events-none disabled:opacity-45 aria-disabled:pointer-events-none aria-disabled:opacity-45',
        variants[variant],
        sizes[size],
        block && 'w-full',
        className,
    );
}

function Spinner() {
    return <span className="size-4 animate-spin rounded-full border-2 border-current border-e-transparent" aria-hidden />;
}

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(function Button(
    { variant = 'secondary', size = 'md', icon, iconEnd, loading, block, className, children, disabled, type = 'button', ...rest },
    ref,
) {
    return (
        <button ref={ref} type={type} disabled={disabled || loading} aria-busy={loading || undefined} className={buttonClass(variant, size, block, className)} {...rest}>
            {loading ? <Spinner /> : icon}
            {children}
            {iconEnd}
        </button>
    );
});

interface LinkButtonProps {
    href: string;
    variant?: ButtonVariant;
    size?: ButtonSize;
    icon?: ReactNode;
    block?: boolean;
    className?: string;
    children: ReactNode;
    /** Inertia method (default GET). */
    method?: 'get' | 'post';
}

/** An Inertia <Link> that looks like a Button (navigation must be a link, not a button). */
export function LinkButton({ href, variant = 'secondary', size = 'md', icon, block, className, children, method }: LinkButtonProps) {
    return (
        <Link href={href} method={method} as={method === 'post' ? 'button' : undefined} className={buttonClass(variant, size, block, className)}>
            {icon}
            {children}
        </Link>
    );
}

export interface IconButtonProps extends Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'children'> {
    /** Accessible name; also shown as a tooltip. Required: icon-only controls must be labelled. */
    label: string;
    icon: ReactNode;
    variant?: 'ghost' | 'secondary' | 'tinted' | 'danger-ghost';
    size?: 'sm' | 'md';
    badge?: number | string | null;
}

/** Round icon-only button (40 px phone / 36 px desktop hit area). */
export const IconButton = forwardRef<HTMLButtonElement, IconButtonProps>(function IconButton(
    { label, icon, variant = 'ghost', size = 'md', badge, className, type = 'button', ...rest },
    ref,
) {
    return (
        <button
            ref={ref}
            type={type}
            aria-label={label}
            title={label}
            className={cn(
                'relative grid shrink-0 place-items-center rounded-full transition duration-150 active:scale-[0.94] disabled:pointer-events-none disabled:opacity-45',
                size === 'md' ? 'size-10 lg:size-9' : 'size-8',
                variants[variant],
                variant === 'ghost' && 'text-ink-2',
                className,
            )}
            {...rest}
        >
            {icon}
            {badge !== undefined && badge !== null && badge !== 0 ? (
                <span className="absolute -end-0.5 -top-0.5 grid h-[18px] min-w-[18px] place-items-center rounded-full bg-danger-solid px-1 text-[10px] leading-none font-semibold text-white ring-2 ring-[var(--bg)]">
                    {typeof badge === 'number' && badge > 99 ? '99+' : badge}
                </span>
            ) : null}
        </button>
    );
});
