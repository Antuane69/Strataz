import { UserOutlined } from '@ant-design/icons';
import { Link, router, usePage } from '@inertiajs/react';
import { Avatar, Button, Dropdown, Space } from 'antd';
import { home, login, logout } from '@/routes';
import { index as adminIndex } from '@/routes/admin';
import { index as portfolioIndex } from '@/routes/portfolio';
import { edit } from '@/routes/profile';
import { notice } from '@/routes/verification';

export default function DashboardUsuarioConectado() {
    const { auth } = usePage().props;
    const user = auth.user;
    const fullName = user?.name || user?.email || 'Usuario';
    const initials = fullName
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase() || '')
        .join('');

    function onMenuClick({ key }: { key: string }) {
        switch (key) {
            case 'summary':
                router.visit(home.url());
                break;
            case 'profile':
                router.visit(edit.url());
                break;
            case 'portfolio':
                router.visit(portfolioIndex.url());
                break;
            case 'admin':
                router.visit(adminIndex.url());
                break;
            case 'verify':
                router.visit(notice.url());
                break;
            case 'logout':
                router.flushAll();
                router.post(logout.url());
                break;
        }
    }

    if (!user) {
        return (
            <Link
                href={login()}
                aria-label="Iniciar sesión"
                className="flex h-10 items-center gap-2 rounded-xl border border-white/10 px-3 text-sm !text-white/80 transition hover:!border-green-500/60 hover:!text-green-400 sm:px-4"
            >
                <UserOutlined />
                <span className="hidden sm:inline">Iniciar sesión</span>
            </Link>
        );
    }

    return (
        <Dropdown
            menu={{
                onClick: onMenuClick,
                items: [
                    { key: 'summary', label: 'Resumen' },
                    { key: 'portfolio', label: 'Portafolio de apuestas' },
                    ...(auth.canManageContent
                        ? [{ key: 'admin', label: 'Administración' }]
                        : []),
                    { key: 'profile', label: 'Mi cuenta' },
                    ...(user.email_verified_at
                        ? []
                        : [{ key: 'verify', label: 'Verificar correo' }]),
                    { type: 'divider' },
                    { key: 'logout', label: 'Cerrar sesión' },
                ],
            }}
            trigger={['click']}
        >
            <Button
                type="text"
                aria-label="Menú de cuenta"
                className="h-auto px-2"
            >
                <Space size={10}>
                    <Avatar
                        size={38}
                        style={{
                            backgroundColor: '#15803d',
                            color: '#fff',
                            fontWeight: 700,
                        }}
                    >
                        {initials || 'U'}
                    </Avatar>
                    <span className="hidden max-w-40 truncate text-right text-sm font-semibold text-white sm:inline">
                        {fullName}
                    </span>
                </Space>
            </Button>
        </Dropdown>
    );
}
