@extends('layouts.editorial')

@section('title', 'Changer le mot de passe')

@section('content')
    <section class="mx-auto grid w-full max-w-xl gap-5 rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <div>
            <h1 class="text-2xl font-bold">Changer le mot de passe</h1>
            <p class="mt-2 text-sm text-slate-600">Utilisez un mot de passe unique d’au moins 16 caractères.</p>
        </div>
        <form class="grid gap-5" method="POST" action="{{ route('editorial.password.update') }}">
            @csrf
            @method('PUT')
            <label class="grid gap-2 text-sm font-medium" for="current_password">
                Mot de passe actuel
                <input class="rounded-md border border-slate-300 px-3 py-2" id="current_password" name="current_password" type="password" autocomplete="current-password" required>
            </label>
            <label class="grid gap-2 text-sm font-medium" for="password">
                Nouveau mot de passe
                <input class="rounded-md border border-slate-300 px-3 py-2" id="password" name="password" type="password" autocomplete="new-password" minlength="16" required>
            </label>
            <label class="grid gap-2 text-sm font-medium" for="password_confirmation">
                Confirmer le nouveau mot de passe
                <input class="rounded-md border border-slate-300 px-3 py-2" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="16" required>
            </label>
            <button class="rounded-md bg-blue-700 px-4 py-3 font-semibold text-white hover:bg-blue-800" type="submit">Enregistrer le nouveau mot de passe</button>
        </form>
    </section>
@endsection
