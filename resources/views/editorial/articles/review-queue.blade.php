@extends('layouts.editorial')

@section('title', 'File de validation')

@section('content')
    <div>
        <h1 class="text-3xl font-bold">File de validation</h1>
        <p class="mt-2 text-slate-600">Les articles soumis et en cours de revue attendent une décision éditoriale.</p>
    </div>

    <div class="mt-6 overflow-hidden rounded-lg border border-slate-200 bg-white">
        <div class="divide-y divide-slate-200">
            @forelse ($articles as $article)
                <article class="flex flex-wrap items-center justify-between gap-4 p-4 sm:p-5">
                    <div class="min-w-0">
                        <h2 class="truncate text-lg font-semibold">{{ $article->title_ar ?: $article->title }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $article->author?->name }} · {{ $article->section?->name['fr'] ?? $article->section?->slug }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $article->statusLabel() }} · Modifié le {{ $article->updated_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <a class="rounded-md bg-blue-700 px-4 py-2 font-semibold text-white hover:bg-blue-800" href="{{ route('editorial.articles.edit', $article) }}">Ouvrir la revue</a>
                </article>
            @empty
                <p class="p-6 text-slate-600">Aucun article ne demande de validation.</p>
            @endforelse
        </div>
        <div class="border-t border-slate-200 px-4 py-3">{{ $articles->links() }}</div>
    </div>
@endsection
