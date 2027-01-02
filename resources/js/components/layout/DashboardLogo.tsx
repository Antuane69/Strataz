import { Link } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';
import { home } from '@/routes';

export default function DashboardLogo({ className }: { className?: string }) {
    return (
        <Link
            href={home()}
            prefetch
            aria-label="Ir al resumen de PixelStats"
            className={cn('flex shrink-0 items-center gap-2.5', className)}
        >
            <AppLogoIcon alt="" className="size-11 shrink-0" />
            <span className="text-xl font-extrabold tracking-tight text-white">
                Pixel<span className="text-brand-400">Stats</span>
            </span>
        </Link>
    );
}
