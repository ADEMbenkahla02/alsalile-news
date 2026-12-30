<!doctype html>
<html lang="fr" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Espace éditorial') — Al Salil News</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-4 px-4 py-4">
            <a href="{{ route('editorial.articles.index') }}" class="text-xl font-bold text-slate-900">Al Salil News <span class="text-sm font-normal text-slate-500">· Espace éditorial</span></a>
            @auth
                <nav class="flex flex-wrap items-center gap-4 text-sm">
                    <a class="font-medium text-slate-700 hover:text-blue-700" href="{{ route('editorial.dashboard') }}">Tableau de bord</a>
                    <a class="font-medium text-slate-700 hover:text-blue-700" href="{{ route('editorial.articles.index') }}">Articles</a>
                    @can('review', \App\Models\Article::class)
                        <a class="font-medium text-slate-700 hover:text-blue-700" href="{{ route('editorial.articles.review-queue') }}">File de validation</a>
                    @endcan
                    <a class="font-medium text-slate-700 hover:text-blue-700" href="{{ route('editorial.articles.create') }}">Nouvel article</a>
                    <a class="font-medium text-slate-700 hover:text-blue-700" href="{{ route('editorial.media.index') }}">Médiathèque</a>
                    <a class="font-medium text-slate-700 hover:text-blue-700" href="{{ route('editorial.password.edit') }}">Mot de passe</a>
                    @if (auth()->user()->isEditorInChief() && auth()->user()->hasPermission('catalog.manage'))
                        <a class="font-medium text-slate-700 hover:text-blue-700" href="{{ route('editorial.sections.index') }}">Rubriques</a>
                    @endif
                    <span class="text-slate-500">{{ auth()->user()->name }}</span>
                    <form method="POST" action="{{ route('editorial.logout') }}">
                        @csrf
                        <button class="rounded-md border border-slate-300 px-3 py-2 hover:bg-slate-50" type="submit">Déconnexion</button>
                    </form>
                </nav>
            @endauth
        </div>
    </header>
    <main class="mx-auto max-w-7xl px-4 py-8">
        @if (session('status'))
            <div class="mb-6 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-emerald-800" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-6 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-red-800" role="alert">
                <p class="font-semibold">Veuillez corriger les champs signalés.</p>
                <ul class="mt-2 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
