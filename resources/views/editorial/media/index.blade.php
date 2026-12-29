@extends('layouts.editorial')

@section('title', 'Médiathèque')

@section('content')
    <div>
        <h1 class="text-3xl font-bold">Médiathèque</h1>
        <p class="mt-2 text-slate-600">Formats autorisés : images, MP4/WebM, MP3 et PDF. Taille maximale : 20 Mo par fichier.</p>
    </div>

    @if (auth()->user()->hasPermission('media.create'))
        <form class="mt-6 grid gap-4 rounded-lg border border-slate-200 bg-white p-5 sm:grid-cols-2" method="POST" action="{{ route('editorial.media.store') }}" enctype="multipart/form-data">
            @csrf
            <label class="grid gap-2 text-sm font-medium sm:col-span-2" for="file">
                Fichier
                <input class="rounded-md border border-slate-300 px-3 py-2" id="file" name="file" type="file" accept="image/jpeg,image/png,image/webp,image/avif,image/gif,video/mp4,video/webm,audio/mpeg,application/pdf" required>
            </label>
            <label class="grid gap-2 text-sm font-medium" for="alt_text">
                Texte alternatif
                <input class="rounded-md border border-slate-300 px-3 py-2" id="alt_text" name="alt_text" maxlength="255">
            </label>
            <label class="grid gap-2 text-sm font-medium" for="credit">
                Crédit
                <input class="rounded-md border border-slate-300 px-3 py-2" id="credit" name="credit" maxlength="1000">
            </label>
            <label class="grid gap-2 text-sm font-medium sm:col-span-2" for="caption">
                Légende
                <textarea class="rounded-md border border-slate-300 px-3 py-2" id="caption" name="caption" rows="2" maxlength="2000"></textarea>
            </label>
            <div class="sm:col-span-2">
                <button class="rounded-md bg-blue-700 px-4 py-2 font-semibold text-white hover:bg-blue-800" type="submit">Téléverser le média</button>
            </div>
        </form>
    @endif

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
        @forelse ($mediaItems as $mediaItem)
            <article class="overflow-hidden rounded-lg border border-slate-200 bg-white">
                @if (str_starts_with($mediaItem->mime_type, 'image/'))
                    <img class="h-48 w-full object-cover" src="{{ route('editorial.media.file', $mediaItem) }}" alt="{{ $mediaItem->alt_text }}">
                @elseif (str_starts_with($mediaItem->mime_type, 'video/'))
                    <video class="h-48 w-full bg-slate-900 object-contain" controls preload="metadata" src="{{ route('editorial.media.file', $mediaItem) }}"></video>
                @else
                    <a class="flex h-48 items-center justify-center bg-slate-100 text-sm font-medium text-blue-700 hover:underline" href="{{ route('editorial.media.file', $mediaItem) }}">Ouvrir le fichier {{ strtoupper(pathinfo($mediaItem->original_name, PATHINFO_EXTENSION)) }}</a>
                @endif
                <div class="grid gap-3 p-4">
                    <div>
                        <h2 class="truncate font-semibold">{{ $mediaItem->original_name }}</h2>
                        <p class="mt-1 text-xs text-slate-500">{{ $mediaItem->mime_type }} · {{ number_format($mediaItem->size_bytes / 1048576, 2) }} Mo</p>
                        @if (auth()->user()->isEditorInChief())
                            <p class="mt-1 text-xs text-slate-500">Téléversé par {{ $mediaItem->uploader?->name }}</p>
                        @endif
                    </div>
                    <form class="grid gap-3" method="POST" action="{{ route('editorial.media.update', $mediaItem) }}">
                        @csrf
                        @method('PATCH')
                        <label class="grid gap-1 text-sm font-medium">
                            Texte alternatif
                            <input class="rounded-md border border-slate-300 px-3 py-2" name="alt_text" value="{{ $mediaItem->alt_text }}" maxlength="255">
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            Légende
                            <textarea class="rounded-md border border-slate-300 px-3 py-2" name="caption" rows="2" maxlength="2000">{{ $mediaItem->caption }}</textarea>
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            Crédit
                            <input class="rounded-md border border-slate-300 px-3 py-2" name="credit" value="{{ $mediaItem->credit }}" maxlength="1000">
                        </label>
                        @if (auth()->user()->hasPermission('media.update') && (auth()->user()->isEditorInChief() || $mediaItem->uploaded_by === auth()->id()))
                            <button class="rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-50" type="submit">Mettre à jour</button>
                        @endif
                    </form>
                </div>
            </article>
        @empty
            <p class="rounded-lg border border-slate-200 bg-white p-6 text-slate-600">Aucun média pour le moment.</p>
        @endforelse
    </div>
    <div class="mt-6">{{ $mediaItems->links() }}</div>
@endsection
