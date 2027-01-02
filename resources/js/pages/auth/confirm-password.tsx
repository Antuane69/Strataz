import { Head, useForm } from '@inertiajs/react';
import { Input } from 'antd';
import type { FormEvent } from 'react';
import { AuthField, AuthSubmit } from '@/components/pixelstats-auth-form';
import { store } from '@/routes/password/confirm';

export default function ConfirmPassword() {
    const form = useForm({ password: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(store.url(), { onFinish: () => form.reset('password') });
    }

    return (
        <>
            <Head title="Confirmar contraseña" />
            <form className="space-y-5" onSubmit={submit}>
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
                        value={form.data.password}
                        status={form.errors.password ? 'error' : undefined}
                        onChange={(event) =>
                            form.setData('password', event.target.value)
                        }
                    />
                </AuthField>
                <AuthSubmit
                    processing={form.processing}
                    testId="confirm-password-button"
                >
                    Confirmar contraseña
                </AuthSubmit>
            </form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Confirmar contraseña',
    description: 'Confirma tu identidad para continuar.',
};
