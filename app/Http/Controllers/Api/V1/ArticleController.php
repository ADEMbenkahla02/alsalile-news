<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PublicArticleResource;
use App\Models\Article;
use App\Services\ArticleDataValidator;
use App\Services\ArticleEditor;
use App\Services\ArticleReviewService;
use App\Services\AuditLogger;
use App\Services\PublicArticleCacheInvalidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ArticleController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Cache::add('articles:cache-version', 1);
        $version = Cache::get('articles:cache-version');
        $cacheKey = 'articles:index:'.$version.':'.md5($request->fullUrl());
        $articles = Cache::remember($cacheKey, now()->addMinutes(5), fn () => Article::query()->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now())->with(['section', 'author', 'media'])->when($request->query('section'), fn ($q, $slug) => $q->whereHas('section', fn ($s) => $s->where('slug', $slug)))->latest('published_at')->paginate(15));

        return PublicArticleResource::collection($articles);
    }

    public function show(Article $article): PublicArticleResource
    {
        abort_unless($article->status === 'published' && $article->published_at !== null && $article->published_at->lessThanOrEqualTo(now()), 404);

        Cache::add('articles:cache-version', 1);
        $version = Cache::get('articles:cache-version');
        $data = Cache::remember('articles:show:'.$version.':'.$article->id, now()->addMinutes(5), fn () => $article->load([
            'section',
            'category',
            'author',
            'tags',
            'media',
            'relatedArticles' => fn ($query) => $query->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now())->with(['section', 'author']),
        ]));

        return new PublicArticleResource($data);
    }

    public function editorialIndex(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('viewAny', Article::class), 403);

        $isEditorInChief = $request->user()->isEditorInChief();
        $rules = [
            'status' => ['sometimes', 'in:draft,submitted,in_review,corrections_requested,approved,scheduled,published,archived,rejected'],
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

    public function reviewQueue(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('review', Article::class), 403);

        $articles = Article::query()
            ->whereIn('status', ['submitted', 'in_review'])
            ->with(['section', 'author'])
            ->orderByRaw("case when status = 'in_review' then 0 else 1 end")
            ->orderBy('updated_at')
            ->paginate(20);

        return response()->json($articles);
    }

    public function history(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('view', $article), 403);

        return response()->json([
            'data' => $article->history()->with('actor:id,name')->paginate(50),
        ]);
    }

    public function managementShow(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('view', $article), 403);

        $article->load([
            'section',
            'category',
            'author',
            'tags',
            'media',
            'versions' => fn ($query) => $query->orderByDesc('version_number'),
            'history' => fn ($query) => $query->with('actor:id,name')->limit(100),
            'relatedArticles' => function ($query) use ($request): void {
                if (! $request->user()->isEditorInChief()) {
                    $query->where(fn ($related) => $related
                        ->where('status', 'published')
                        ->orWhere('author_id', $request->user()->id));
                }
            },
        ]);

        return response()->json(['data' => $article]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('create', Article::class), 403);
        $data = app(ArticleDataValidator::class)->validate($request, $request->user());
        $article = app(ArticleEditor::class)->create($data, $request->user(), $request);

        return response()->json(['data' => $article], 201);
    }

    public function update(Request $request, Article $article): JsonResponse
    {
        abort_unless($request->user()->can('update', $article), 403);
        $data = app(ArticleDataValidator::class)->validate($request, $request->user(), $article);

        return response()->json(['data' => app(ArticleEditor::class)->update($article, $data, $request->user(), $request)]);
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
        app(PublicArticleCacheInvalidator::class)->invalidate();

        return response()->json([], 204);
    }

    public function submit(Request $request, Article $article, ArticleReviewService $reviewService): JsonResponse
    {
        $article = $reviewService->submit($article, $request->user(), $request);

        return response()->json(['data' => $article]);
    }

    public function startReview(Request $request, Article $article, ArticleReviewService $reviewService): JsonResponse
    {
        $article = $reviewService->startReview($article, $request->user(), $request);

        return response()->json(['data' => $article]);
    }

    public function approve(Request $request, Article $article, ArticleReviewService $reviewService): JsonResponse
    {
        $article = $reviewService->approve($article, $request->user(), $request);

        return response()->json(['data' => $article]);
    }

    public function reject(Request $request, Article $article, ArticleReviewService $reviewService): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $article = $reviewService->reject($article, $request->user(), $data['reason'], $request);

        return response()->json(['data' => $article]);
    }

    public function requestCorrections(Request $request, Article $article, ArticleReviewService $reviewService): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $article = $reviewService->requestCorrections($article, $request->user(), $data['reason'], $request);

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
        app(PublicArticleCacheInvalidator::class)->invalidate();

        return response()->json(['data' => $article]);
    }

    public function schedule(Request $request, Article $article, ArticleReviewService $reviewService): JsonResponse
    {
        $data = $request->validate([
            'scheduled_for' => ['required', 'date_format:Y-m-d\\TH:i'],
        ]);
        $article = $reviewService->schedule($article, $request->user(), $data['scheduled_for'], $request);

        return response()->json(['data' => $article]);
    }

    public function archive(Request $request, Article $article, ArticleReviewService $reviewService): JsonResponse
    {
        $article = $reviewService->archive($article, $request->user(), $request);

        return response()->json(['data' => $article]);
    }
}
