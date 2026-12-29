@extends('layouts.editorial')

@section('title', 'Aperçu de l’article')

@section('content')
    <article class="mx-auto max-w-3xl rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
        <a class="text-sm font-medium text-blue-700 hover:underline" href="{{ route('editorial.articles.edit', $article) }}">Retour à l’édition</a>
        <p class="mt-6 text-sm font-semibold text-blue-700">{{ $article->section?->name['fr'] ?? $article->section?->slug }}</p>
        <h1 class="mt-3 text-3xl font-bold leading-tight" lang="{{ $article->locale }}" dir="{{ $article->locale === 'ar' ? 'rtl' : 'ltr' }}">{{ $article->title_ar ?: $article->title }}</h1>
        @if ($article->subtitle)
            <p class="mt-3 text-xl text-slate-700">{{ $article->subtitle }}</p>
        @endif
        <p class="mt-4 text-sm text-slate-500">{{ $article->byline ?: $article->author?->name }} · {{ $article->published_at?->format('d/m/Y H:i') ?? 'Aperçu privé' }}</p>
        @if ($article->summary)
            <p class="mt-6 border-s-4 border-blue-700 ps-4 text-lg leading-8 text-slate-700">{{ $article->summary }}</p>
        @endif
        <div class="article-content mt-8 leading-8" lang="{{ $article->locale }}" dir="{{ $article->locale === 'ar' ? 'rtl' : 'ltr' }}">{!! $safeContent !!}</div>
        @if ($article->media->isNotEmpty())
            <div class="mt-8 grid gap-4 sm:grid-cols-2">
                @foreach ($article->media as $mediaItem)
                    <figure>
                        @if (str_starts_with($mediaItem->mime_type, 'image/'))
                            <img class="w-full rounded-lg" src="{{ route('editorial.media.file', $mediaItem) }}" alt="{{ $mediaItem->alt_text }}">
                        @elseif (str_starts_with($mediaItem->mime_type, 'video/'))
                            <video class="w-full rounded-lg bg-slate-900" controls preload="metadata" src="{{ route('editorial.media.file', $mediaItem) }}"></video>
                        @else
                            <a class="font-medium text-blue-700 hover:underline" href="{{ route('editorial.media.file', $mediaItem) }}">Ouvrir le fichier joint</a>
                        @endif
                        @if ($mediaItem->caption || $mediaItem->credit)
                            <figcaption class="mt-2 text-sm text-slate-600">{{ $mediaItem->caption }}{{ $mediaItem->credit ? ' — '.$mediaItem->credit : '' }}</figcaption>
                        @endif
                    </figure>
                @endforeach
            </div>
        @endif
    </article>
@endsection
