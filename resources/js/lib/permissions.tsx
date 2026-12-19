import { useMemo, type ReactNode } from 'react';
import { useShared } from '@/lib/shared';

export interface PermissionApi {
    /** True when the user holds ALL listed permissions. */
    can: (perm: string | ReadonlyArray<string>) => boolean;
    /** True when the user holds AT LEAST ONE of the permissions. */
    canAny: (perms: ReadonlyArray<string>) => boolean;
    hasRole: (role: string) => boolean;
    permissions: ReadonlySet<string>;
}

/** Effective permissions come from the server (`auth.permissions`). The UI only hides; the server enforces (403). */
export function usePermission(): PermissionApi {
    const auth = useShared().auth;
    const permissions = auth?.permissions;
    const roles = auth?.roles;
    return useMemo(() => {
        const set = new Set(permissions ?? []);
        const roleSet = new Set(roles ?? []);
        return {
            permissions: set,
            can: (perm) => (typeof perm === 'string' ? set.has(perm) : perm.every((p) => set.has(p))),
            canAny: (perms) => perms.some((p) => set.has(p)),
            hasRole: (role) => roleSet.has(role),
        };
    }, [permissions, roles]);
}

interface CanProps {
    /** Required permission(s): all of them. */
    perm?: string | ReadonlyArray<string>;
    /** Alternatively: any one of these. */
    any?: ReadonlyArray<string>;
    fallback?: ReactNode;
    children: ReactNode;
}

/** `<Can perm="students.create"><Button>New student</Button></Can>` */
export function Can({ perm, any, fallback = null, children }: CanProps) {
    const { can, canAny } = usePermission();
    const ok = (perm === undefined || can(perm)) && (any === undefined || canAny(any));
    return <>{ok ? children : fallback}</>;
}
