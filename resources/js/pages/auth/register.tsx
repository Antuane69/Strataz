import { Head, Link, useForm } from '@inertiajs/react';
import { Input } from 'antd';
import type { FormEvent } from 'react';
import {
    AuthField,
    AuthSubmit,
    passwordHint,
} from '@/components/pixelstats-auth-form';
import { login } from '@/routes';
import { store } from '@/routes/register';

export default function Register({ passwordRules }: { passwordRules: string }) {
    const form = useForm({
        name: '',
        email: '',
        phone: '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(store.url(), {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    }

    return (
        <>
            <Head title="Crear cuenta" />
            <form className="space-y-4" onSubmit={submit}>
                <AuthField
                    id="name"
                    label="Nombre completo"
                    error={form.errors.name}
                >
                    <Input
                        id="name"
                        name="name"
                        size="large"
                        required
                        autoComplete="name"
                        maxLength={255}
                        placeholder="Ej. Carlos López"
                        value={form.data.name}
                        status={form.errors.name ? 'error' : undefined}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                </AuthField>
                <AuthField
                    id="email"
                    label="Correo electrónico"
                    error={form.errors.email}
                >
                    <Input
                        id="email"
                        name="email"
                        size="large"
                        type="email"
                        required
                        autoComplete="email"
                        maxLength={255}
                        placeholder="correo@ejemplo.com"
                        value={form.data.email}
                        status={form.errors.email ? 'error' : undefined}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                    />
                </AuthField>
                <AuthField
                    id="phone"
                    label="Teléfono (opcional)"
                    error={form.errors.phone}
                >
                    <Input
                        id="phone"
                        name="phone"
                        size="large"
                        type="tel"
                        autoComplete="tel"
                        maxLength={32}
                        placeholder="Ej. +52 555 123 4567"
                        value={form.data.phone}
                        status={form.errors.phone ? 'error' : undefined}
                        onChange={(event) =>
                            form.setData('phone', event.target.value)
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
                        minLength={12}
                        autoComplete="new-password"
                        passwordrules={passwordRules}
                        placeholder="Crea una contraseña segura"
                        value={form.data.password}
                        status={form.errors.password ? 'error' : undefined}
                        onChange={(event) =>
                            form.setData('password', event.target.value)
                        }
                    />
                    <p className="text-xs leading-5 text-white/50">
                        {passwordHint}
                    </p>
                </AuthField>
                <AuthField
                    id="password_confirmation"
                    label="Confirmar contraseña"
                    error={form.errors.password_confirmation}
                >
                    <Input.Password
                        id="password_confirmation"
                        name="password_confirmation"
                        size="large"
                        required
                        autoComplete="new-password"
                        placeholder="Repite tu contraseña"
                        value={form.data.password_confirmation}
                        status={
                            form.errors.password_confirmation
                                ? 'error'
                                : undefined
                        }
                        onChange={(event) =>
                            form.setData(
                                'password_confirmation',
                                event.target.value,
                            )
                        }
                    />
                </AuthField>
                <AuthSubmit
                    processing={form.processing}
                    testId="register-button"
                >
                    Crear cuenta
                </AuthSubmit>
                <Link
                    href={login()}
                    className="block text-center text-sm font-semibold text-brand-400 hover:underline"
                >
                    Ya tengo una cuenta
                </Link>
            </form>
        </>
    );
}

Register.layout = {
    title: 'Crear cuenta',
    description: 'Regístrate y verifica tu correo electrónico.',
};
