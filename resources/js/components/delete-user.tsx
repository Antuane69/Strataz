import { Form } from '@inertiajs/react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

export default function DeleteUser() {
    const passwordInput = useRef<HTMLInputElement>(null);

    return (
        <div className="space-y-6">
            <div>
                <h2 className="text-base font-semibold text-danger-200">
                    Eliminar cuenta
                </h2>
                <p className="mt-1 text-sm text-white/55">
                    Elimina tu cuenta y los datos asociados.
                </p>
            </div>
            <div className="space-y-4 rounded-xl border border-danger-400/20 bg-danger-500/5 p-4">
                <div className="relative space-y-0.5 text-danger-200">
                    <p className="font-medium">Zona de riesgo</p>
                    <p className="text-sm">
                        Esta acción es permanente y no se puede deshacer.
                    </p>
                </div>

                <Dialog>
                    <DialogTrigger asChild>
                        <Button
                            variant="destructive"
                            data-test="delete-user-button"
                        >
                            Eliminar cuenta
                        </Button>
                    </DialogTrigger>
                    <DialogContent className="border-white/10 bg-surface text-white">
                        <DialogTitle>
                            ¿Seguro que quieres eliminar tu cuenta?
                        </DialogTitle>
                        <DialogDescription className="text-white/65">
                            Se eliminarán permanentemente tu cuenta y los datos
                            asociados. Introduce tu contraseña para confirmar.
                        </DialogDescription>

                        <Form
                            action={ProfileController.destroy()}
                            options={{
                                preserveScroll: true,
                            }}
                            onError={() => passwordInput.current?.focus()}
                            method="delete"
                            resetOnSuccess
                            className="space-y-6"
                        >
                            {({ resetAndClearErrors, processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="password"
                                            className="sr-only"
                                        >
                                            Contraseña
                                        </Label>

                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            ref={passwordInput}
                                            placeholder="Contraseña"
                                            className="border-white/10 bg-canvas text-white placeholder:text-white/35"
                                            autoComplete="current-password"
                                        />

                                        <InputError message={errors.password} />
                                    </div>

                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                variant="secondary"
                                                className="border-white/10 bg-white/5 text-white hover:bg-white/10"
                                                onClick={() =>
                                                    resetAndClearErrors()
                                                }
                                            >
                                                Cancelar
                                            </Button>
                                        </DialogClose>

                                        <Button
                                            variant="destructive"
                                            disabled={processing}
                                            asChild
                                        >
                                            <button
                                                type="submit"
                                                data-test="confirm-delete-user-button"
                                            >
                                                Eliminar cuenta
                                            </button>
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </div>
    );
}
