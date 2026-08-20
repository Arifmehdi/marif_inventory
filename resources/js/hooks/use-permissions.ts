import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';

/**
 * Read the signed-in user's roles and permissions off the shared Inertia props.
 *
 * These checks only decide what the interface offers. Every route is also
 * gated server-side, so hiding a button here is convenience, not security.
 */
export function usePermissions() {
    const { auth } = usePage().props;

    return useMemo(() => {
        const permissions = new Set(auth?.permissions ?? []);
        const roles = new Set(auth?.roles ?? []);

        return {
            /** True when the user holds the given permission. */
            can: (permission: string) => permissions.has(permission),
            /** True when the user holds at least one of the given permissions. */
            canAny: (...names: string[]) =>
                names.some((name) => permissions.has(name)),
            /** True when the user is assigned the given role. */
            hasRole: (role: string) => roles.has(role),
            isAdmin: roles.has('Admin'),
            roles: [...roles],
            permissions: [...permissions],
        };
    }, [auth]);
}
