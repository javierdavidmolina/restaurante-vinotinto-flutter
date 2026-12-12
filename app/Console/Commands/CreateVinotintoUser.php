<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateVinotintoUser extends Command
{
    protected $signature = 'vinotinto:user:create';
    protected $description = 'Create an account for the Vinotinto application';

    public function handle(): int
    {
        $username = strtolower(trim($this->ask('Username')));
        $name = trim($this->ask('Full name'));
        $role = $this->choice('Role', ['Administrador', 'Mesero', 'Chef']);
        $password = $this->secret('Password (minimum 12 characters)');

        $validator = Validator::make(
            compact('username', 'name', 'role', 'password'),
            [
                'username' => ['required', 'alpha_dash', 'max:40', Rule::unique('Usuario', 'usuario')],
                'name' => ['required', 'string', 'max:80'],
                'role' => ['required', Rule::in(['Administrador', 'Mesero', 'Chef'])],
                'password' => ['required', 'string', 'min:12'],
            ]
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->first());
            return self::FAILURE;
        }

        $roleId = \Illuminate\Support\Facades\DB::table('Rol')
            ->where('nombre', $role)
            ->value('id_rol');

        if (!$roleId) {
            $this->error('Roles no inicializados. Ejecuta primero php artisan db:seed.');
            return self::FAILURE;
        }

        User::create([
            'usuario' => $username,
            'id_rol' => $roleId,
            'nombre' => $name,
            'password_hash' => Hash::make($password),
            'activo' => true,
            'creado_en' => now(),
        ]);

        $this->info("User {$username} created with role {$role}.");
        return self::SUCCESS;
    }
}
