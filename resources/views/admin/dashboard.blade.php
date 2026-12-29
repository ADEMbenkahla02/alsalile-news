@extends('layouts.admin')

@section('title', 'Tableau de bord administrateur')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold">Administration des comptes</h1>
            <p class="mt-2 text-slate-600">Gérez les accès des journalistes et des rédacteurs en chef.</p>
        </div>
        <a class="rounded-md bg-blue-700 px-4 py-2 font-semibold text-white hover:bg-blue-800" href="{{ route('admin.users.create') }}">Créer un compte</a>
    </div>

    <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="Statistiques des comptes">
        @foreach ([
            ['Comptes', $totalUsers],
            ['Actifs', $activeUsers],
            ['Désactivés', $inactiveUsers],
            ['Journalistes', $journalists],
            ['Rédacteurs en chef', $editors],
        ] as [$label, $count])
            <article class="rounded-lg border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-600">{{ $label }}</p>
                <p class="mt-2 text-3xl font-bold">{{ $count }}</p>
            </article>
        @endforeach
    </section>

    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <h2 class="text-lg font-semibold">Comptes récemment créés</h2>
            <a class="text-sm font-medium text-blue-700 hover:underline" href="{{ route('admin.users.index') }}">Voir tous les comptes</a>
        </div>
        <ul class="divide-y divide-slate-200">
            @forelse ($recentUsers as $user)
                <li class="flex flex-wrap items-center justify-between gap-3 p-5">
                    <div class="min-w-0">
                        <p class="truncate font-semibold">{{ $user->name }}</p>
                        <p class="break-all text-sm text-slate-600">{{ $user->email }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        <span class="text-slate-600">{{ $user->roles->pluck('label')->join(', ') ?: 'Sans rôle' }}</span>
                        <span class="{{ $user->is_active ? 'text-emerald-700' : 'text-red-700' }}">{{ $user->is_active ? 'Actif' : 'Désactivé' }}</span>
                        @if (! $user->isAdmin())
                            <a class="font-medium text-blue-700 hover:underline" href="{{ route('admin.users.edit', $user) }}">Gérer</a>
                        @else
                            <span class="text-slate-500">Administrateur principal</span>
                        @endif
                    </div>
                </li>
            @empty
                <li class="p-5 text-slate-600">Aucun compte disponible.</li>
            @endforelse
        </ul>
    </section>
@endsection
