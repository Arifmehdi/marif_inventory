import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

/** A menu group as sent by the server, already filtered by permission. */
export type NavGroup = {
    label: string;
    items: {
        title: string;
        href: string;
        icon: string;
        permission: string;
    }[];
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Hide the item unless the signed-in user holds this permission. */
    permission?: string;
};
