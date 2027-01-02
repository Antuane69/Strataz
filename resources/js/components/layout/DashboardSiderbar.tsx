import { Link, usePage } from '@inertiajs/react';
import { Calculator, ChartNoAxesCombined, Wallet } from 'lucide-react';
import { home } from '@/routes';
import { index as footballIndex } from '@/routes/football';
import { index as parlayIndex } from '@/routes/parlays';
import { index as portfolioIndex } from '@/routes/portfolio';
import { estadisticas } from '@/routes/public';
import DashboardLogo from './DashboardLogo';

export default function DashboardSidebar({
    sportsCount,
    mobile = false,
    onNavigate,
}: {
    sportsCount?: { nfl: number; football: number };
    mobile?: boolean;
    onNavigate?: () => void;
}) {
    const {
        url,
        props: { auth },
    } = usePage();
    const pathname = url.split('?')[0] ?? '/';
    const selectedSport = new URLSearchParams(url.split('?')[1] ?? '').get(
        'sport',
    );
    const bothSportsSelected =
        pathname === home.url() && selectedSport !== 'nfl';
    const nflActive =
        pathname === home.url() &&
        (selectedSport === 'nfl' || bothSportsSelected);
    const footballActive = pathname.startsWith('/futbol') || bothSportsSelected;
    const portfolioActive = url.startsWith('/portafolio');
    const statisticsActive = url.split('?')[0] === estadisticas.url();
    const parlayActive = url.split('?')[0] === parlayIndex.url();
    const asideClassName = mobile
        ? 'pixelstats-sidebar w-full shrink-0 border-r border-brand-500/15'
        : 'pixelstats-sidebar hidden w-[300px] shrink-0 border-r border-brand-500/15 p-5 xl:block';
    const contentClassName = mobile ? 'space-y-5' : 'sticky top-5 space-y-5';

    return (
        <aside className={asideClassName}>
            <div className={contentClassName}>
                <DashboardLogo />
                {/* <nav className="space-y-2">
          {menuNavegacionUsuario.map((item) => (
            <button
              key={item.label}
              className={[
                "flex w-full items-center gap-3 rounded-xl px-4 py-3 text-sm transition",
                item.active
                  ? "bg-brand-500/10 text-brand-400"
                  : "text-white/70 hover:bg-white/5 hover:text-white",
              ].join(" ")}
            >
              {item.icon}
              {item.label}
            </button>
          ))}
        </nav> */}

                <div className="rounded-2xl border border-white/5 bg-surface p-5 shadow-xl shadow-black/20">
                    <h3 className="mb-5 text-xs font-bold tracking-wide text-brand-400 uppercase">
                        Deportes
                    </h3>

                    <div className="space-y-2">
                        {/* <button
              className="flex w-full items-center justify-between rounded-xl px-2 py-2.5 text-sm text-white/80 transition hover:bg-white/[0.04] hover:text-white"
            >
              <Flex align="center" gap={18}>
                <span className="text-lg"><FilterOutlined style={{fontSize: "15px", color: "var(--color-success-400)"}}/></span>
                TODOS
              </Flex>
            </button> */}

                        {/* {sports.map((sport) => (
              <button
                key={sport.name}
                className="flex w-full items-center justify-between rounded-xl px-2 py-2.5 text-sm text-white/80 transition hover:bg-white/[0.04] hover:text-white"
              >
                <span className="flex items-center gap-3">
                  <span className="text-lg">{sport.icon}</span>
                  {sport.name}
                </span>

                <span className="rounded-lg bg-white/[0.06] px-2 py-1 text-xs text-white/80">
                  {sport.count}
                </span>
              </button>
            ))} */}
                        <Link
                            href={home.url({ query: { sport: 'nfl' } })}
                            onClick={onNavigate}
                            className={
                                'flex w-full items-center justify-between gap-2 rounded-xl px-3 py-3 text-sm font-semibold ' +
                                (nflActive
                                    ? 'bg-brand-500/10 text-brand-400'
                                    : 'text-white/70 hover:bg-white/5')
                            }
                            aria-current={nflActive ? 'page' : undefined}
                        >
                            <span className="flex items-center gap-2">
                                <span>🏈</span> Fútbol americano
                            </span>
                            {nflActive && sportsCount !== undefined && (
                                <span className="rounded-md bg-brand-500/15 px-2 py-1 text-xs">
                                    {sportsCount.nfl}
                                </span>
                            )}
                        </Link>
                        <Link
                            href={footballIndex.url()}
                            onClick={onNavigate}
                            className={
                                'flex w-full items-center justify-between gap-2 rounded-xl px-3 py-3 text-sm font-semibold ' +
                                (footballActive
                                    ? 'bg-brand-500/10 text-brand-400'
                                    : 'text-white/70 hover:bg-white/5')
                            }
                            aria-current={footballActive ? 'page' : undefined}
                        >
                            <span className="flex items-center gap-2">
                                <span>⚽</span> Fútbol
                            </span>
                            {footballActive && sportsCount !== undefined && (
                                <span className="rounded-md bg-brand-500/15 px-2 py-1 text-xs">
                                    {sportsCount.football}
                                </span>
                            )}
                        </Link>
                    </div>
                </div>
                <div className="rounded-2xl border border-white/5 bg-surface p-5 shadow-xl shadow-black/20">
                    <h3 className="mb-3 text-xs font-bold tracking-wide text-brand-400 uppercase">
                        Plataforma
                    </h3>
                    <Link
                        href={estadisticas.url()}
                        onClick={onNavigate}
                        aria-current={statisticsActive ? 'page' : undefined}
                        className={
                            'flex items-center gap-2 rounded-xl px-3 py-3 text-sm font-semibold ' +
                            (statisticsActive
                                ? 'bg-brand-500/10 text-brand-400'
                                : 'text-white/70 hover:bg-white/5')
                        }
                    >
                        <ChartNoAxesCombined size={17} /> Estadísticas
                    </Link>
                    <Link
                        href={parlayIndex.url()}
                        onClick={onNavigate}
                        aria-current={parlayActive ? 'page' : undefined}
                        className={
                            'mt-1 flex items-center gap-2 rounded-xl px-3 py-3 text-sm font-semibold ' +
                            (parlayActive
                                ? 'bg-brand-500/10 text-brand-400'
                                : 'text-white/70 hover:bg-white/5')
                        }
                    >
                        <Calculator size={17} /> Constructor de parlays
                    </Link>
                </div>
                {auth.user && (
                    <div className="rounded-2xl border border-white/5 bg-surface p-5 shadow-xl shadow-black/20">
                        <h3 className="mb-3 text-xs font-bold tracking-wide text-brand-400 uppercase">
                            Mi espacio
                        </h3>
                        <Link
                            href={portfolioIndex.url()}
                            onClick={onNavigate}
                            aria-current={portfolioActive ? 'page' : undefined}
                            className={
                                'flex items-center gap-2 rounded-xl px-3 py-3 text-sm font-semibold ' +
                                (portfolioActive
                                    ? 'bg-brand-500/10 text-brand-400'
                                    : 'text-white/70 hover:bg-white/5')
                            }
                        >
                            <Wallet size={17} /> Portafolio de apuestas
                        </Link>
                    </div>
                )}

                {/* <div className="rounded-2xl border border-white/5 bg-surface p-5 text-center shadow-xl shadow-black/20">
          <div className="mb-4 flex items-center gap-2 text-left">
            <StarFilled className="text-warning-400" />
            <h3 className="text-sm font-bold uppercase tracking-wide">
              Mis favoritos
            </h3>
          </div>

          <p className="mx-auto max-w-[220px] text-sm leading-6 text-white/55">
            Agrega tus equipos o jugadores favoritos para verlos aquí.
          </p>

          {!user && (
            <Link href="/iniciar_sesion">
              <Button
                block
                className="mt-6 border-brand-500/70 bg-transparent text-brand-400 hover:!border-brand-400 hover:!text-brand-600"
                icon={<LoginOutlined />}
              >
                Iniciar sesión
              </Button>
            </Link>
          )}
        </div> */}

                <br></br>
            </div>
        </aside>
    );
}
