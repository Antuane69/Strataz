import {
    BarChartOutlined,
    CalculatorOutlined,
    SettingOutlined,
    TrophyOutlined,
    WalletOutlined,
} from '@ant-design/icons';
import { Link, usePage } from '@inertiajs/react';
import { Flex } from 'antd';
import { home } from '@/routes';
import { index as adminIndex } from '@/routes/admin';
import { index as footballIndex } from '@/routes/football';
import { index as parlayIndex } from '@/routes/parlays';
import { index as portfolioIndex } from '@/routes/portfolio';
import { estadisticas } from '@/routes/public';
import DashboardLogo from './DashboardLogo';
import DashboardUsuarioConectado from './DashboardUsuarioConectado';

export default function DashboardHeader() {
    const {
        url,
        props: { auth },
    } = usePage();
    const pathname = url.split('?')[0] ?? '/';
    const footballActive = pathname.startsWith('/futbol');
    const portfolioActive = pathname.startsWith('/portafolio');
    const statisticsActive = pathname === estadisticas.url();
    const parlayActive = pathname === parlayIndex.url();
    const menuNavegacionUsuario = [
        {
            label: 'Resumen',
            icon: <TrophyOutlined />,
            ruta: footballActive ? footballIndex.url() : home.url(),
        },
        {
            label: 'Estadísticas',
            icon: <BarChartOutlined />,
            ruta: estadisticas.url(),
        },
        {
            label: 'Parlays',
            icon: <CalculatorOutlined />,
            ruta: parlayIndex.url(),
        },
        ...(auth.user
            ? [
                  {
                      label: 'Portafolio',
                      icon: <WalletOutlined />,
                      ruta: portfolioIndex.url(),
                  },
              ]
            : []),
        ...(auth.canManageContent
            ? [
                  {
                      label: 'Administración',
                      icon: <SettingOutlined />,
                      ruta: adminIndex.url(),
                  },
              ]
            : []),
    ];

    const esRutaActiva = (ruta: string) => {
        if (ruta === '/') {
            return pathname === '/' || pathname.startsWith('/detalle/');
        }

        return pathname === ruta || pathname.startsWith(`${ruta}/`);
    };

    return (
        <header className="sticky top-0 z-30 border-b border-white/5 bg-[#070c10]/90 px-5 py-4 backdrop-blur">
            <Flex align="center" justify="space-between" gap={20}>
                <div className="hidden items-center gap-10 xl:flex">
                    {/* <DashboardLogo /> */}

                    <nav className="flex items-center gap-7">
                        {menuNavegacionUsuario.map((item) => {
                            const activo = esRutaActiva(item.ruta);

                            return (
                                <Link
                                    key={item.label}
                                    href={item.ruta}
                                    className={[
                                        'relative cursor-pointer text-sm font-medium transition hover:!text-green-400',
                                        activo
                                            ? '!text-green-400'
                                            : '!text-white/80',
                                    ].join(' ')}
                                >
                                    <Flex align="center" gap={8}>
                                        {item.icon}
                                        {item.label}
                                    </Flex>

                                    {activo && (
                                        <span className="absolute -bottom-5 left-0 h-[2px] w-full rounded-full bg-green-500" />
                                    )}
                                </Link>
                            );
                        })}
                    </nav>
                </div>

                <div className="xl:hidden">
                    <Link href={home.url()}>
                        <DashboardLogo />
                    </Link>
                </div>

                <div className="flex flex-1 items-center justify-end gap-4">
                    {/* <Input
            className="hidden max-w-[320px] border-white/10 bg-white/[0.04] text-white placeholder:text-white/35 md:flex"
            placeholder="Buscar equipos, jugadores..."
            suffix={<SearchOutlined className="text-white/60" />}
          /> */}

                    {/* <BellOutlined className="text-lg text-white/70 md:hidden" /> */}

                    <DashboardUsuarioConectado />

                    {/* <Avatar className="md:hidden" icon={<UserOutlined />} /> */}
                </div>
            </Flex>
            <nav
                className="mt-3 flex flex-wrap gap-2 text-sm xl:hidden"
                aria-label="Navegación"
            >
                <Link
                    href={home.url()}
                    className={
                        'rounded-lg px-3 py-2 ' +
                        (!footballActive &&
                        !portfolioActive &&
                        !statisticsActive &&
                        !parlayActive
                            ? 'bg-green-500/10 text-green-400'
                            : 'text-white/70')
                    }
                >
                    🏈 Fútbol americano
                </Link>
                <Link
                    href={footballIndex.url()}
                    className={
                        'rounded-lg px-3 py-2 ' +
                        (footballActive
                            ? 'bg-green-500/10 text-green-400'
                            : 'text-white/70')
                    }
                >
                    ⚽ Fútbol
                </Link>
                <Link
                    href={estadisticas.url()}
                    aria-current={statisticsActive ? 'page' : undefined}
                    className={
                        'rounded-lg px-3 py-2 ' +
                        (statisticsActive
                            ? 'bg-green-500/10 text-green-400'
                            : 'text-white/70')
                    }
                >
                    <BarChartOutlined /> Estadísticas
                </Link>
                <Link
                    href={parlayIndex.url()}
                    aria-current={parlayActive ? 'page' : undefined}
                    className={
                        'rounded-lg px-3 py-2 ' +
                        (parlayActive
                            ? 'bg-green-500/10 text-green-400'
                            : 'text-white/70')
                    }
                >
                    <CalculatorOutlined /> Parlays
                </Link>
                {auth.user && (
                    <Link
                        href={portfolioIndex.url()}
                        className={
                            'rounded-lg px-3 py-2 ' +
                            (portfolioActive
                                ? 'bg-green-500/10 text-green-400'
                                : 'text-white/70')
                        }
                        aria-current={portfolioActive ? 'page' : undefined}
                    >
                        <WalletOutlined /> Portafolio
                    </Link>
                )}
            </nav>
        </header>
    );
}
