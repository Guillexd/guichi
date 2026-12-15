<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function login(Request $request): array
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($data + ['status' => 'active'])) {
            throw ValidationException::withMessages(['email' => 'No se pudo iniciar sesión. Revisa tus datos o consulta con Administración.']);
        }
        $request->session()->regenerate();
        $request->session()->put('access_version', (int) $request->user()->access_version);
        $request->session()->flash('just_signed_in', true);

        return ['ok' => true];
    }

    public function logout(Request $request): array
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return ['ok' => true];
    }
}
