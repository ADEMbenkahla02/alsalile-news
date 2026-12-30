@extends('layouts.editorial')

@section('title', $article ? 'Modifier un article' : 'Nouvel article')

@section('content')
    @php
        $sourceValues = old('sources', $article?->sources ?? ['']);
        $keywordValues = old('keywords', $article?->keywords ?? ['']);
        $selectedRelatedArticleIds = old('related_article_ids', $selectedRelatedArticleIds ?? []);
        $selectedMediaIds = old('media_ids', $selectedMediaIds ?? []);
    @endphp
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <a class="text-sm font-medium text-blue-700 hover:underline" href="{{ route('editorial.articles.index') }}">← Retour aux articles</a>
            <h1 class="mt-2 text-3xl font-bold">{{ $article ? 'Modifier l’article' : 'Nouvel article' }}</h1>
            @if ($article)
                <p class="mt-1 text-sm text-slate-600">Statut : {{ $article->statusLabel() }} · {{ $versions->count() }} version(s)</p>
                <p class="mt-1 text-sm text-slate-500">
                    Créé le {{ $article->created_at->format('d/m/Y H:i') }} · Modifié le {{ $article->updated_at->format('d/m/Y H:i') }}
                    @if ($article->published_at)
                        · Publié le {{ $article->published_at->format('d/m/Y H:i') }}
                    @endif
                </p>
            @endif
        </div>
        @if ($article)
            <a class="rounded-md border border-slate-300 bg-white px-4 py-2 font-medium hover:bg-slate-50" href="{{ route('editorial.articles.preview', $article) }}">Prévisualiser</a>
        @endif
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1fr)_390px]">
        <form id="article-form" class="grid gap-6" method="POST" action="{{ $article ? route('editorial.articles.update', $article) : route('editorial.articles.store') }}">
            @csrf
            @if ($article)
                @method('PUT')
            @endif
            <section class="grid gap-4 rounded-lg border border-slate-200 bg-white p-5">
                <h2 class="text-xl font-semibold">Informations de l’article</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="grid gap-2 text-sm font-medium" for="locale">
                        Langue principale
                        <select class="rounded-md border border-slate-300 px-3 py-2" id="locale" name="locale" required>
                            @foreach (['ar' => 'Arabe', 'fr' => 'Français', 'en' => 'Anglais'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('locale', $article?->locale ?? 'ar') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-2 text-sm font-medium" for="section_id">
                        Rubrique
                        <select class="rounded-md border border-slate-300 px-3 py-2" id="section_id" name="section_id" required>
                            <option value="">Choisir une rubrique</option>
                            @foreach ($sections as $section)
                                <option value="{{ $section->id }}" @selected((int) old('section_id', $article?->section_id) === $section->id)>{{ $section->name['fr'] ?? $section->slug }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label class="grid gap-2 text-sm font-medium" for="title">
                    Titre principal
                    <input class="rounded-md border border-slate-300 px-3 py-2" id="title" name="title" value="{{ old('title', $article?->title) }}" required maxlength="255">
                </label>
                <label class="grid gap-2 text-sm font-medium" for="title_ar">
                    Titre arabe
                    <input class="rounded-md border border-slate-300 px-3 py-2 text-right" dir="rtl" lang="ar" id="title_ar" name="title_ar" value="{{ old('title_ar', $article?->title_ar) }}" maxlength="255">
                </label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="grid gap-2 text-sm font-medium" for="subtitle">
                        Sous-titre
                        <input class="rounded-md border border-slate-300 px-3 py-2" id="subtitle" name="subtitle" value="{{ old('subtitle', $article?->subtitle) }}" maxlength="255">
                    </label>
                    <label class="grid gap-2 text-sm font-medium" for="byline">
                        Auteur affiché
                        <input class="rounded-md border border-slate-300 px-3 py-2" id="byline" name="byline" value="{{ old('byline', $article?->byline) }}" maxlength="255">
                    </label>
                </div>
                <label class="grid gap-2 text-sm font-medium" for="category_id">
                    Sous-rubrique
                    <select class="rounded-md border border-slate-300 px-3 py-2" id="category_id" name="category_id">
                        <option value="">Aucune</option>
                        @foreach ($sections as $section)
                            @foreach ($section->categories as $category)
                                <option data-section="{{ $section->id }}" value="{{ $category->id }}" @selected((int) old('category_id', $article?->category_id) === $category->id)>{{ $section->name['fr'] ?? $section->slug }} — {{ $category->name['fr'] ?? $category->slug }}</option>
                            @endforeach
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-2 text-sm font-medium" for="summary">
                    Résumé / chapô
                    <textarea class="rounded-md border border-slate-300 px-3 py-2" id="summary" name="summary" rows="3" maxlength="5000">{{ old('summary', $article?->summary) }}</textarea>
                </label>
            </section>

            <section class="grid gap-4 rounded-lg border border-slate-200 bg-white p-5">
                <div>
                    <h2 class="text-xl font-semibold">Contenu</h2>
                    <p class="mt-1 text-sm text-slate-600">Le HTML est nettoyé et filtré côté serveur à chaque sauvegarde.</p>
                </div>
                <div class="flex flex-wrap gap-2" role="toolbar" aria-label="Mise en forme du contenu">
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-command="formatBlock" data-value="h2">Titre</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-command="formatBlock" data-value="h3">Sous-titre</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-command="formatBlock" data-value="p">Paragraphe</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-command="bold"><strong>Gras</strong></button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-command="italic"><em>Italique</em></button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-command="insertUnorderedList">Liste à puces</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-command="insertOrderedList">Liste numérotée</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-command="formatBlock" data-value="blockquote">Citation</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-insert="table">Tableau</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-insert="link">Lien</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-insert="image">Image</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-insert="video">Vidéo</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-insert="embed">Intégrer YouTube/Vimeo</button>
                    <button class="rounded border border-slate-300 px-3 py-2 text-sm hover:bg-slate-50" type="button" data-insert="media">Insérer le premier média sélectionné</button>
                </div>
                <div id="rich-editor" class="min-h-80 rounded-md border border-slate-300 bg-white p-4 leading-8 focus:outline-2 focus:outline-blue-600" contenteditable="true" role="textbox" aria-label="Contenu de l’article" aria-required="true" aria-multiline="true" lang="ar" dir="rtl">{!! $sanitizedContent !!}</div>
                <textarea class="hidden" id="content-input" name="content" aria-hidden="true">{{ old('content', $sanitizedContent) }}</textarea>
            </section>

            <section class="grid gap-4 rounded-lg border border-slate-200 bg-white p-5">
                <h2 class="text-xl font-semibold">Sources, mots-clés et référencement</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="grid gap-2 text-sm font-medium" for="source-list">
                        Sources (une par ligne)
                        <textarea class="rounded-md border border-slate-300 px-3 py-2" id="source-list" rows="4">{{ implode("\n", array_filter($sourceValues)) }}</textarea>
                    </label>
                    <label class="grid gap-2 text-sm font-medium" for="keyword-list">
                        Mots-clés (séparés par des virgules)
                        <textarea class="rounded-md border border-slate-300 px-3 py-2" id="keyword-list" rows="4">{{ implode(', ', array_filter($keywordValues)) }}</textarea>
                    </label>
                </div>
                <div id="array-fields"></div>
                <label class="grid gap-2 text-sm font-medium" for="canonical_url">
                    URL canonique
                    <input class="rounded-md border border-slate-300 px-3 py-2" id="canonical_url" name="canonical_url" type="url" value="{{ old('canonical_url', $article?->canonical_url) }}">
                </label>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="grid gap-2 text-sm font-medium" for="seo_title">
                        Titre SEO
                        <input class="rounded-md border border-slate-300 px-3 py-2" id="seo_title" name="seo_title" value="{{ old('seo_title', $article?->seo_title) }}" maxlength="255">
                    </label>
                    <label class="grid gap-2 text-sm font-medium" for="scheduled_at">
                        Date programmée
                        <input class="rounded-md border border-slate-300 px-3 py-2" id="scheduled_at" name="scheduled_at" type="datetime-local" value="{{ old('scheduled_at', $article?->scheduled_at?->format('Y-m-d\TH:i')) }}">
                    </label>
                </div>
                @if ($article && auth()->user()->isEditorInChief())
                    <label class="grid gap-2 text-sm font-medium" for="published_at">
                        Date de publication
                        <input class="rounded-md border border-slate-300 px-3 py-2" id="published_at" name="published_at" type="datetime-local" value="{{ old('published_at', $article?->published_at?->format('Y-m-d\TH:i')) }}">
                    </label>
                @endif
                <label class="grid gap-2 text-sm font-medium" for="seo_description">
                    Description SEO
                    <textarea class="rounded-md border border-slate-300 px-3 py-2" id="seo_description" name="seo_description" rows="2" maxlength="500">{{ old('seo_description', $article?->seo_description) }}</textarea>
                </label>
                <label class="grid gap-2 text-sm font-medium" for="change_note">
                    Note de version
                    <input class="rounded-md border border-slate-300 px-3 py-2" id="change_note" name="change_note" value="{{ old('change_note') }}" maxlength="255">
                </label>
            </section>

            <section class="grid gap-4 rounded-lg border border-slate-200 bg-white p-5">
                <h2 class="text-xl font-semibold">Médias et articles liés</h2>
                <label class="grid gap-2 text-sm font-medium" for="media_ids">
                    Médias à joindre (20 maximum)
                    <select class="min-h-32 rounded-md border border-slate-300 px-3 py-2" id="media_ids" multiple>
                        @foreach ($mediaItems as $mediaItem)
                            <option data-url="{{ route('editorial.media.file', $mediaItem) }}" data-mime="{{ $mediaItem->mime_type }}" value="{{ $mediaItem->id }}" @selected(in_array($mediaItem->id, array_map('intval', $selectedMediaIds), true))>{{ $mediaItem->original_name }}{{ $mediaItem->alt_text ? ' — '.$mediaItem->alt_text : '' }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-2 text-sm font-medium" for="related_article_ids">
                    Articles liés (10 maximum)
                    <select class="min-h-32 rounded-md border border-slate-300 px-3 py-2" id="related_article_ids" multiple>
                        @foreach ($relatedArticles as $relatedArticle)
                            <option value="{{ $relatedArticle->id }}" @selected(in_array($relatedArticle->id, array_map('intval', $selectedRelatedArticleIds), true))>{{ $relatedArticle->title_ar ?: $relatedArticle->title }} · {{ $relatedArticle->statusLabel() }}</option>
                        @endforeach
                    </select>
                </label>
            </section>
            <div class="flex flex-wrap gap-3">
                <button class="rounded-md bg-blue-700 px-5 py-3 font-semibold text-white hover:bg-blue-800" type="submit">Enregistrer le brouillon</button>
                @if ($article && auth()->user()->can('submit', $article))
                    <p class="self-center text-sm text-slate-600">Enregistrez avant d’envoyer la version à la relecture.</p>
                @endif
            </div>
        </form>

        <aside class="grid content-start gap-5">
            <section class="rounded-lg border border-slate-200 bg-white p-4">
                <h2 class="font-semibold">Aperçu téléphone</h2>
                <p class="mt-1 text-sm text-slate-600">L’aperçu final utilise le contenu nettoyé enregistré.</p>
                @if ($article)
                    <iframe class="mt-4 h-[760px] w-full max-w-[390px] rounded-lg border border-slate-300 bg-white" src="{{ route('editorial.articles.preview', $article) }}" title="Aperçu responsive de l’article"></iframe>
                @else
                    <div class="mt-4 flex min-h-40 items-center justify-center rounded-lg border border-dashed border-slate-300 bg-slate-50 p-4 text-center text-sm text-slate-600">Enregistrez le brouillon pour générer son aperçu privé.</div>
                @endif
            </section>
            @if ($article)
                <section class="rounded-lg border border-slate-200 bg-white p-4">
                    <h2 class="font-semibold">Historique des versions</h2>
                    <ol class="mt-3 grid gap-3">
                        @foreach ($versions as $version)
                            <li class="rounded-md bg-slate-50 p-3 text-sm">
                                <p class="font-medium">Version {{ $version->version_number }}{{ $version->change_note ? ' — '.$version->change_note : '' }}</p>
                                <p class="mt-1 text-slate-600">{{ $version->author?->name }} · {{ $version->created_at->format('d/m/Y H:i') }}</p>
                                @if ($version->version_number !== $versions->first()?->version_number)
                                    <form class="mt-2" method="POST" action="{{ route('editorial.articles.versions.restore', [$article, $version]) }}">
                                        @csrf
                                        <button class="font-medium text-blue-700 hover:underline" type="submit">Restaurer cette version</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </section>
                @if (auth()->user()->can('submit', $article))
                    <form method="POST" action="{{ route('editorial.articles.submit', $article) }}">
                        @csrf
                        <button class="w-full rounded-md bg-emerald-700 px-4 py-3 font-semibold text-white hover:bg-emerald-800" type="submit">Soumettre à la relecture</button>
                    </form>
                @endif
                @if (auth()->user()->can('review', \App\Models\Article::class) && $article->status === 'submitted')
                    <form method="POST" action="{{ route('editorial.articles.start-review', $article) }}">
                        @csrf
                        <button class="w-full rounded-md border border-blue-500 px-4 py-2 font-semibold text-blue-800 hover:bg-blue-50" type="submit">Prendre en charge la relecture</button>
                    </form>
                @endif
                @if (auth()->user()->can('review', \App\Models\Article::class) && in_array($article->status, ['submitted', 'in_review'], true))
                    <section class="grid gap-3 rounded-lg border border-slate-200 bg-white p-4">
                        <h2 class="font-semibold">Relecture éditoriale</h2>
                        <form method="POST" action="{{ route('editorial.articles.approve', $article) }}">
                            @csrf
                            <button class="w-full rounded-md bg-emerald-700 px-4 py-2 font-semibold text-white hover:bg-emerald-800" type="submit">Approuver</button>
                        </form>
                        <form class="grid gap-2" method="POST" action="{{ route('editorial.articles.request-corrections', $article) }}">
                            @csrf
                            <label class="grid gap-1 text-sm font-medium">Motif des corrections
                                <textarea class="rounded-md border border-slate-300 px-3 py-2" name="reason" rows="3" maxlength="2000" required></textarea>
                            </label>
                            <button class="rounded-md border border-amber-500 px-4 py-2 font-semibold text-amber-800 hover:bg-amber-50" type="submit">Demander des corrections</button>
                        </form>
                        <form class="grid gap-2" method="POST" action="{{ route('editorial.articles.reject', $article) }}">
                            @csrf
                            <label class="grid gap-1 text-sm font-medium">Motif du rejet
                                <textarea class="rounded-md border border-slate-300 px-3 py-2" name="reason" rows="3" maxlength="2000" required></textarea>
                            </label>
                            <button class="rounded-md border border-red-500 px-4 py-2 font-semibold text-red-700 hover:bg-red-50" type="submit">Rejeter</button>
                        </form>
                    </section>
                @endif
                @if ($article->status === 'approved' && auth()->user()->can('schedule', $article))
                    <form class="grid gap-2 rounded-lg border border-slate-200 bg-white p-4" method="POST" action="{{ route('editorial.articles.schedule', $article) }}">
                        @csrf
                        <label class="grid gap-1 text-sm font-medium" for="scheduled_for">Programmer (heure Africa/Tunis)
                            <input class="rounded-md border border-slate-300 px-3 py-2" id="scheduled_for" name="scheduled_for" type="datetime-local" value="{{ old('scheduled_for', $article->scheduled_at?->copy()->setTimezone('Africa/Tunis')->format('Y-m-d\\TH:i')) }}" required>
                        </label>
                        <button class="rounded-md border border-blue-500 px-4 py-2 font-semibold text-blue-800 hover:bg-blue-50" type="submit">Programmer la publication</button>
                    </form>
                @endif
                @if ($article->status === 'published' && auth()->user()->can('archive', $article))
                    <form method="POST" action="{{ route('editorial.articles.archive', $article) }}">
                        @csrf
                        <button class="w-full rounded-md border border-slate-500 px-4 py-2 font-semibold text-slate-700 hover:bg-slate-50" type="submit">Archiver l’article</button>
                    </form>
                @endif
                @if (auth()->user()->can('publish', $article))
                    <form method="POST" action="{{ route('editorial.articles.publish', $article) }}">
                        @csrf
                        <button class="w-full rounded-md bg-blue-700 px-4 py-3 font-semibold text-white hover:bg-blue-800" type="submit">Publier l’article approuvé</button>
                    </form>
                @endif
            @endif
        </aside>
    </div>
@endsection
