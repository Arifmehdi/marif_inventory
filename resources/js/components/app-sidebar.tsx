import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Banknote,
    Book,
    BookOpen,
    Boxes,
    CalendarClock,
    Factory,
    Folder,
    LayoutGrid,
    Package,
    Receipt,
    Ruler,
    Scale,
    ScanLine,
    Settings2,
    ShieldCheck,
    ShoppingBag,
    Tag,
    Truck,
    UserRound,
    Users,
    Wallet,
    Warehouse,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { dashboard } from '@/routes';

/** Icon names come from the server-side menu definition. */
const icons: Record<string, LucideIcon> = {
    layout: LayoutGrid,
    package: Package,
    folder: Folder,
    tag: Tag,
    ruler: Ruler,
    boxes: Boxes,
    'calendar-clock': CalendarClock,
    'scan-line': ScanLine,
    'arrow-left-right': ArrowLeftRight,
    truck: Truck,
    warehouse: Warehouse,
    'shopping-bag': ShoppingBag,
    factory: Factory,
    receipt: Receipt,
    'user-round': UserRound,
    banknote: Banknote,
    wallet: Wallet,
    book: Book,
    'book-open': BookOpen,
    scale: Scale,
    users: Users,
    'shield-check': ShieldCheck,
    settings: Settings2,
};

export function AppSidebar() {
    const { navigation } = usePage().props;
    const { isCurrentUrl } = useCurrentUrl();

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {(navigation ?? []).map((group) => (
                    <SidebarGroup key={group.label} className="px-2 py-0">
                        <SidebarGroupLabel>{group.label}</SidebarGroupLabel>
                        <SidebarMenu>
                            {group.items.map((item) => {
                                const Icon = icons[item.icon] ?? Boxes;

                                return (
                                    <SidebarMenuItem key={item.href}>
                                        <SidebarMenuButton
                                            asChild
                                            isActive={isCurrentUrl(item.href)}
                                            tooltip={{ children: item.title }}
                                        >
                                            <Link href={item.href} prefetch>
                                                <Icon />
                                                <span>{item.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                );
                            })}
                        </SidebarMenu>
                    </SidebarGroup>
                ))}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
