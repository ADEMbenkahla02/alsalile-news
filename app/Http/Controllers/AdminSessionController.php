<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        $user = Auth::guard('admin')->user();
        if (
            $user instanceof User &&
            $user->is_active &&
            ! $user->trashed() &&
            $user->isAdmin() &&
            $user->hasPermission('users.manage')
        ) {
            return redirect()->route('admin.dashboard');
        }

        Auth::guard('admin')->logout();

        return view('admin.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $guard = Auth::guard('admin');

        if (! $guard->attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'Identifiants incorrects ou compte administrateur inactif.'])
                ->onlyInput('email');
        }

        $user = $guard->user();
        if (
            ! $user instanceof User ||
            ! $user->is_active ||
            $user->trashed() ||
            ! $user->isAdmin() ||
            ! $user->hasPermission('users.manage')
        ) {
            $guard->logout();

            return back()
                ->withErrors(['email' => 'Identifiants incorrects ou compte administrateur inactif.'])
                ->onlyInput('email');
        }

        Auth::guard('web')->logout();
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        if ($user->password_change_required) {
            return redirect()->route('admin.password.edit');
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.connect');
    }
}
