import { Link } from '@inertiajs/react';
import {
    Calculator,
    ChartNoAxesCombined,
    LayoutGrid,
    Trophy,
    Wallet,
} from 'lucide-react';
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
import { index as footballIndex } from '@/routes/football';
import { index as parlayIndex } from '@/routes/parlays';
import { index as portfolioIndex } from '@/routes/portfolio';
import { estadisticas } from '@/routes/public';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    { title: 'Resumen', href: home(), icon: LayoutGrid },
    { title: 'Fútbol', href: footballIndex(), icon: Trophy },
    { title: 'Estadísticas', href: estadisticas(), icon: ChartNoAxesCombined },
    { title: 'Parlay', href: parlayIndex(), icon: Calculator },
    { title: 'Portafolio', href: portfolioIndex(), icon: Wallet },
];

export function AppSidebar() {
    return (
        <Sidebar
            collapsible="icon"
            variant="inset"
            className="border-white/10 bg-canvas text-white"
        >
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
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
