import { Link } from '@inertiajs/react';
import { House, Mail, MessageCircle } from 'lucide-react';
import { home } from '@/routes';

const contactMessage =
    'Hola, quiero comunicarme con PixelStats. ¿Me pueden ayudar, por favor?';
const emailHref = `mailto:pixelperfect.nacif@gmail.com?subject=${encodeURIComponent('Contacto con PixelStats')}&body=${encodeURIComponent(contactMessage)}`;
const whatsappHref = `https://wa.me/523221974630?text=${encodeURIComponent(contactMessage)}`;
const contactLinkClass =
    'flex size-9 items-center justify-center rounded-full border border-brand-400/20 bg-brand-400/10 text-brand-300 transition-colors hover:border-brand-400/40 hover:bg-brand-400/20 focus-visible:ring-2 focus-visible:ring-brand-300 focus-visible:outline-none';

export default function DashboardFooter() {
    const currentYear = new Date().getFullYear();

    return (
        <footer className="mt-auto border-t border-white/5 bg-canvas/95 px-5 py-4 backdrop-blur sm:px-6">
            <div className="mx-auto flex w-full max-w-7xl flex-col items-center justify-between gap-3 text-center sm:flex-row sm:text-left">
                <div className="grid gap-0.5">
                    <Link
                        href={home()}
                        aria-label="Volver al resumen de PixelStats"
                        className="w-fit text-sm font-semibold tracking-tight text-white transition hover:text-brand-300"
                    >
                        PixelStats
                    </Link>
                    <p className="text-[11px] leading-4 text-white/50">
                        © {currentYear} PixelStats. Todos los derechos
                        reservados.
                    </p>
                    <p className="text-[11px] leading-4 text-white/50">
                        Estadísticas y análisis deportivos para tus pronósticos.
                    </p>
                </div>

                <nav
                    className="flex items-center gap-2"
                    aria-label="Enlaces de contacto"
                >
                    <Link
                        href={home()}
                        className={contactLinkClass}
                        aria-label="Ir al inicio"
                        title="Inicio"
                    >
                        <House className="size-4" aria-hidden="true" />
                    </Link>
                    <a
                        href={emailHref}
                        className={contactLinkClass}
                        aria-label="Enviar correo a PixelStats"
                        title="Correo electrónico"
                    >
                        <Mail className="size-4" aria-hidden="true" />
                    </a>
                    <a
                        href={whatsappHref}
                        target="_blank"
                        rel="noreferrer"
                        className={contactLinkClass}
                        aria-label="Contactar a PixelStats por WhatsApp"
                        title="WhatsApp"
                    >
                        <MessageCircle className="size-4" aria-hidden="true" />
                    </a>
                </nav>
            </div>
        </footer>
    );
}
