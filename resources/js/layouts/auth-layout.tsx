import {
    BarChartOutlined,
    CheckCircleOutlined,
    LockOutlined,
    LoginOutlined,
    MailOutlined,
    ThunderboltOutlined,
    UserAddOutlined,
} from '@ant-design/icons';
import { Link, usePage } from '@inertiajs/react';
import { ConfigProvider, theme } from 'antd';
import type { ReactNode } from 'react';
import DashboardLogo from '@/components/layout/DashboardLogo';
import { home } from '@/routes';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: ReactNode;
}) {
    const { component } = usePage();
    const registration =
        component === 'auth/register' ||
        component === 'public/registrarme/page';
    const icon = registration ? (
        <UserAddOutlined />
    ) : component === 'auth/login' ||
      component === 'public/iniciar_sesion/page' ? (
        <LoginOutlined />
    ) : component.includes('verify') || component.includes('forgot') ? (
        <MailOutlined />
    ) : (
        <LockOutlined />
    );

    return (
        <ConfigProvider
            theme={{
                algorithm: theme.darkAlgorithm,
                token: {
                    colorPrimary: '#22c55e',
                    colorBgContainer: '#1a222b',
                    colorBorder: '#303943',
                    colorText: '#f5f5f5',
                    borderRadius: 10,
                },
            }}
        >
            <main className="relative isolate min-h-svh overflow-hidden bg-[#070c10] px-5 py-8 text-white">
                <div className="pointer-events-none absolute -top-32 -left-32 size-96 rounded-full bg-green-500/10 blur-3xl" />
                <div className="pointer-events-none absolute -right-36 -bottom-36 size-96 rounded-full bg-green-500/10 blur-3xl" />
                <div
                    className={
                        'relative mx-auto grid min-h-[calc(100dvh-64px)] max-w-7xl overflow-hidden rounded-[28px] border border-white/5 bg-[#0b1117] shadow-2xl shadow-black/40 ' +
                        (registration
                            ? 'lg:grid-cols-[470px_1fr]'
                            : 'lg:grid-cols-[1fr_470px]')
                    }
                >
                    <aside
                        className={
                            'hidden flex-col bg-[#080e13] p-8 lg:flex ' +
                            (registration
                                ? 'border-l border-white/5 lg:order-2'
                                : 'border-r border-white/5')
                        }
                    >
                        <Link
                            href={home()}
                            aria-label="Volver al resumen de Strataz"
                            className="self-start"
                        >
                            <DashboardLogo />
                        </Link>
                        <div className="flex flex-1 items-center py-12">
                            <div className="max-w-xl">
                                <p className="mb-4 text-sm font-semibold text-green-400">
                                    NFL · Premier League
                                </p>
                                <h1 className="mb-4 text-4xl leading-tight font-black text-white xl:text-5xl">
                                    {registration
                                        ? 'Crea tu cuenta y explora tus análisis deportivos.'
                                        : 'Entra a tu panel de análisis y pronósticos.'}
                                </h1>
                                <p className="max-w-lg text-base leading-7 text-white/60">
                                    Consulta partidos, estadísticas, cuotas y
                                    recomendaciones de IA desde Strataz.
                                </p>
                                <div className="mt-10 grid gap-4 sm:grid-cols-3">
                                    <Feature
                                        icon={<BarChartOutlined />}
                                        title="Estadísticas"
                                        description="Datos de los partidos"
                                    />
                                    <Feature
                                        icon={<ThunderboltOutlined />}
                                        title="Picks IA"
                                        description="Análisis con fuentes"
                                    />
                                    <Feature
                                        icon={<CheckCircleOutlined />}
                                        title="Historial"
                                        description="Resultados registrados"
                                    />
                                </div>
                            </div>
                        </div>
                    </aside>
                    <div
                        className={
                            'flex items-center justify-center px-5 py-8 sm:px-8 ' +
                            (registration ? 'lg:order-1' : '')
                        }
                    >
                        <div className="w-full max-w-[410px]">
                            <Link
                                href={home()}
                                className="mb-8 flex justify-center lg:hidden"
                            >
                                <DashboardLogo />
                            </Link>
                            <section className="rounded-3xl border border-white/10 bg-[#111820] p-6 shadow-2xl shadow-black/30 sm:p-7">
                                <Link
                                    href={home()}
                                    className="mb-5 inline-flex text-sm text-white/55 transition hover:text-green-400"
                                >
                                    ← Volver al resumen
                                </Link>
                                <div className="mb-7 text-center">
                                    <div className="mx-auto mb-4 flex size-14 items-center justify-center rounded-2xl border border-green-500/30 bg-green-500/10 text-2xl text-green-400">
                                        {icon}
                                    </div>
                                    <h2 className="mb-2 text-2xl font-bold text-white">
                                        {title}
                                    </h2>
                                    <p className="text-sm leading-6 text-white/55">
                                        {description}
                                    </p>
                                </div>
                                {children}
                            </section>
                        </div>
                    </div>
                </div>
            </main>
        </ConfigProvider>
    );
}

function Feature({
    icon,
    title,
    description,
}: {
    icon: ReactNode;
    title: string;
    description: string;
}) {
    return (
        <div className="rounded-2xl border border-white/5 bg-[#111820] p-4">
            <div className="mb-3 flex size-11 items-center justify-center rounded-xl bg-green-500/10 text-xl text-green-400">
                {icon}
            </div>
            <p className="font-bold text-white">{title}</p>
            <p className="mt-1 text-sm text-white/45">{description}</p>
        </div>
    );
}
