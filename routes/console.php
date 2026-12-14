<?php

use App\Models\User;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('restaurant:admin', function (): int {
    $data = ['name' => $this->ask('Nombre'), 'email' => $this->ask('Correo'), 'password' => $this->secret('Contraseña (mínimo 12 caracteres)')];
    $validation = Validator::make($data, ['name' => 'required|string|max:100', 'email' => 'required|email|unique:users,email', 'password' => 'required|string|min:12|max:72']);
    if ($validation->fails()) {
        $this->error($validation->errors()->first());

        return 1;
    }
    DB::transaction(function () use ($data): void {
        $user = User::create($data);
        $user->assignRole(Role::findOrCreate('administrador', 'web'));
    });
    $this->info('Cuenta de administración creada.');

    return 0;
})->purpose('Crear una cuenta nueva de administración para el restaurante');
