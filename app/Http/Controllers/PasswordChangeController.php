<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class PasswordChangeController extends Controller
{
    public function edit(Request $request): View
    {
        $view = $request->user()->isAdmin() ? 'admin.password' : 'editorial.password';

        return view($view);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $guard = $user->isAdmin() ? 'admin' : 'web';
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password:'.$guard],
            'password' => [
                'required',
                'confirmed',
                'different:current_password',
                Password::min(16)->mixedCase()->numbers()->symbols(),
            ],
        ]);
        $user->update([
            'password' => $data['password'],
            'password_change_required' => false,
        ]);

        return redirect()
            ->route($user->isAdmin() ? 'admin.dashboard' : 'editorial.dashboard')
            ->with('status', 'Mot de passe modifié avec succès.');
    }
}
