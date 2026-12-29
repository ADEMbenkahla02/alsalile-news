@extends('layouts.editorial')

@section('title', 'Connexion')

@section('content')
    <section class="mx-auto max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <h1 class="text-2xl font-bold">Connexion à l’espace éditorial</h1>
        <p class="mt-2 text-sm text-slate-600">Réservé aux journalistes et aux rédacteurs en chef autorisés.</p>
        <form class="mt-6 grid gap-5" method="POST" action="{{ route('editorial.login.store') }}">
            @csrf
            <label class="grid gap-2 text-sm font-medium" for="email">
                Adresse e-mail
                <input class="rounded-md border border-slate-300 px-3 py-2" id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required>
            </label>
            <label class="grid gap-2 text-sm font-medium" for="password">
                Mot de passe
                <input class="rounded-md border border-slate-300 px-3 py-2" id="password" name="password" type="password" autocomplete="current-password" required>
            </label>
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input name="remember" type="checkbox" value="1">
                Rester connecté
            </label>
            <button class="rounded-md bg-blue-700 px-4 py-3 font-semibold text-white hover:bg-blue-800" type="submit">Se connecter</button>
        </form>
    </section>
@endsection
