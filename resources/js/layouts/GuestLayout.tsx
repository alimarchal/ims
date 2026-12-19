import type { ReactNode } from 'react';
import { AuthCardLayout, AuthSimpleLayout, AuthSplitLayout } from '@/layouts/auth/AuthLayouts';

export type AuthVariant = 'simple' | 'card' | 'split';

/**
 * Auth pages (login, forgot / reset password, two-factor): the Laravel starter kit's `AuthLayout`, which picks one of the three
 * templates. Default `card`; the login page uses `split`, the two-factor challenge `simple`.
 */
export default function GuestLayout({ variant = 'card', ...props }: { title: string; subtitle?: ReactNode; children: ReactNode; footer?: ReactNode; variant?: AuthVariant }) {
    if (variant === 'split') return <AuthSplitLayout {...props} />;
    if (variant === 'simple') return <AuthSimpleLayout {...props} />;
    return <AuthCardLayout {...props} />;
}
