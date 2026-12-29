@extends('layouts.admin')

@section('title', 'Utilisateurs')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold">Utilisateurs</h1>
            <p class="mt-2 text-slate-600">Seul l’administrateur principal peut modifier les comptes.</p>
        </div>
        <a class="rounded-md bg-blue-700 px-4 py-2 font-semibold text-white hover:bg-blue-800" href="{{ route('admin.users.create') }}">Créer un compte</a>
    </div>

    <form class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4" method="GET" action="{{ route('admin.users.index') }}">
        <label class="grid gap-1 text-sm font-medium" for="search">
            Recherche
            <input class="rounded-md border border-slate-300 px-3 py-2" id="search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" placeholder="Nom ou e-mail">
        </label>
        <label class="grid gap-1 text-sm font-medium" for="role">
            Rôle
            <select class="rounded-md border border-slate-300 px-3 py-2" id="role" name="role">
                <option value="">Tous les rôles</option>
                <option value="admin" @selected(($filters['role'] ?? '') === 'admin')>Administrateur</option>
                <option value="journalist" @selected(($filters['role'] ?? '') === 'journalist')>Journaliste</option>
                <option value="editor-in-chief" @selected(($filters['role'] ?? '') === 'editor-in-chief')>Rédacteur en chef</option>
            </select>
        </label>
        <label class="grid gap-1 text-sm font-medium" for="status">
            Statut
            <select class="rounded-md border border-slate-300 px-3 py-2" id="status" name="status">
                <option value="">Tous les statuts</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Actif</option>
                <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Désactivé</option>
                <option value="removed" @selected(($filters['status'] ?? '') === 'removed')>Retiré</option>
            </select>
        </label>
        <div class="flex items-end gap-2">
            <button class="rounded-md bg-slate-900 px-4 py-2 font-semibold text-white hover:bg-slate-700" type="submit">Filtrer</button>
            <a class="rounded-md border border-slate-300 px-4 py-2 font-semibold hover:bg-slate-50" href="{{ route('admin.users.index') }}">Effacer</a>
        </div>
    </form>

    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white" aria-label="Liste des utilisateurs">
        <ul class="divide-y divide-slate-200">
            @forelse ($users as $user)
                <li class="flex flex-wrap items-center justify-between gap-3 p-4 sm:p-5">
                    <div class="min-w-0">
                        <p class="break-words font-semibold">{{ $user->name }}</p>
                        <p class="break-all text-sm text-slate-600">{{ $user->email }}</p>
                        <p class="mt-1 text-xs text-slate-500">
                            Créé {{ $user->created_at?->format('d/m/Y') ?? '—' }}
                            · Dernière connexion {{ $user->last_login_at?->format('d/m/Y H:i') ?? 'jamais' }}
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        <span class="text-slate-600">{{ $user->roles->pluck('label')->join(', ') ?: 'Sans rôle' }}</span>
                        @if ($user->trashed())
                            <span class="font-medium text-red-700">Retiré</span>
                        @else
                            <span class="{{ $user->is_active ? 'font-medium text-emerald-700' : 'font-medium text-red-700' }}">{{ $user->is_active ? 'Actif' : 'Désactivé' }}</span>
                        @endif
                        @if (! $user->isAdmin() && ! $user->trashed())
                            <a class="font-semibold text-blue-700 hover:underline" href="{{ route('admin.users.edit', $user) }}">Modifier</a>
                        @else
                            <span class="text-slate-500">Non modifiable</span>
                        @endif
                    </div>
                </li>
            @empty
                <li class="p-5 text-slate-600">Aucun compte ne correspond à ces filtres.</li>
            @endforelse
        </ul>
        <div class="border-t border-slate-200 p-4">{{ $users->links() }}</div>
    </section>
@endsection
