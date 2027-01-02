<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\PlatformMonitor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pixelstats:admin-access {user : ID de la cuenta registrada} {--revoke : Revocar el acceso administrativo}')]
#[Description('Concede o revoca el acceso administrativo de una cuenta existente desde la consola')]
class SetAdminAccess extends Command
{
    protected $aliases = ['strataz:admin-access'];

    public function handle(PlatformMonitor $monitor): int
    {
        $id = $this->argument('user');
        if (! ctype_digit((string) $id) || (int) $id <= 0) {
            $this->error('Indica un ID de usuario válido.');

            return self::FAILURE;
        }
        $user = User::find((int) $id);
        if (! $user) {
            $this->error('La cuenta no existe.');

            return self::FAILURE;
        }
        $revoke = (bool) $this->option('revoke');
        if (! $revoke && ! $user->hasVerifiedEmail()) {
            $this->error('La cuenta debe verificar su correo antes de habilitar el panel.');

            return self::FAILURE;
        }

        $user->forceFill($revoke ? ['is_admin' => false, 'es_admin' => false] : ['is_admin' => true])->save();
        $monitor->record('admin', 'access', $revoke ? 'revoke' : 'grant', 'success', 'Cuenta #'.$user->id.'.');
        $this->info(($revoke ? 'Acceso revocado' : 'Acceso habilitado').' para usuario #'.$user->id.'.');

        return self::SUCCESS;
    }
}
