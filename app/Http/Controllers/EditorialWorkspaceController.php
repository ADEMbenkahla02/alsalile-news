<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\V1\CategoryManagementController as ApiCategoryManagementController;
use App\Http\Controllers\Api\V1\SectionManagementController as ApiSectionManagementController;
use App\Models\Article;
use App\Models\ArticleVersion;
use App\Models\Category;
use App\Models\Media;
use App\Models\Section;
use App\Services\ArticleContentSanitizer;
use App\Services\ArticleDataValidator;
use App\Services\ArticleEditor;
use App\Services\ArticleReviewService;
use App\Services\ArticleVersionManager;
use App\Services\AuditLogger;
use App\Services\MediaEditor;
use App\Services\PublicArticleCacheInvalidator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EditorialWorkspaceController extends Controller
{
    public function dashboard(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', Article::class), 403);

        $articlesQuery = Article::query()
            ->when(! $request->user()->isEditorInChief(), fn ($query) => $query->where('author_id', $request->user()->id));
        $statusCounts = (clone $articlesQuery)
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');
        $recentArticles = (clone $articlesQuery)
            ->with(['section', 'author'])
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get();

        return view('editorial.dashboard', compact('recentArticles', 'statusCounts'));
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('viewAny', Article::class), 403);
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:draft,submitted,in_review,corrections_requested,approved,scheduled,published,archived,rejected'],
        ]);
        $search = trim($filters['search'] ?? '');
        $articles = Article::query()
            ->with(['section', 'author'])
            ->when(! $request->user()->isEditorInChief(), fn ($query) => $query->where('author_id', $request->user()->id))
            ->when($search !== '', fn ($query) => $query->where(fn ($searchQuery) => $searchQuery
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('title_ar', 'like', '%'.$search.'%')
                ->orWhere('summary', 'like', '%'.$search.'%')))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->orderByDesc('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('editorial.articles.index', compact('articles', 'filters'));
    }

    public function reviewQueue(Request $request): View
    {
        abort_unless($request->user()->can('review', Article::class), 403);

        $articles = Article::query()
            ->whereIn('status', ['submitted', 'in_review'])
            ->with(['section', 'author'])
            ->orderByRaw("case when status = 'in_review' then 0 else 1 end")
            ->orderBy('updated_at')
            ->paginate(20);

        return view('editorial.articles.review-queue', compact('articles'));
    }

    public function history(Request $request, Article $article): View
    {
        abort_unless($request->user()->can('view', $article), 403);

        $history = $article->history()->with('actor:id,name')->paginate(50);

        return view('editorial.articles.history', compact('article', 'history'));
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('create', Article::class), 403);

        return view('editorial.articles.edit', [
            'article' => null,
            'sections' => Section::query()->with('categories')->orderBy('sort_order')->get(),
            'relatedArticles' => $this->availableRelatedArticles($request),
            'mediaItems' => $this->availableMedia($request),
            'versions' => collect(),
            'selectedRelatedArticleIds' => [],
            'selectedMediaIds' => [],
            'sanitizedContent' => '',
        ]);
    }

    public function edit(Request $request, Article $article): View
    {
        abort_unless($request->user()->can('update', $article), 403);
        $article->load([
            'versions' => fn ($query) => $query->with('author:id,name')->orderByDesc('version_number'),
            'relatedArticles',
            'media',
        ]);

        return view('editorial.articles.edit', [
            'article' => $article,
            'sections' => Section::query()->with('categories')->orderBy('sort_order')->get(),
            'relatedArticles' => $this->availableRelatedArticles($request, $article),
            'mediaItems' => $this->availableMedia($request),
            'versions' => $article->versions,
            'selectedRelatedArticleIds' => $article->relatedArticles->pluck('id')->all(),
            'selectedMediaIds' => $article->media->pluck('id')->all(),
            'sanitizedContent' => app(ArticleContentSanitizer::class)->sanitize($article->content),
        ]);
    }

    public function store(Request $request, ArticleDataValidator $validator, ArticleEditor $editor): RedirectResponse
    {
        abort_unless($request->user()->can('create', Article::class), 403);
        $article = $editor->create($validator->validate($request, $request->user()), $request->user(), $request);

        return redirect()->route('editorial.articles.edit', $article)->with('status', 'Brouillon enregistré.');
    }

    public function update(
        Request $request,
        Article $article,
        ArticleDataValidator $validator,
        ArticleEditor $editor,
    ): RedirectResponse {
        abort_unless($request->user()->can('update', $article), 403);
        $editor->update($article, $validator->validate($request, $request->user(), $article), $request->user(), $request);

        return redirect()->route('editorial.articles.edit', $article)->with('status', 'Article enregistré.');
    }

    public function submit(Request $request, Article $article, ArticleReviewService $reviewService): RedirectResponse
    {
        $reviewService->submit($article, $request->user(), $request);

        return redirect()->route('editorial.articles.index')->with('status', 'Article soumis pour relecture.');
    }

    public function approve(Request $request, Article $article, ArticleReviewService $reviewService): RedirectResponse
    {
        $reviewService->approve($article, $request->user(), $request);

        return redirect()->route('editorial.articles.edit', $article)->with('status', 'Article approuvé; sa publication reste une étape distincte.');
    }

    public function startReview(Request $request, Article $article, ArticleReviewService $reviewService): RedirectResponse
    {
        $reviewService->startReview($article, $request->user(), $request);

        return redirect()->route('editorial.articles.edit', $article)->with('status', 'Article pris en charge pour relecture.');
    }

    public function reject(Request $request, Article $article, ArticleReviewService $reviewService): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $reviewService->reject($article, $request->user(), $data['reason'], $request);

        return redirect()->route('editorial.articles.edit', $article)->with('status', 'Article rejeté.');
    }

    public function requestCorrections(Request $request, Article $article, ArticleReviewService $reviewService): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $reviewService->requestCorrections($article, $request->user(), $data['reason'], $request);

        return redirect()->route('editorial.articles.edit', $article)->with('status', 'Corrections demandées au journaliste.');
    }

    public function publish(
        Request $request,
        Article $article,
        PublicArticleCacheInvalidator $cacheInvalidator,
    ): RedirectResponse {
        $article = DB::transaction(function () use ($request, $article): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            $oldValues = ['status' => $article->status, 'published_at' => $article->published_at];
            abort_unless($article->publishFor($request->user()), 403, 'Cet article ne peut pas être publié par ce compte.');
            app(AuditLogger::class)->log(
                'article.published',
                $article,
                null,
                $oldValues,
                ['status' => $article->status, 'published_at' => $article->published_at],
                $request,
            );

            return $article;
        });
        $cacheInvalidator->invalidate();

        return redirect()->route('editorial.articles.edit', $article)->with('status', 'Article publié.');
    }

    public function schedule(Request $request, Article $article, ArticleReviewService $reviewService): RedirectResponse
    {
        $data = $request->validate([
            'scheduled_for' => ['required', 'date_format:Y-m-d\\TH:i'],
        ]);
        $reviewService->schedule($article, $request->user(), $data['scheduled_for'], $request);

        return redirect()->route('editorial.articles.edit', $article)->with('status', 'Publication programmée à l’heure de Tunis.');
    }

    public function archive(Request $request, Article $article, ArticleReviewService $reviewService): RedirectResponse
    {
        $reviewService->archive($article, $request->user(), $request);

        return redirect()->route('editorial.articles.index')->with('status', 'Article archivé.');
    }

    public function preview(Request $request, Article $article, ArticleContentSanitizer $sanitizer): View
    {
        abort_unless($request->user()->can('view', $article), 403);

        return view('editorial.articles.preview', [
            'article' => $article->load(['section', 'author', 'media']),
            'safeContent' => $sanitizer->sanitize($article->content),
        ]);
    }

    public function restoreVersion(
        Request $request,
        Article $article,
        ArticleVersion $version,
        ArticleVersionManager $versionManager,
        PublicArticleCacheInvalidator $cacheInvalidator,
    ): RedirectResponse {
        abort_unless($request->user()->can('update', $article), 403);
        DB::transaction(function () use ($request, $article, $version, $versionManager): void {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless($request->user()->can('update', $article), 403);
            $version = $article->versions()->findOrFail($version->id);
            $oldValues = $article->only(['title', 'content', 'status']);
            $versionManager->restore($version, $article, $request->user());
            $article->refresh();
            app(AuditLogger::class)->log(
                'article.version_restored',
                $article,
                ['restored_version' => $version->version_number],
                $oldValues,
                $article->only(['title', 'content', 'status']),
                $request,
            );
        });
        $cacheInvalidator->invalidate();

        return redirect()->route('editorial.articles.edit', $article)->with('status', 'Version restaurée comme nouvelle version.');
    }

    /**
     * @return Collection<int, Article>
     */
    private function availableRelatedArticles(Request $request, ?Article $article = null): Collection
    {
        return Article::query()
            ->where('id', '!=', $article?->id ?? 0)
            ->when(! $request->user()->isEditorInChief(), fn ($query) => $query->where(fn ($visible) => $visible
                ->where('status', 'published')
                ->orWhere('author_id', $request->user()->id)))
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get(['id', 'title', 'title_ar', 'status']);
    }

    /**
     * @return Collection<int, Media>
     */
    private function availableMedia(Request $request): Collection
    {
        return Media::query()
            ->when(! $request->user()->isEditorInChief(), fn ($query) => $query->where('uploaded_by', $request->user()->id))
            ->latest()
            ->limit(100)
            ->get(['id', 'original_name', 'mime_type', 'alt_text', 'caption', 'credit']);
    }

    public function mediaIndex(Request $request): View
    {
        abort_unless($request->user()->hasPermission('media.read'), 403);
        $mediaItems = Media::query()
            ->when(! $request->user()->isEditorInChief(), fn ($query) => $query->where('uploaded_by', $request->user()->id))
            ->with('uploader:id,name')
            ->latest()
            ->paginate(30);

        return view('editorial.media.index', compact('mediaItems'));
    }

    public function storeMedia(Request $request, MediaEditor $mediaEditor): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('media.create'), 403);
        $mediaEditor->upload($request, $request->user());

        return redirect()->route('editorial.media.index')->with('status', 'Média téléversé.');
    }

    public function updateMedia(Request $request, Media $media, MediaEditor $mediaEditor): RedirectResponse
    {
        $mediaEditor->update($request, $media, $request->user());

        return redirect()->route('editorial.media.index')->with('status', 'Crédit et métadonnées mis à jour.');
    }

    public function sectionsIndex(Request $request): View
    {
        abort_unless($request->user()->isEditorInChief() && $request->user()->hasPermission('catalog.manage'), 403);
        $sections = Section::query()->with(['categories.parent', 'categories.children'])->orderBy('sort_order')->orderBy('id')->get();

        return view('editorial.sections.index', compact('sections'));
    }

    public function storeSection(Request $request, ApiSectionManagementController $controller): RedirectResponse
    {
        $controller->store($request);

        return redirect()->route('editorial.sections.index')->with('status', 'Rubrique créée.');
    }

    public function updateSection(Request $request, Section $section, ApiSectionManagementController $controller): RedirectResponse
    {
        $controller->update($request, $section);

        return redirect()->route('editorial.sections.index')->with('status', 'Rubrique mise à jour.');
    }

    public function destroySection(Request $request, Section $section, ApiSectionManagementController $controller): RedirectResponse
    {
        $controller->destroy($request, $section);

        return redirect()->route('editorial.sections.index')->with('status', 'Rubrique supprimée.');
    }

    public function storeCategory(Request $request, ApiCategoryManagementController $controller): RedirectResponse
    {
        $controller->store($request);

        return redirect()->route('editorial.sections.index')->with('status', 'Sous-rubrique créée.');
    }

    public function updateCategory(Request $request, Category $category, ApiCategoryManagementController $controller): RedirectResponse
    {
        $controller->update($request, $category);

        return redirect()->route('editorial.sections.index')->with('status', 'Sous-rubrique mise à jour.');
    }

    public function destroyCategory(Request $request, Category $category, ApiCategoryManagementController $controller): RedirectResponse
    {
        $controller->destroy($request, $category);

        return redirect()->route('editorial.sections.index')->with('status', 'Sous-rubrique supprimée.');
    }
}
