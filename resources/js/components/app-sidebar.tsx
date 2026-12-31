import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, Settings, Trophy, Wallet } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { home } from '@/routes';
import { index as adminIndex } from '@/routes/admin';
import { index as footballIndex } from '@/routes/football';
import { index as portfolioIndex } from '@/routes/portfolio';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    { title: 'Resumen', href: home(), icon: LayoutGrid },
    { title: 'Fútbol', href: footballIndex(), icon: Trophy },
    { title: 'Portafolio', href: portfolioIndex(), icon: Wallet },
];

export function AppSidebar() {
    const { auth } = usePage().props;
    const navItems = auth.canManageContent
        ? [
              ...mainNavItems,
              { title: 'Administración', href: adminIndex(), icon: Settings },
          ]
        : mainNavItems;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={home()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={navItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
