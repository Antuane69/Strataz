import { Head, Link, useForm } from '@inertiajs/react';
import { Input } from 'antd';
import type { FormEvent } from 'react';
import {
    AuthField,
    AuthStatus,
    AuthSubmit,
} from '@/components/pixelstats-auth-form';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    const form = useForm({ email: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(email.url());
    }

    return (
        <>
            <Head title="Recuperar contraseña" />
            <form onSubmit={submit} className="space-y-5">
                {status && <AuthStatus>{status}</AuthStatus>}
                <AuthField
                    id="email"
                    label="Correo electrónico"
                    error={form.errors.email}
                >
                    <Input
                        id="email"
                        name="email"
                        type="email"
                        autoComplete="email"
                        required
                        size="large"
                        placeholder="correo@ejemplo.com"
                        value={form.data.email}
                        status={form.errors.email ? 'error' : undefined}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                    />
                </AuthField>
                <AuthSubmit
                    processing={form.processing}
                    testId="email-password-reset-link-button"
                >
                    Enviar enlace de recuperación
                </AuthSubmit>
                <Link
                    href={login()}
                    className="block text-center text-sm font-semibold text-brand-400 hover:underline"
                >
                    Volver a iniciar sesión
                </Link>
            </form>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Recuperar contraseña',
    description:
        'Ingresa tu correo para recibir un enlace de restablecimiento.',
};
