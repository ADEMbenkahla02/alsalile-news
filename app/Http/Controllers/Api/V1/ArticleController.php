<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicArticleResource;
use App\Models\Article;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ArticleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Cache::add('articles:cache-version', 1);
        $version = Cache::get('articles:cache-version');
        $cacheKey = 'articles:index:'.$version.':'.md5($request->fullUrl());
        $articles = Cache::remember($cacheKey, now()->addMinutes(5), fn () => Article::query()->where('status', 'published')->with(['section', 'author'])->when($request->query('section'), fn ($q, $slug) => $q->whereHas('section', fn ($s) => $s->where('slug', $slug)))->latest('published_at')->paginate(15));

        return PublicArticleResource::collection($articles);
    }

    public function show(Article $article): PublicArticleResource
    {
        abort_unless($article->status === 'published', 404);

        Cache::add('articles:cache-version', 1);
        $version = Cache::get('articles:cache-version');
        $data = Cache::remember('articles:show:'.$version.':'.$article->id, now()->addMinutes(5), fn () => $article->load(['section', 'category', 'author', 'tags', 'media']));

        return new PublicArticleResource($data);
    }

    public function editorialIndex(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('viewAny', Article::class), 403);

        $isEditorInChief = $request->user()->isEditorInChief();
        $rules = [
            'status' => ['sometimes', 'in:draft,submitted,approved,rejected,corrections_requested,published'],
            'search' => ['sometimes', 'string', 'max:150'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
        if ($isEditorInChief) {
            $rules += [
                'journalist_id' => ['sometimes', 'integer', 'exists:users,id'],
                'section_id' => ['sometimes', 'integer', 'exists:sections,id'],
                'date_from' => ['sometimes', 'date'],
                'date_to' => ['sometimes', 'date'],
            ];
        }

        $filters = $request->validate($rules);
        if (
            isset($filters['date_from'], $filters['date_to']) &&
            Carbon::parse($filters['date_to'])->lessThan(Carbon::parse($filters['date_from']))
        ) {
            throw ValidationException::withMessages([
                'date_to' => ['The date_to field must be after or equal to date_from.'],
            ]);
        }
        $articles = Article::query()->with(['section', 'category', 'author']);
        if (! $isEditorInChief) {
            $articles->where('author_id', $request->user()->id);
        } elseif (isset($filters['journalist_id'])) {
            $articles->where('author_id', $filters['journalist_id']);
        }

        $articles
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['section_id']), fn ($query) => $query->where('section_id', $filters['section_id']))
            ->when(isset($filters['date_from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['date_from']))
            ->when(isset($filters['date_to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['date_to']))
            ->when(isset($filters['search']), function ($query) use ($filters): void {
                $term = '%'.$filters['search'].'%';
                $query->where(function ($searchQuery) use ($term): void {
                    $searchQuery
                        ->where('title', 'like', $term)
                        ->orWhere('subtitle', 'like', $term)
                        ->orWhere('summary', 'like', $term)
                        ->orWhere('content', 'like', $term);
                });
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        return response()->json($articles->paginate($filters['per_page'] ?? 20));
    }

    public function managementShow(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('view', $article), 403);

        return response()->json(['data' => $article->load(['section', 'category', 'author', 'tags', 'media'])]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('create', Article::class), 403);
        $data = $request->validate(['section_id' => ['required', 'exists:sections,id'], 'category_id' => ['nullable', 'exists:categories,id'], 'locale' => ['required', 'in:ar,fr,en'], 'title' => ['required', 'string', 'max:255'], 'subtitle' => ['nullable', 'string', 'max:255'], 'summary' => ['nullable', 'string'], 'content' => ['required', 'string'], 'sources' => ['nullable', 'array']]);
        $data['author_id'] = $request->user()->id;
        $data['slug'] = Str::slug($data['title']).'-'.Str::lower(Str::random(8));
        $data['status'] = 'draft';
        $article = DB::transaction(function () use ($data, $request): Article {
            $article = Article::create($data);
            app(AuditLogger::class)->log(
                'article.created',
                $article,
                ['title' => $article->title],
                null,
                ['author_id' => $article->author_id, 'status' => $article->status],
                $request,
            );

            return $article;
        });

        return response()->json(['data' => $article], 201);
    }

    public function update(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('update', $article), 403);
        $data = $request->validate(['title' => ['sometimes', 'string', 'max:255'], 'subtitle' => ['nullable', 'string', 'max:255'], 'summary' => ['nullable', 'string'], 'content' => ['sometimes', 'string'], 'section_id' => ['sometimes', 'exists:sections,id'], 'category_id' => ['nullable', 'exists:categories,id']]);
        $article = DB::transaction(function () use ($article, $data, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless($request->user()->can('update', $article), 403);
            $oldValues = $article->only([...array_keys($data), 'status']);
            $article->update($data);
            $changedFields = array_intersect([...array_keys($data), 'status'], array_keys($article->getChanges()));
            app(AuditLogger::class)->log(
                'article.updated',
                $article,
                null,
                array_intersect_key($oldValues, array_flip($changedFields)),
                $article->only($changedFields),
                $request,
            );

            return $article;
        });
        $this->invalidateArticleCache();

        return response()->json(['data' => $article->refresh()]);
    }

    public function destroy(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('delete', $article), 403);
        DB::transaction(function () use ($article, $request): void {
            $oldValues = ['status' => $article->status, 'deleted_at' => $article->deleted_at];
            $article->delete();
            app(AuditLogger::class)->log(
                'article.deleted',
                $article,
                null,
                $oldValues,
                ['status' => $article->status, 'deleted_at' => $article->deleted_at],
                $request,
            );
        });
        $this->invalidateArticleCache();

        return response()->json([], 204);
    }

    public function submit(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('submit', $article), 403);
        $article = DB::transaction(function () use ($article, $request): Article {
            $oldValues = ['status' => $article->status];
            $article->update(['status' => 'submitted']);
            app(AuditLogger::class)->log('article.submitted', $article, null, $oldValues, ['status' => $article->status], $request);

            return $article;
        });

        return response()->json(['data' => $article]);
    }

    public function approve(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('review', Article::class), 403);
        $article = DB::transaction(function () use ($article, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            $oldValues = ['status' => $article->status];
            abort_if($article->status === 'published', 422, 'Published articles cannot be approved again.');
            $article->approved_content_hash = $article->publicationContentHash();
            $article->status = 'approved';
            $article->save();
            app(AuditLogger::class)->log('article.approved', $article, null, $oldValues, ['status' => $article->status], $request);

            return $article;
        });

        return response()->json(['data' => $article]);
    }

    public function reject(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('review', Article::class), 403);
        $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $article = DB::transaction(function () use ($article, $request): Article {
            $oldValues = ['status' => $article->status];
            $article->update(['status' => 'rejected']);
            app(AuditLogger::class)->log(
                'article.rejected',
                $article,
                ['reason' => $request->string('reason')->toString()],
                $oldValues,
                ['status' => $article->status],
                $request,
            );

            return $article;
        });

        return response()->json(['data' => $article]);
    }

    public function requestCorrections(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('review', Article::class), 403);
        $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $article = DB::transaction(function () use ($article, $request): Article {
            $oldValues = ['status' => $article->status];
            $article->update(['status' => 'corrections_requested']);
            app(AuditLogger::class)->log(
                'article.corrections_requested',
                $article,
                ['reason' => $request->string('reason')->toString()],
                $oldValues,
                ['status' => $article->status],
                $request,
            );

            return $article;
        });

        return response()->json(['data' => $article]);
    }

    public function publish(Request $request, Article $article): JsonResponse
    {
        $published = DB::transaction(function () use ($article, $request): bool {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            $oldValues = ['status' => $article->status, 'published_at' => $article->published_at];
            if (! $article->publishFor($request->user())) {
                return false;
            }

            app(AuditLogger::class)->log(
                'article.published',
                $article,
                null,
                $oldValues,
                ['status' => $article->status, 'published_at' => $article->published_at],
                $request,
            );

            return true;
        });

        if (! $published) {
            app(AuditLogger::class)->log('article.publish.refused', $article, ['reason' => 'No active authorization or delegation'], ['status' => $article->status], null, $request);
            abort(403);
        }
        $article->refresh();
        $this->invalidateArticleCache();

        return response()->json(['data' => $article]);
    }

    private function invalidateArticleCache(): void
    {
        Cache::add('articles:cache-version', 1);
        Cache::increment('articles:cache-version');
    }
}
