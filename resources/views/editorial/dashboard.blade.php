@extends('layouts.editorial')

@section('title', 'Tableau de bord')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-bold">Tableau de bord éditorial</h1>
            <p class="mt-2 text-slate-600">Suivez l’avancement de vos articles et retrouvez rapidement vos dernières modifications.</p>
        </div>
        <a class="rounded-md bg-blue-700 px-4 py-2 font-semibold text-white hover:bg-blue-800" href="{{ route('editorial.articles.create') }}">Créer un article</a>
    </div>

    @php
        $statuses = [
            'draft' => 'Brouillons',
            'submitted' => 'À relire',
            'approved' => 'Approuvés',
            'rejected' => 'Rejetés',
            'corrections_requested' => 'Corrections demandées',
            'published' => 'Publiés',
        ];
    @endphp

    <section class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" aria-label="Articles par statut">
        @foreach ($statuses as $status => $label)
            <a class="rounded-lg border border-slate-200 bg-white p-5 transition hover:border-blue-300 hover:shadow-sm" href="{{ route('editorial.articles.index', ['status' => $status]) }}">
                <p class="text-sm font-medium text-slate-600">{{ $label }}</p>
                <p class="mt-2 text-3xl font-bold">{{ $statusCounts->get($status, 0) }}</p>
            </a>
        @endforeach
    </section>

    <section class="mt-8 rounded-lg border border-slate-200 bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <h2 class="text-lg font-semibold">Articles récemment modifiés</h2>
            <a class="text-sm font-medium text-blue-700 hover:underline" href="{{ route('editorial.articles.index') }}">Voir tous les articles</a>
        </div>
        <div class="divide-y divide-slate-200">
            @forelse ($recentArticles as $article)
                <article class="flex flex-wrap items-center justify-between gap-4 p-5">
                    <div class="min-w-0">
                        <h3 class="truncate font-semibold">{{ $article->title_ar ?: $article->title }}</h3>
                        <p class="mt-1 text-sm text-slate-600">{{ $article->section?->name['fr'] ?? $article->section?->slug }} · {{ $article->statusLabel() }}</p>
                    </div>
                    @can('update', $article)
                        <a class="font-medium text-blue-700 hover:underline" href="{{ route('editorial.articles.edit', $article) }}">Modifier</a>
                    @else
                        @can('view', $article)
                            <a class="font-medium text-blue-700 hover:underline" href="{{ route('editorial.articles.preview', $article) }}">Aperçu</a>
                        @endcan
                    @endcan
                </article>
            @empty
                <p class="p-5 text-slate-600">Aucun article à afficher pour le moment.</p>
            @endforelse
        </div>
    </section>
@endsection
