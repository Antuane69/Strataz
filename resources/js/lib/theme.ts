import { theme } from 'antd';
import type { ThemeConfig } from 'antd';
import paletteCss from '../../css/theme.css?raw';

// Ant Design's color algorithms need resolved colors. Read the same static
// palette that Tailwind and CSS use so both client and SSR get identical tokens.
const colors = Object.fromEntries(
    Array.from(
        paletteCss.matchAll(/--color-([\w-]+):\s*(#[0-9a-f]{3,8});/gi),
        (match) => [match[1], match[2]],
    ),
);

export function themeColor(name: string): string {
    return colors[name];
}

export function pixelStatsTheme(dark = false, borderRadius = 8): ThemeConfig {
    return {
        algorithm: dark ? theme.darkAlgorithm : theme.defaultAlgorithm,
        token: {
            colorPrimary: themeColor(dark ? 'brand-500' : 'brand-primary'),
            colorPrimaryHover: themeColor(dark ? 'brand-600' : 'brand-700'),
            colorLink: themeColor(dark ? 'brand-400' : 'brand-700'),
            colorSuccess: themeColor(dark ? 'success-400' : 'success-700'),
            colorError: themeColor(dark ? 'danger-400' : 'danger-600'),
            colorWarning: themeColor('warning-500'),
            colorInfo: themeColor('info-500'),
            colorBgContainer: themeColor(dark ? 'surface' : 'paper-raised'),
            colorBgElevated: themeColor(dark ? 'raised' : 'paper-raised'),
            colorBorder: themeColor(dark ? 'line-strong' : 'muted-200'),
            colorText: themeColor(dark ? 'muted-50' : 'ink'),
            colorTextSecondary: themeColor(dark ? 'muted-300' : 'muted-600'),
            borderRadius,
        },
    };
}
