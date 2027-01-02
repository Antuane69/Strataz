import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Input, Tag } from 'antd';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { notice } from '@/routes/verification';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
    mustVerifyEmail: boolean;
    status: string | null;
    passwordRules: string;
};

const inputClassName =
    '!border-white/10 !bg-canvas !text-white placeholder:!text-white/35';

export default function Account() {
    const { auth, passwordRules } = usePage<PageProps>().props;
    const user = auth.user;
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    if (!user) {
        return null;
    }

    return (
        <>
            <Head title="Mi cuenta" />
            <div className="min-h-[calc(100vh-4rem)] px-4 py-6 sm:px-6 md:py-8">
                <div className="mx-auto max-w-4xl space-y-5">
                    <header className="space-y-2">
                        <p className="text-xs font-semibold tracking-[0.18em] text-brand-400 uppercase">
                            Cuenta personal
                        </p>
                        <h1 className="text-2xl font-bold text-white sm:text-3xl">
                            Mi cuenta
                        </h1>
                        <p className="text-sm text-white/55">
                            Actualiza tus datos y preferencias de contacto.
                        </p>
                    </header>

                    <section className="rounded-2xl border border-white/10 bg-surface p-5 shadow-xl shadow-black/15 sm:p-6">
                        <div className="mb-6 flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h2 className="text-base font-semibold text-white">
                                    Información personal
                                </h2>
                                <p className="mt-1 text-sm text-white/50">
                                    Estos datos pertenecen a tu perfil de
                                    PixelStats.
                                </p>
                            </div>
                            {user.email_verified_at ? (
                                <Tag color="success">Correo verificado</Tag>
                            ) : (
                                <Tag color="warning">Correo pendiente</Tag>
                            )}
                        </div>

                        <Form
                            action={ProfileController.update()}
                            options={{ preserveScroll: true }}
                            method="patch"
                            className="space-y-5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <label className="block space-y-1.5 text-sm font-medium text-white/75">
                                            <span>Nombre</span>
                                            <Input
                                                id="name"
                                                name="name"
                                                defaultValue={user.name}
                                                required
                                                autoComplete="name"
                                                placeholder="Nombre completo"
                                                className={inputClassName}
                                            />
                                            <InputError
                                                className="text-xs"
                                                message={errors.name}
                                            />
                                        </label>

                                        <label className="block space-y-1.5 text-sm font-medium text-white/75">
                                            <span>Correo electrónico</span>
                                            <Input
                                                id="email"
                                                type="email"
                                                name="email"
                                                defaultValue={user.email}
                                                required
                                                autoComplete="username"
                                                placeholder="correo@ejemplo.com"
                                                className={inputClassName}
                                            />
                                            <InputError
                                                className="text-xs"
                                                message={errors.email}
                                            />
                                        </label>

                                        <label className="block space-y-1.5 text-sm font-medium text-white/75 sm:col-span-2">
                                            <span>Teléfono (opcional)</span>
                                            <Input
                                                id="phone"
                                                type="tel"
                                                name="phone"
                                                defaultValue={user.phone ?? ''}
                                                autoComplete="tel"
                                                maxLength={32}
                                                placeholder="Tu teléfono"
                                                className={inputClassName}
                                            />
                                            <InputError
                                                className="text-xs"
                                                message={errors.phone}
                                            />
                                        </label>
                                    </div>

                                    {!user.email_verified_at && (
                                        <p className="rounded-lg border border-warning-400/20 bg-warning-400/5 p-3 text-sm text-warning-100/80">
                                            Tu correo está pendiente de
                                            verificación.{' '}
                                            <Link
                                                href={notice()}
                                                className="font-semibold text-warning-200 underline underline-offset-2"
                                            >
                                                Verificar correo
                                            </Link>
                                        </p>
                                    )}

                                    <div className="flex justify-end border-t border-white/10 pt-4">
                                        <button
                                            type="submit"
                                            disabled={processing}
                                            data-test="update-profile-button"
                                            className="rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-500 disabled:cursor-not-allowed disabled:opacity-60"
                                        >
                                            {processing
                                                ? 'Guardando…'
                                                : 'Guardar cambios'}
                                        </button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </section>

                    <section className="rounded-2xl border border-white/10 bg-surface p-5 shadow-xl shadow-black/15 sm:p-6">
                        <div className="mb-6">
                            <h2 className="text-base font-semibold text-white">
                                Cambiar contraseña
                            </h2>
                            <p className="mt-1 text-sm text-white/50">
                                Confirma tu contraseña actual y elige una nueva.
                            </p>
                        </div>

                        <Form
                            action={SecurityController.update()}
                            options={{ preserveScroll: true }}
                            method="put"
                            resetOnError={[
                                'current_password',
                                'password',
                                'password_confirmation',
                            ]}
                            resetOnSuccess
                            onError={(errors) => {
                                if (errors.current_password) {
                                    currentPasswordInput.current?.focus();
                                } else if (errors.password) {
                                    passwordInput.current?.focus();
                                }
                            }}
                            className="space-y-5"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <label className="block space-y-1.5 text-sm font-medium text-white/75">
                                            <span>Contraseña actual</span>
                                            <PasswordInput
                                                id="current_password"
                                                ref={currentPasswordInput}
                                                name="current_password"
                                                required
                                                autoComplete="current-password"
                                                placeholder="Contraseña actual"
                                                className={inputClassName}
                                            />
                                            <InputError
                                                className="text-xs"
                                                message={
                                                    errors.current_password
                                                }
                                            />
                                        </label>

                                        <label className="block space-y-1.5 text-sm font-medium text-white/75">
                                            <span>Nueva contraseña</span>
                                            <PasswordInput
                                                id="password"
                                                ref={passwordInput}
                                                name="password"
                                                required
                                                autoComplete="new-password"
                                                placeholder="Nueva contraseña"
                                                passwordrules={passwordRules}
                                                className={inputClassName}
                                            />
                                            <InputError
                                                className="text-xs"
                                                message={errors.password}
                                            />
                                        </label>

                                        <label className="block space-y-1.5 text-sm font-medium text-white/75 sm:col-span-2">
                                            <span>Confirmar contraseña</span>
                                            <PasswordInput
                                                id="password_confirmation"
                                                name="password_confirmation"
                                                required
                                                autoComplete="new-password"
                                                placeholder="Confirma la nueva contraseña"
                                                passwordrules={passwordRules}
                                                className={inputClassName}
                                            />
                                            <InputError
                                                className="text-xs"
                                                message={
                                                    errors.password_confirmation
                                                }
                                            />
                                        </label>
                                    </div>

                                    <div className="flex justify-end border-t border-white/10 pt-4">
                                        <button
                                            type="submit"
                                            disabled={processing}
                                            data-test="update-password-button"
                                            className="rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-500 disabled:cursor-not-allowed disabled:opacity-60"
                                        >
                                            {processing
                                                ? 'Guardando…'
                                                : 'Actualizar contraseña'}
                                        </button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </section>

                    {user.email_verified_at && (
                        <section className="rounded-2xl border border-danger-400/15 bg-surface p-5 sm:p-6">
                            <DeleteUser />
                        </section>
                    )}
                </div>
            </div>
        </>
    );
}
