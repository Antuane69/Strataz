import { TrophyOutlined } from '@ant-design/icons';
import { Link, usePage } from '@inertiajs/react';
import { Flex } from 'antd';
import { Menu } from 'lucide-react';
import { useState } from 'react';
import {
    Sheet,
    SheetContent,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { home } from '@/routes';
import DashboardLogo from './DashboardLogo';
import DashboardSidebar from './DashboardSiderbar';
import DashboardUsuarioConectado from './DashboardUsuarioConectado';

const menuNavegacionUsuario = [
    {
        label: 'Resumen',
        icon: <TrophyOutlined />,
        ruta: home.url(),
    },
];

export default function DashboardHeader() {
    const { url } = usePage();
    const pathname = url.split('?')[0] ?? '/';
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

    const esRutaActiva = (ruta: string) => {
        if (ruta === home.url()) {
            return pathname === '/' || pathname.startsWith('/detalle/');
        }

        return pathname === ruta || pathname.startsWith(`${ruta}/`);
    };

    return (
        <header className="pixelstats-header sticky top-0 z-30 border-b border-brand-500/15 px-5 py-4 backdrop-blur">
            <Flex align="center" justify="space-between" gap={20}>
                <div className="hidden items-center gap-10 xl:flex">
                    <nav className="flex items-center gap-7">
                        {menuNavegacionUsuario.map((item) => {
                            const activo = esRutaActiva(item.ruta);

                            return (
                                <Link
                                    key={item.label}
                                    href={item.ruta}
                                    className={[
                                        'relative cursor-pointer text-sm font-medium transition hover:!text-brand-400',
                                        activo
                                            ? '!text-brand-400'
                                            : '!text-white/80',
                                    ].join(' ')}
                                >
                                    <Flex align="center" gap={8}>
                                        {item.icon}
                                        {item.label}
                                    </Flex>

                                    {activo && (
                                        <span className="absolute -bottom-5 left-0 h-[2px] w-full rounded-full bg-brand-500" />
                                    )}
                                </Link>
                            );
                        })}
                    </nav>
                </div>

                <div className="flex items-center gap-3 xl:hidden">
                    <Sheet
                        open={mobileMenuOpen}
                        onOpenChange={setMobileMenuOpen}
                    >
                        <SheetTrigger asChild>
                            <button
                                type="button"
                                aria-label="Abrir menú lateral"
                                className="grid size-10 place-items-center rounded-lg border border-white/10 text-white/80 transition hover:bg-white/5 hover:text-white"
                            >
                                <Menu size={19} />
                            </button>
                        </SheetTrigger>
                        <SheetContent
                            side="left"
                            className="pixelstats-sidebar w-[300px] border-r border-brand-500/15 p-5 text-white sm:max-w-[300px]"
                        >
                            <SheetTitle className="sr-only">
                                Navegación
                            </SheetTitle>
                            <DashboardSidebar
                                mobile
                                onNavigate={() => setMobileMenuOpen(false)}
                            />
                        </SheetContent>
                    </Sheet>
                    <DashboardLogo />
                </div>

                <div className="flex flex-1 items-center justify-end gap-4">
                    <DashboardUsuarioConectado />
                </div>
            </Flex>
        </header>
    );
}
