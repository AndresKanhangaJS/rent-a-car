<?php

namespace App\Modules\Identity\Console;

use App\Models\User;
use App\Modules\Identity\Application\Actions\SendInvitation;
use App\Modules\Identity\Domain\Enums\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Laravel\Prompts\text;

/**
 * Bootstrap de produção: cria o primeiro Administrador de Sistema e envia-lhe convite.
 */
class CreateAdministratorCommand extends Command
{
    protected $signature = 'identity:create-admin {--name=} {--email=}';

    protected $description = 'Cria um Administrador de Sistema e envia convite para definir a password';

    public function handle(SendInvitation $sendInvitation): int
    {
        $name = $this->option('name') ?: text('Nome', required: true);
        $email = mb_strtolower(trim((string) ($this->option('email') ?: text('Email', required: true))));

        $validator = Validator::make(['name' => $name, 'email' => $email], [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($name, $email) {
            $user = new User;
            $user->forceFill(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(64)), 'is_active' => true])->save();
            $user->assignRole(Role::SystemAdministrator->value);

            return $user;
        });

        $sendInvitation->handle($user);

        $this->components->info("Administrador criado. Convite enviado para {$email}.");

        return self::SUCCESS;
    }
}
