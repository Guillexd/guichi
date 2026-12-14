<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class StaffAccounts
{
    public const ROLES = ['mesero', 'cocinero', 'gerente', 'administrador'];

    public function update(User $employee, int $actor, array $data): void
    {
        DB::transaction(function () use ($employee, $actor, $data) {
            [$user, $administrators] = $this->lockAccount($employee->id, $actor);
            $role = $data['role'];
            $changedRole = ! $user->hasRole($role);
            abort_if($user->status === 'archived', 409, 'La cuenta dada de baja solo se conserva para consultas y pagos pendientes.');
            abort_if($changedRole && $user->id === $actor, 409, 'No puedes cambiar tu propio rol.');
            if ($user->hasRole('administrador') && $role !== 'administrador') {
                abort_if($user->status === 'active' && $administrators < 2, 409, 'Debe quedar al menos un administrador activo.');
            }
            $user->fill(['name' => $data['name'], 'email' => $data['email']]);
            $resetPassword = ! empty($data['password']);
            if ($resetPassword) {
                $user->password = $data['password'];
            }
            if ($changedRole || $resetPassword || $user->isDirty('email')) {
                $user->access_version++;
                $user->remember_token = null;
            }
            $user->save();
            if ($changedRole) {
                $user->syncRoles([$role]);
                if (! in_array($role, ['cocinero', 'administrador'], true)) {
                    $this->releaseKitchen($user->id);
                }
            }
        }, 3);
    }

    public function changeStatus(User $employee, int $actor, string $status): void
    {
        DB::transaction(function () use ($employee, $actor, $status) {
            [$user, $administrators] = $this->lockAccount($employee->id, $actor);
            if ($user->status === $status) {
                return;
            }
            abort_if($user->status === 'archived', 409, 'La baja de la cuenta es definitiva. Sus registros siguen disponibles.');
            abort_if($user->id === $actor && $status !== 'active', 409, 'No puedes suspender ni dar de baja tu propia cuenta.');
            abort_if($status !== 'active' && $user->status === 'active' && $user->hasRole('administrador') && $administrators < 2, 409, 'Debe quedar al menos un administrador activo.');
            $user->status = $status;
            $user->archived_on = $status === 'archived' ? today()->toDateString() : null;
            if ($status !== 'active') {
                $user->access_version++;
                $user->remember_token = null;
                $this->releaseKitchen($user->id);
            }
            $user->save();
        }, 3);
    }

    /** @return array{User, int} */
    private function lockAccount(int $id, int $actor): array
    {
        // Role and status updates share this lock order, including concurrent administrator changes.
        $users = User::orderBy('id')->lockForUpdate()->get()->load('roles');
        $administrator = $users->find($actor);
        abort_unless($administrator?->status === 'active' && $administrator->hasRole('administrador'), 403);
        $user = $users->find($id);
        abort_unless($user, 404);

        return [$user, $users->filter(fn (User $candidate) => $candidate->status === 'active' && $candidate->hasRole('administrador'))->count()];
    }

    private function releaseKitchen(int $user): void
    {
        DB::table('tickets')->where('cook_id', $user)->where('status', 'preparando')
            ->update(['cook_id' => null, 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
    }
}
