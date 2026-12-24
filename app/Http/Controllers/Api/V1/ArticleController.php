<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ArticleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Cache::add('articles:cache-version', 1);
        $version = Cache::get('articles:cache-version');
        $cacheKey = 'articles:index:'.$version.':'.md5($request->fullUrl());
        $articles = Cache::remember($cacheKey, now()->addMinutes(5), fn () => Article::query()->where('status', 'published')->with(['section', 'author'])->when($request->query('section'), fn ($q, $slug) => $q->whereHas('section', fn ($s) => $s->where('slug', $slug)))->latest('published_at')->paginate(15));

        return response()->json($articles);
    }

    public function show(Article $article): JsonResponse
    {
        abort_unless($article->status === 'published', 404);

        Cache::add('articles:cache-version', 1);
        $version = Cache::get('articles:cache-version');
        $data = Cache::remember('articles:show:'.$version.':'.$article->id, now()->addMinutes(5), fn () => $article->load(['section', 'category', 'author', 'tags', 'media']));

        return response()->json(['data' => $data]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('articles.create'), 403);
        $data = $request->validate(['section_id' => ['required', 'exists:sections,id'], 'category_id' => ['nullable', 'exists:categories,id'], 'locale' => ['required', 'in:ar,fr,en'], 'title' => ['required', 'string', 'max:255'], 'subtitle' => ['nullable', 'string', 'max:255'], 'summary' => ['nullable', 'string'], 'content' => ['required', 'string'], 'sources' => ['nullable', 'array']]);
        $data['author_id'] = $request->user()->id;
        $data['slug'] = Str::slug($data['title']).'-'.Str::lower(Str::random(8));
        $data['status'] = 'draft';
        $article = Article::create($data);

        return response()->json(['data' => $article], 201);
    }

    public function update(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('update', $article), 403);
        $article->update($request->validate(['title' => ['sometimes', 'string', 'max:255'], 'subtitle' => ['nullable', 'string', 'max:255'], 'summary' => ['nullable', 'string'], 'content' => ['sometimes', 'string'], 'section_id' => ['sometimes', 'exists:sections,id'], 'category_id' => ['nullable', 'exists:categories,id']]));
        $this->invalidateArticleCache();

        return response()->json(['data' => $article->refresh()]);
    }

    public function destroy(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('delete', $article), 403);
        $article->delete();
        $this->invalidateArticleCache();

        return response()->json([], 204);
    }

    public function submit(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('submit', $article), 403);
        $article->update(['status' => 'submitted']);

        return response()->json(['data' => $article]);
    }

    public function approve(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->hasPermission('articles.review'), 403);
        $article->update(['status' => 'approved']);

        return response()->json(['data' => $article]);
    }

    public function reject(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->hasPermission('articles.review'), 403);
        $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $article->update(['status' => 'rejected']);

        return response()->json(['data' => $article]);
    }

    public function requestCorrections(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->hasPermission('articles.review'), 403);
        $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $article->update(['status' => 'corrections_requested']);

        return response()->json(['data' => $article]);
    }

    public function publish(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->hasPermission('articles.publish'), 403);
        $article->update(['status' => 'published', 'published_at' => now()]);
        $this->invalidateArticleCache();

        return response()->json(['data' => $article]);
    }

    private function invalidateArticleCache(): void
    {
        Cache::add('articles:cache-version', 1);
        Cache::increment('articles:cache-version');
    }
}
