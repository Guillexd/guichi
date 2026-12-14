<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('restaurant', fn (User $user): bool => $user->status === 'active' && $user->hasAnyRole(['mesero', 'cocinero', 'gerente', 'administrador']));
