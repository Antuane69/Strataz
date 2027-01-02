import { createInertiaApp } from '@inertiajs/react';
import { ConfigProvider } from 'antd';
import type { ReactNode } from 'react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme, useAppearance } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { AppAlertsProvider } from '@/lib/app-alerts';
import { pixelStatsTheme, themeColor } from '@/lib/theme';
import PublicLayout from './layouts/public_layout/public-layout';

const configuredName = import.meta.env.VITE_APP_NAME || 'PixelStats';
const appName =
    configuredName.toLowerCase() === 'strataz' ? 'PixelStats' : configuredName;

function ApplicationTheme({ children }: { children: ReactNode }) {
    const { resolvedAppearance } = useAppearance();

    return (
        <ConfigProvider theme={pixelStatsTheme(resolvedAppearance === 'dark')}>
            {children}
        </ConfigProvider>
    );
}

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name === 'public/futbol/page':
                return null;
            case name === 'public/iniciar_sesion/page':
            case name === 'public/registrarme/page':
                return AuthLayout;
            case name.startsWith('public/'):
            case name.startsWith('portfolio/'):
            case name.startsWith('account/'):
                return PublicLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <ApplicationTheme>
                <TooltipProvider delayDuration={0}>
                    <AppAlertsProvider>
                        {app}
                        <Toaster />
                    </AppAlertsProvider>
                </TooltipProvider>
            </ApplicationTheme>
        );
    },
    progress: {
        color: themeColor('brand-500'),
    },
});

// This will set light / dark mode on load...
initializeTheme();
