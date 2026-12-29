@extends('layouts.editorial')

@section('title', 'Gestion des rubriques')

@section('content')
    <div>
        <h1 class="text-3xl font-bold">Gestion des rubriques</h1>
        <p class="mt-2 text-slate-600">Les changements sont audités. Une rubrique utilisée par des articles ou une sous-rubrique parent ne peut pas être supprimée.</p>
    </div>

    <form class="mt-6 grid gap-3 rounded-lg border border-slate-200 bg-white p-5 sm:grid-cols-2 xl:grid-cols-4" method="POST" action="{{ route('editorial.sections.store') }}">
        @csrf
        <h2 class="text-lg font-semibold sm:col-span-2 xl:col-span-4">Créer une rubrique</h2>
        <label class="grid gap-1 text-sm font-medium">Identifiant URL<input class="rounded-md border border-slate-300 px-3 py-2" name="slug" required maxlength="255"></label>
        <label class="grid gap-1 text-sm font-medium">Nom français<input class="rounded-md border border-slate-300 px-3 py-2" name="name[fr]" required maxlength="255"></label>
        <label class="grid gap-1 text-sm font-medium">Nom arabe<input class="rounded-md border border-slate-300 px-3 py-2 text-right" dir="rtl" name="name[ar]" required maxlength="255"></label>
        <label class="grid gap-1 text-sm font-medium">Nom anglais<input class="rounded-md border border-slate-300 px-3 py-2" name="name[en]" maxlength="255"></label>
        <label class="grid gap-1 text-sm font-medium">Ordre<input class="rounded-md border border-slate-300 px-3 py-2" name="sort_order" type="number" min="0" max="65535" value="0"></label>
        <div class="flex items-end"><button class="rounded-md bg-blue-700 px-4 py-2 font-semibold text-white hover:bg-blue-800" type="submit">Créer</button></div>
    </form>

    <div class="mt-6 grid gap-5">
        @foreach ($sections as $section)
            <section class="rounded-lg border border-slate-200 bg-white p-5">
                <form class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" method="POST" action="{{ route('editorial.sections.update', $section) }}">
                    @csrf
                    @method('PUT')
                    <label class="grid gap-1 text-sm font-medium">Identifiant URL<input class="rounded-md border border-slate-300 px-3 py-2" name="slug" value="{{ $section->slug }}" required></label>
                    <label class="grid gap-1 text-sm font-medium">Nom français<input class="rounded-md border border-slate-300 px-3 py-2" name="name[fr]" value="{{ $section->name['fr'] ?? '' }}" required></label>
                    <label class="grid gap-1 text-sm font-medium">Nom arabe<input class="rounded-md border border-slate-300 px-3 py-2 text-right" dir="rtl" name="name[ar]" value="{{ $section->name['ar'] ?? '' }}" required></label>
                    <label class="grid gap-1 text-sm font-medium">Nom anglais<input class="rounded-md border border-slate-300 px-3 py-2" name="name[en]" value="{{ $section->name['en'] ?? '' }}"></label>
                    <div class="flex flex-wrap items-end gap-3">
                        <input name="is_active" type="hidden" value="0">
                        <label class="flex items-center gap-2 text-sm"><input name="is_active" type="checkbox" value="1" @checked($section->is_active)> Active</label>
                        <button class="rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-slate-50" type="submit">Enregistrer</button>
                    </div>
                </form>
                <form class="mt-3" method="POST" action="{{ route('editorial.sections.destroy', $section) }}" onsubmit="return confirm('Supprimer cette rubrique et ses sous-rubriques ?')">
                    @csrf
                    @method('DELETE')
                    <button class="text-sm font-medium text-red-700 hover:underline" type="submit">Supprimer la rubrique</button>
                </form>

                <div class="mt-5 border-t border-slate-200 pt-4">
                    <h3 class="font-semibold">Sous-rubriques</h3>
                    <div class="mt-3 grid gap-3">
                        @foreach ($section->categories as $category)
                            <div class="grid gap-3 rounded-md bg-slate-50 p-3">
                                <form class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" method="POST" action="{{ route('editorial.categories.update', $category) }}">
                                    @csrf
                                    @method('PUT')
                                    <label class="grid gap-1 text-sm font-medium">Identifiant URL<input class="rounded-md border border-slate-300 px-3 py-2" name="slug" value="{{ $category->slug }}" required></label>
                                    <label class="grid gap-1 text-sm font-medium">Nom français<input class="rounded-md border border-slate-300 px-3 py-2" name="name[fr]" value="{{ $category->name['fr'] ?? '' }}" required></label>
                                    <label class="grid gap-1 text-sm font-medium">Nom arabe<input class="rounded-md border border-slate-300 px-3 py-2 text-right" dir="rtl" name="name[ar]" value="{{ $category->name['ar'] ?? '' }}" required></label>
                                    <label class="grid gap-1 text-sm font-medium">Nom anglais<input class="rounded-md border border-slate-300 px-3 py-2" name="name[en]" value="{{ $category->name['en'] ?? '' }}"></label>
                                    <div class="flex flex-wrap items-end gap-3">
                                        <input name="is_active" type="hidden" value="0">
                                        <label class="flex items-center gap-2 text-sm"><input name="is_active" type="checkbox" value="1" @checked($category->is_active)> Active</label>
                                        <button class="rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-white" type="submit">Enregistrer</button>
                                    </div>
                                </form>
                                <form method="POST" action="{{ route('editorial.categories.destroy', $category) }}" onsubmit="return confirm('Supprimer cette sous-rubrique ? La suppression sera refusée si elle est utilisée par un article ou possède des sous-rubriques enfants.')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="text-sm font-medium text-red-700 hover:underline" type="submit">Supprimer</button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                    <form class="mt-4 grid gap-3 rounded-md border border-dashed border-slate-300 p-3 sm:grid-cols-2 xl:grid-cols-4" method="POST" action="{{ route('editorial.categories.store') }}">
                        @csrf
                        <input type="hidden" name="section_id" value="{{ $section->id }}">
                        <label class="grid gap-1 text-sm font-medium">Identifiant URL<input class="rounded-md border border-slate-300 px-3 py-2" name="slug" required></label>
                        <label class="grid gap-1 text-sm font-medium">Nom français<input class="rounded-md border border-slate-300 px-3 py-2" name="name[fr]" required></label>
                        <label class="grid gap-1 text-sm font-medium">Nom arabe<input class="rounded-md border border-slate-300 px-3 py-2 text-right" dir="rtl" name="name[ar]" required></label>
                        <div class="flex items-end"><button class="rounded-md border border-slate-300 px-3 py-2 text-sm font-semibold hover:bg-white" type="submit">Ajouter une sous-rubrique</button></div>
                    </form>
                </div>
            </section>
        @endforeach
    </div>
@endsection
