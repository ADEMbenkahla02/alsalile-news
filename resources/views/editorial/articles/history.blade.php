@extends('layouts.editorial')

@section('title', 'Historique de l’article')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <a class="text-sm font-medium text-blue-700 hover:underline" href="{{ route('editorial.articles.index') }}">← Retour aux articles</a>
            <h1 class="mt-2 text-3xl font-bold">Historique éditorial</h1>
            <p class="mt-2 text-slate-600">{{ $article->title_ar ?: $article->title }} · {{ $article->statusLabel() }}</p>
        </div>
        @can('update', $article)
            <a class="rounded-md border border-slate-300 bg-white px-4 py-2 font-medium hover:bg-slate-50" href="{{ route('editorial.articles.edit', $article) }}">Modifier l’article</a>
        @endcan
    </div>

    <ol class="mt-6 grid gap-3">
        @forelse ($history as $entry)
            <li class="rounded-lg border border-slate-200 bg-white p-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="font-semibold">{{ str($entry->action)->replace('.', ' ')->replace('_', ' ')->title() }}</h2>
                    <time class="text-sm text-slate-500">{{ $entry->created_at->format('d/m/Y H:i:s') }}</time>
                </div>
                <p class="mt-1 text-sm text-slate-600">{{ $entry->actor_name ?? $entry->actor?->name ?? 'Traitement automatique' }}</p>
                @if (filled(data_get($entry->details, 'reason')))
                    <div class="mt-3 rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950">
                        <p class="font-semibold">Commentaire éditorial</p>
                        <p class="mt-1 whitespace-pre-wrap">{{ data_get($entry->details, 'reason') }}</p>
                    </div>
                @endif
                @if (isset($entry->old_values['status']) || isset($entry->new_values['status']))
                    <p class="mt-2 text-sm text-slate-600">{{ $entry->old_values['status'] ?? '—' }} → {{ $entry->new_values['status'] ?? '—' }}</p>
                @endif
            </li>
        @empty
            <li class="rounded-lg border border-slate-200 bg-white p-6 text-slate-600">Aucune action n’a encore été enregistrée.</li>
        @endforelse
    </ol>

    <div class="mt-4">{{ $history->links() }}</div>
@endsection
