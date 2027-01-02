import { Head, Link, useForm } from '@inertiajs/react';
import { Input } from 'antd';
import type { FormEvent } from 'react';
import {
    AuthField,
    AuthSubmit,
    passwordHint,
} from '@/components/pixelstats-auth-form';
import { request, update } from '@/routes/password';

type Props = { token: string; email: string | null; passwordRules: string };

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const form = useForm({
        token,
        email: email ?? '',
        password: '',
        password_confirmation: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(update.url(), {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    }

    return (
        <>
            <Head title="Restablecer contraseña" />
            <form onSubmit={submit} className="space-y-5">
                <AuthField
                    id="email"
                    label="Correo electrónico"
                    error={form.errors.email || form.errors.token}
                >
                    <Input
                        id="email"
                        name="email"
                        type="email"
                        autoComplete="email"
                        required
                        readOnly={!!email}
                        size="large"
                        value={form.data.email}
                        status={
                            form.errors.email || form.errors.token
                                ? 'error'
                                : undefined
                        }
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                    />
                </AuthField>
                <AuthField
                    id="password"
                    label="Nueva contraseña"
                    error={form.errors.password}
                >
                    <Input.Password
                        id="password"
                        name="password"
                        required
                        minLength={12}
                        autoComplete="new-password"
                        passwordrules={passwordRules}
                        size="large"
                        value={form.data.password}
                        status={form.errors.password ? 'error' : undefined}
                        onChange={(event) =>
                            form.setData('password', event.target.value)
                        }
                        placeholder="Crea una contraseña segura"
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
                        required
                        autoComplete="new-password"
                        size="large"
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
                        placeholder="Repite tu contraseña"
                    />
                </AuthField>
                <AuthSubmit
                    processing={form.processing}
                    testId="reset-password-button"
                >
                    Restablecer contraseña
                </AuthSubmit>
                <Link
                    href={request()}
                    className="block text-center text-sm font-semibold text-brand-400 hover:underline"
                >
                    Solicitar un enlace nuevo
                </Link>
            </form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Restablecer contraseña',
    description: 'Elige una contraseña nueva para proteger tu cuenta.',
};
