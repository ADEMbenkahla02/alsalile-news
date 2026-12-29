@extends('layouts.admin')

@section('title', $user ? 'Modifier un compte' : 'Créer un compte')

@section('content')
    <div>
        <a class="text-sm font-medium text-blue-700 hover:underline" href="{{ route('admin.users.index') }}">← Retour aux utilisateurs</a>
        <h1 class="mt-3 text-3xl font-bold">{{ $user ? 'Modifier le compte' : 'Créer un compte' }}</h1>
        @if ($user)
            <p class="mt-2 break-all text-slate-600">{{ $user->email }}</p>
        @endif
    </div>

    <form class="grid max-w-3xl gap-5 rounded-lg border border-slate-200 bg-white p-5 sm:p-7" method="POST" action="{{ $user ? route('admin.users.update', $user) : route('admin.users.store') }}">
        @csrf
        @if ($user)
            @method('PUT')
        @endif
        <label class="grid gap-2 text-sm font-medium" for="name">
            Nom complet
            <input class="rounded-md border border-slate-300 px-3 py-2" id="name" name="name" type="text" value="{{ old('name', $user?->name) }}" maxlength="255" required>
        </label>
        <label class="grid gap-2 text-sm font-medium" for="email">
            Adresse e-mail
            <input class="rounded-md border border-slate-300 px-3 py-2" id="email" name="email" type="email" value="{{ old('email', $user?->email) }}" maxlength="255" autocomplete="email" required>
        </label>
        <label class="grid gap-2 text-sm font-medium" for="role">
            Rôle
            <select class="rounded-md border border-slate-300 px-3 py-2" id="role" name="role" required>
                @foreach ($roles as $role)
                    <option value="{{ $role->name }}" @selected(old('role', $user?->roles->first()?->name) === $role->name)>{{ $role->label }}</option>
                @endforeach
            </select>
        </label>
        <label class="grid gap-2 text-sm font-medium" for="is_active">
            Statut du compte
            <select class="rounded-md border border-slate-300 px-3 py-2" id="is_active" name="is_active" required>
                <option value="1" @selected((string) old('is_active', $user?->is_active ?? true) === '1')>Actif</option>
                <option value="0" @selected((string) old('is_active', $user?->is_active ?? true) === '0')>Désactivé</option>
            </select>
        </label>
        @unless ($user)
            <label class="grid gap-2 text-sm font-medium" for="password">
                Mot de passe temporaire
                <input class="rounded-md border border-slate-300 px-3 py-2" id="password" name="password" type="password" autocomplete="new-password" minlength="16" required>
                <span class="font-normal text-slate-500">16 caractères minimum, avec majuscule, minuscule, chiffre et symbole. Il sera à changer à la première connexion.</span>
            </label>
            <label class="grid gap-2 text-sm font-medium" for="password_confirmation">
                Confirmer le mot de passe temporaire
                <input class="rounded-md border border-slate-300 px-3 py-2" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="16" required>
            </label>
        @endunless
        <div class="flex flex-wrap gap-3">
            <button class="rounded-md bg-blue-700 px-4 py-2 font-semibold text-white hover:bg-blue-800" type="submit">{{ $user ? 'Enregistrer' : 'Créer le compte' }}</button>
            <a class="rounded-md border border-slate-300 px-4 py-2 font-semibold hover:bg-slate-50" href="{{ route('admin.users.index') }}">Annuler</a>
        </div>
    </form>

    @if ($user)
        <section class="grid max-w-3xl gap-4 rounded-lg border border-amber-200 bg-amber-50 p-5 sm:p-7">
            <div>
                <h2 class="text-lg font-semibold">Réinitialiser le mot de passe</h2>
                <p class="mt-1 text-sm text-slate-700">Le nouveau mot de passe est temporaire et devra être changé à la prochaine connexion.</p>
            </div>
            <form class="grid gap-4" method="POST" action="{{ route('admin.users.password', $user) }}">
                @csrf
                <label class="grid gap-2 text-sm font-medium" for="reset_password">
                    Nouveau mot de passe temporaire
                    <input class="rounded-md border border-slate-300 bg-white px-3 py-2" id="reset_password" name="password" type="password" autocomplete="new-password" minlength="16" required>
                </label>
                <label class="grid gap-2 text-sm font-medium" for="reset_password_confirmation">
                    Confirmer le mot de passe
                    <input class="rounded-md border border-slate-300 bg-white px-3 py-2" id="reset_password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="16" required>
                </label>
                <button class="w-fit rounded-md bg-amber-800 px-4 py-2 font-semibold text-white hover:bg-amber-900" type="submit">Réinitialiser</button>
            </form>
        </section>
    @endif
@endsection
