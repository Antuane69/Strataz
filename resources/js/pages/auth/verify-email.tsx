import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { AuthStatus, AuthSubmit } from '@/components/pixelstats-auth-form';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    const { auth } = usePage().props;
    const form = useForm({});

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(send.url());
    }

    return (
        <>
            <Head title="Verificar correo electrónico" />
            <div className="space-y-5">
                <p className="text-center text-sm leading-6 text-white/65">
                    Revisa tu bandeja de entrada de{' '}
                    <span className="font-semibold break-all text-white">
                        {auth.user?.email}
                    </span>{' '}
                    y abre el enlace de verificación.
                </p>
                {status === 'verification-link-sent' && (
                    <AuthStatus>
                        Se ha enviado un nuevo enlace de verificación.
                    </AuthStatus>
                )}
                <form onSubmit={submit}>
                    <AuthSubmit
                        processing={form.processing}
                        testId="resend-verification-button"
                    >
                        Reenviar correo de verificación
                    </AuthSubmit>
                </form>
                <div className="flex flex-wrap justify-center gap-4 text-sm">
                    <Link
                        href={edit()}
                        className="font-semibold text-brand-400 hover:underline"
                    >
                        Cambiar correo
                    </Link>
                    <Link
                        href={logout()}
                        as="button"
                        className="text-white/65 hover:text-white"
                    >
                        Cerrar sesión
                    </Link>
                </div>
            </div>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Verifica tu correo',
    description:
        'Confirma tu dirección de correo para acceder a las funciones privadas de PixelStats.',
};
