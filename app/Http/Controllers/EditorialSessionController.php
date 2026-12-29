<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class EditorialSessionController extends Controller
{
    public function create(): View
    {
        return view('editorial.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $user = User::query()->where('email', $credentials['email'])->first();

        if (
            $user === null ||
            ! $user->is_active ||
            $user->trashed() ||
            ! ($user->isJournalist() || $user->isEditorInChief()) ||
            ! Hash::check($credentials['password'], $user->password)
        ) {
            return back()->withErrors(['email' => 'Identifiants incorrects ou compte éditorial inactif.'])->onlyInput('email');
        }

        Auth::guard('admin')->logout();
        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        if ($user->password_change_required) {
            return redirect()->route('editorial.password.edit');
        }

        return redirect()->intended(route('editorial.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('editorial.login');
    }
}
