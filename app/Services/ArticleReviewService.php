<?php

namespace App\Services;

use App\Models\Article;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ArticleReviewService
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PublicArticleCacheInvalidator $cacheInvalidator,
    ) {}

    public function approve(Article $article, User $reviewer, Request $request): Article
    {
        abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);

        return DB::transaction(function () use ($article, $reviewer, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);
            abort_unless($article->status === 'submitted', 422, 'Seul un article soumis peut être approuvé.');

            $oldStatus = $article->status;
            $article->approved_content_hash = $article->publicationContentHash();
            $article->status = 'approved';
            $article->save();
            $this->auditLogger->log(
                'article.approved',
                $article,
                null,
                ['status' => $oldStatus],
                ['status' => $article->status],
                $request,
            );

            return $article;
        });
    }

    public function reject(Article $article, User $reviewer, string $reason, Request $request): Article
    {
        abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);

        $article = DB::transaction(function () use ($article, $reviewer, $reason, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);
            abort_unless($article->status === 'submitted', 422, 'Seul un article soumis peut être rejeté.');

            $oldStatus = $article->status;
            $article->update(['status' => 'rejected']);
            $this->auditLogger->log(
                'article.rejected',
                $article,
                ['reason' => $reason],
                ['status' => $oldStatus],
                ['status' => $article->status],
                $request,
            );

            return $article;
        });

        $this->cacheInvalidator->invalidate();

        return $article;
    }

    public function requestCorrections(Article $article, User $reviewer, string $reason, Request $request): Article
    {
        abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);

        $article = DB::transaction(function () use ($article, $reviewer, $reason, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);
            abort_unless($article->status === 'submitted', 422, 'Seul un article soumis peut recevoir une demande de corrections.');

            $oldStatus = $article->status;
            $article->update(['status' => 'corrections_requested']);
            $this->auditLogger->log(
                'article.corrections_requested',
                $article,
                ['reason' => $reason],
                ['status' => $oldStatus],
                ['status' => $article->status],
                $request,
            );

            return $article;
        });

        $this->cacheInvalidator->invalidate();

        return $article;
    }
}
