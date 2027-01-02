import AppLogoIcon from '@/components/app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <AppLogoIcon alt="" className="size-9 shrink-0" />
            <div className="grid flex-1 text-left text-base font-bold tracking-tight">
                <span className="truncate">
                    Pixel<span className="text-brand-600 dark:text-brand-400">Stats</span>
                </span>
            </div>
        </>
    );
}
