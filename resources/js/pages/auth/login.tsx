import { Head, Link, useForm } from '@inertiajs/react';
import { Checkbox, Input } from 'antd';
import type { FormEvent } from 'react';
import {
    AuthField,
    AuthStatus,
    AuthSubmit,
} from '@/components/pixelstats-auth-form';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = { status?: string; canResetPassword: boolean };

export default function Login({ status, canResetPassword }: Props) {
    const form = useForm({ email: '', password: '', remember: false });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(store.url(), { onFinish: () => form.reset('password') });
    }

    return (
        <>
            <Head title="Iniciar sesión" />
            <form onSubmit={submit} className="space-y-5">
                {status && <AuthStatus>{status}</AuthStatus>}
                <AuthField
                    id="email"
                    label="Correo electrónico"
                    error={form.errors.email}
                >
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        size="large"
                        required
                        autoComplete="email"
                        placeholder="correo@ejemplo.com"
                        value={form.data.email}
                        status={form.errors.email ? 'error' : undefined}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                    />
                </AuthField>
                <AuthField
                    id="password"
                    label="Contraseña"
                    error={form.errors.password}
                >
                    <Input.Password
                        id="password"
                        name="password"
                        size="large"
                        required
                        autoComplete="current-password"
                        placeholder="Ingresa tu contraseña"
                        value={form.data.password}
                        status={form.errors.password ? 'error' : undefined}
                        onChange={(event) =>
                            form.setData('password', event.target.value)
                        }
                    />
                </AuthField>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Checkbox
                        checked={form.data.remember}
                        onChange={(event) =>
                            form.setData('remember', event.target.checked)
                        }
                    >
                        Recordarme
                    </Checkbox>
                    {canResetPassword && (
                        <Link
                            href={request()}
                            className="text-sm font-medium text-brand-400 hover:underline"
                        >
                            ¿Olvidaste tu contraseña?
                        </Link>
                    )}
                </div>
                <AuthSubmit processing={form.processing} testId="login-button">
                    Entrar
                </AuthSubmit>
                <Link
                    href={register()}
                    className="flex h-10 w-full items-center justify-center rounded-[10px] border border-brand-500/50 text-sm font-semibold text-brand-400 hover:border-brand-400"
                >
                    Registrarme
                </Link>
            </form>
        </>
    );
}

Login.layout = {
    title: 'Iniciar sesión',
    description: 'Ingresa tus credenciales para continuar.',
};
