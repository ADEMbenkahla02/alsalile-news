@extends('layouts.editorial')

@section('title', 'Articles')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold">Articles</h1>
            <p class="mt-2 text-slate-600">Recherchez et filtrez les brouillons, soumissions et contenus publiés.</p>
        </div>
        <a class="rounded-md bg-blue-700 px-4 py-2 font-semibold text-white hover:bg-blue-800" href="{{ route('editorial.articles.create') }}">Créer un article</a>
    </div>

    <form class="mt-6 flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4" method="GET">
        <label class="grid min-w-56 flex-1 gap-1 text-sm font-medium" for="search">
            Rechercher
            <input class="rounded-md border border-slate-300 px-3 py-2" id="search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" placeholder="Titre, contenu du chapô ou titre arabe">
        </label>
        <label class="grid gap-1 text-sm font-medium" for="status">
            Statut
            <select class="rounded-md border border-slate-300 px-3 py-2" id="status" name="status">
                <option value="">Tous</option>
                @foreach (['draft' => 'Brouillon', 'submitted' => 'Soumis', 'approved' => 'Approuvé', 'rejected' => 'Rejeté', 'corrections_requested' => 'Corrections demandées', 'published' => 'Publié'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
                @foreach (['in_review' => 'En revue', 'scheduled' => 'Programmé', 'archived' => 'Archivé'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="rounded-md border border-slate-300 px-4 py-2 hover:bg-slate-50" type="submit">Filtrer</button>
    </form>

    <div class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white">
        <div class="divide-y divide-slate-200">
            @forelse ($articles as $article)
                <article class="flex flex-wrap items-center justify-between gap-4 p-4 sm:p-5">
                    <div class="min-w-0">
                        <h2 class="truncate text-lg font-semibold">{{ $article->title_ar ?: $article->title }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $article->section?->name['fr'] ?? $article->section?->slug }} · {{ $article->author?->name }}</p>
                        <p class="mt-1 text-xs text-slate-500">Mis à jour le {{ $article->updated_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium">{{ $article->statusLabel() }}</span>
                        @can('view', $article)
                            <a class="font-medium text-slate-700 hover:underline" href="{{ route('editorial.articles.history', $article) }}">Historique</a>
                        @endcan
                        @can('update', $article)
                            <a class="font-medium text-blue-700 hover:underline" href="{{ route('editorial.articles.edit', $article) }}">Modifier</a>
                        @else
                            @can('view', $article)
                                <a class="font-medium text-blue-700 hover:underline" href="{{ route('editorial.articles.preview', $article) }}">Aperçu</a>
                            @endcan
                        @endcan
                    </div>
                </article>
            @empty
                <p class="p-6 text-slate-600">Aucun article ne correspond à ce filtre.</p>
            @endforelse
        </div>
        <div class="border-t border-slate-200 px-4 py-3">{{ $articles->links() }}</div>
    </div>
@endsection
