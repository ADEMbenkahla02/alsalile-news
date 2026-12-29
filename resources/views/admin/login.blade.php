@extends('layouts.admin')

@section('title', 'Connexion administrateur')

@section('content')
    <section class="mx-auto w-full max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
        <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">Accès réservé</p>
        <h1 class="mt-2 text-2xl font-bold">Connexion administrateur</h1>
        <p class="mt-2 text-sm text-slate-600">Cette connexion est réservée à l’administrateur principal.</p>
        <form class="mt-6 grid gap-5" method="POST" action="{{ route('admin.login') }}">
            @csrf
            <label class="grid gap-2 text-sm font-medium" for="email">
                Adresse e-mail
                <input class="rounded-md border border-slate-300 px-3 py-2" id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required autofocus>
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
        <a class="mt-5 inline-block text-sm font-medium text-blue-700 hover:underline" href="{{ route('editorial.login') }}">Accès journaliste / rédacteur en chef</a>
    </section>
@endsection
