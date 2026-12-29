<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="أخبار وتقارير وتحليلات من السليل نيوز">
    <title>{{ $selectedSection ? ($selectedSection->name['ar'] ?? $selectedSection->slug) : 'الرئيسية' }} — السليل نيوز</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="public-home min-h-screen bg-[#f4f1e9] text-slate-900">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-4 py-4 sm:flex-row sm:py-5">
            <a href="{{ route('home') }}" class="flex items-center gap-3" aria-label="العودة إلى الصفحة الرئيسية للسليل نيوز">
                <img src="{{ asset('images/logo2.png') }}" alt="شعار السليل نيوز" class="h-14 w-auto object-contain sm:h-16">
                <span class="sr-only">السليل نيوز</span>
            </a>
            <div class="text-center sm:text-right">
                <p class="text-lg font-bold text-slate-900">منصة إخبارية متعددة اللغات</p>
                <p class="text-sm text-slate-600">أخبار، تقارير وتحليلات</p>
            </div>
            <a href="{{ route('editorial.login') }}" class="rounded-full border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700 transition hover:border-red-700 hover:text-red-700">
                دخول غرفة التحرير
            </a>
        </div>
    </header>

    <nav class="bg-[#17272c] text-white" aria-label="الأقسام">
        <div class="mx-auto flex max-w-7xl gap-2 overflow-x-auto px-4 py-3 text-sm font-bold">
            <a href="{{ route('home') }}" @class(['shrink-0 rounded-full px-4 py-2 transition hover:bg-white/10', 'bg-white/15' => ! $selectedSection])>
                الرئيسية
            </a>
            @foreach ($sections as $section)
                <a
                    href="{{ route('home', ['section' => $section->slug]) }}"
                    @class(['shrink-0 rounded-full px-4 py-2 transition hover:bg-white/10', 'bg-white/15' => $selectedSection?->is($section)])
                >
                    {{ $section->name['ar'] ?? $section->name['fr'] ?? $section->slug }}
                </a>
            @endforeach
        </div>
    </nav>

    <main id="articles" class="mx-auto max-w-7xl px-4 py-6 sm:py-8">
        <div class="mb-6 flex flex-wrap items-end justify-between gap-3 border-b-2 border-red-700 pb-3">
            <div>
                <p class="text-sm font-bold uppercase tracking-wide text-red-700">Al Salil News</p>
                <h1 class="mt-1 text-2xl font-bold sm:text-3xl">
                    {{ $selectedSection ? ($selectedSection->name['ar'] ?? $selectedSection->slug) : 'آخر الأخبار' }}
                </h1>
            </div>
            <p class="text-sm text-slate-600">محتوى غرفة الأخبار المنشور</p>
        </div>

        @if ($articles->isEmpty())
            <section class="rounded-2xl border border-slate-200 bg-white px-5 py-12 text-center shadow-sm" aria-live="polite">
                <h2 class="text-xl font-bold text-slate-900">لا توجد أخبار منشورة حالياً</h2>
                <p class="mt-2 text-slate-600">ستظهر المقالات هنا بعد اعتمادها ونشرها.</p>
            </section>
        @else
            @php
                $leadArticle = $articles->first();
                $otherArticles = $articles->skip(1);
                $leadImage = $leadArticle->media->first(fn ($media) => str_starts_with($media->mime_type, 'image/'));
            @endphp

            <section class="grid gap-5 lg:grid-cols-[minmax(0,1.7fr)_minmax(18rem,1fr)]" aria-label="أبرز الأخبار">
                <article class="relative isolate flex min-h-[22rem] overflow-hidden rounded-2xl bg-slate-900 sm:min-h-[30rem]">
                    @if ($leadImage)
                        <img
                            src="{{ route('api.v1.articles.media', [$leadArticle, $leadImage]) }}"
                            alt="{{ $leadImage->alt_text ?: ($leadArticle->title_ar ?: $leadArticle->title) }}"
                            class="absolute inset-0 z-0 h-full w-full object-cover"
                            fetchpriority="high"
                        >
                    @else
                        <div class="absolute inset-0 z-0 bg-gradient-to-br from-slate-700 via-slate-800 to-[#17272c]" aria-hidden="true"></div>
                    @endif
                    <div class="absolute inset-0 z-10 bg-gradient-to-t from-slate-950/95 via-slate-950/45 to-transparent" aria-hidden="true"></div>
                    <div class="relative z-20 mt-auto w-full p-5 text-white sm:p-8">
                        <p class="mb-3 inline-flex rounded-full bg-red-700 px-3 py-1 text-sm font-bold">
                            {{ $leadArticle->section?->name['ar'] ?? 'أخبار' }}
                        </p>
                        <h2 class="max-w-3xl text-2xl font-bold leading-tight sm:text-4xl">
                            {{ $leadArticle->title_ar ?: $leadArticle->title }}
                        </h2>
                        @if ($leadArticle->summary)
                            <p class="mt-3 max-w-2xl text-base leading-7 text-white/90 sm:text-lg">
                                {{ $leadArticle->summary }}
                            </p>
                        @endif
                        @if ($leadArticle->published_at)
                            <time class="mt-4 block text-sm text-white/75" datetime="{{ $leadArticle->published_at->toAtomString() }}">
                                {{ $leadArticle->published_at->format('d/m/Y') }}
                            </time>
                        @endif
                    </div>
                </article>

                <aside class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="latest-news-heading">
                    <h2 id="latest-news-heading" class="border-r-4 border-red-700 pr-3 text-xl font-bold">أحدث الأخبار</h2>
                    @if ($otherArticles->isEmpty())
                        <p class="mt-5 text-slate-600">لا توجد مقالات أخرى منشورة.</p>
                    @else
                        <div class="mt-3 divide-y divide-slate-200">
                            @foreach ($otherArticles->take(5) as $article)
                                <article class="py-4 first:pt-2">
                                    <p class="text-xs font-bold text-red-700">
                                        {{ $article->section?->name['ar'] ?? 'أخبار' }}
                                    </p>
                                    <h3 class="mt-1 text-base font-bold leading-7 text-slate-900">
                                        {{ $article->title_ar ?: $article->title }}
                                    </h3>
                                    @if ($article->published_at)
                                        <time class="mt-2 block text-xs text-slate-500" datetime="{{ $article->published_at->toAtomString() }}">
                                            {{ $article->published_at->format('d/m/Y') }}
                                        </time>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    @endif
                </aside>
            </section>

            @if ($otherArticles->count() > 5)
                <section class="mt-8" aria-labelledby="more-news-heading">
                    <h2 id="more-news-heading" class="mb-4 border-r-4 border-red-700 pr-3 text-xl font-bold">المزيد من الأخبار</h2>
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($otherArticles->skip(5) as $article)
                            @php($articleImage = $article->media->first(fn ($media) => str_starts_with($media->mime_type, 'image/')))
                            <article class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
                                @if ($articleImage)
                                    <img
                                        src="{{ route('api.v1.articles.media', [$article, $articleImage]) }}"
                                        alt="{{ $articleImage->alt_text ?: ($article->title_ar ?: $article->title) }}"
                                        class="h-44 w-full object-cover"
                                        loading="lazy"
                                    >
                                @else
                                    <div class="h-44 bg-gradient-to-br from-slate-200 to-slate-300" aria-hidden="true"></div>
                                @endif
                                <div class="p-4">
                                    <p class="text-xs font-bold text-red-700">{{ $article->section?->name['ar'] ?? 'أخبار' }}</p>
                                    <h3 class="mt-2 text-lg font-bold leading-7">{{ $article->title_ar ?: $article->title }}</h3>
                                    @if ($article->summary)
                                        <p class="mt-2 line-clamp-3 text-sm leading-6 text-slate-600">{{ $article->summary }}</p>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
        @endif
    </main>

    <footer class="mt-8 bg-[#17272c] text-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-2 px-4 py-6 text-sm sm:flex-row sm:items-center sm:justify-between">
            <p>السليل نيوز — منصة إخبارية متعددة اللغات</p>
            <a href="{{ route('editorial.login') }}" class="font-bold text-white/80 hover:text-white">دخول غرفة التحرير</a>
        </div>
    </footer>
</body>
</html>
