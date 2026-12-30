<?php

namespace App\Services;

use App\Models\Article;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ArticleReviewService
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PublicArticleCacheInvalidator $cacheInvalidator,
    ) {}

    public function submit(Article $article, User $author, Request $request): Article
    {
        abort_unless(Gate::forUser($author)->allows('submit', $article), 403);

        return DB::transaction(function () use ($article, $author, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless(Gate::forUser($author)->allows('submit', $article), 403);
            $oldStatus = $article->status;
            $article->update(['status' => 'submitted']);
            $this->auditLogger->log(
                'article.submitted',
                $article,
                null,
                ['status' => $oldStatus],
                ['status' => $article->status],
                $request,
            );

            return $article;
        });
    }

    public function startReview(Article $article, User $reviewer, Request $request): Article
    {
        abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);

        return DB::transaction(function () use ($article, $reviewer, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);
            abort_unless($article->status === 'submitted', 422, 'Only a submitted article can enter review.');
            $oldStatus = $article->status;
            $article->update(['status' => 'in_review']);
            $this->auditLogger->log(
                'article.review_started',
                $article,
                null,
                ['status' => $oldStatus],
                ['status' => $article->status],
                $request,
            );

            return $article;
        });
    }

    public function approve(Article $article, User $reviewer, Request $request): Article
    {
        abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);

        $article = DB::transaction(function () use ($article, $reviewer, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);
            abort_unless(in_array($article->status, ['submitted', 'in_review'], true), 422, 'Only a submitted or reviewed article can be approved.');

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

        $this->cacheInvalidator->invalidate();

        return $article;
    }

    public function reject(Article $article, User $reviewer, string $reason, Request $request): Article
    {
        abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);

        $article = DB::transaction(function () use ($article, $reviewer, $reason, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless(Gate::forUser($reviewer)->allows('review', Article::class), 403);
            abort_unless(in_array($article->status, ['submitted', 'in_review'], true), 422, 'Only a submitted or reviewed article can be rejected.');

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
            abort_unless(in_array($article->status, ['submitted', 'in_review'], true), 422, 'Only a submitted or reviewed article can receive corrections.');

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

    public function schedule(Article $article, User $reviewer, string $scheduledFor, Request $request): Article
    {
        abort_unless(Gate::forUser($reviewer)->allows('schedule', $article), 403);

        $scheduledAt = Carbon::createFromFormat('Y-m-d\\TH:i', $scheduledFor, 'Africa/Tunis');
        if ($scheduledAt === false || $scheduledAt->lessThanOrEqualTo(now('Africa/Tunis'))) {
            throw ValidationException::withMessages([
                'scheduled_for' => ['The publication time must be a valid future time in Africa/Tunis.'],
            ]);
        }
        $scheduledAt->setTimezone('UTC');

        $article = DB::transaction(function () use ($article, $reviewer, $scheduledAt, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless(Gate::forUser($reviewer)->allows('schedule', $article), 403);
            abort_unless($article->status === 'approved' && $article->hasCurrentApproval(), 422, 'Only an approved, unchanged article can be scheduled.');
            $oldValues = ['status' => $article->status, 'scheduled_at' => $article->scheduled_at];
            abort_unless($article->scheduleFor($reviewer, $scheduledAt), 422, 'This article cannot be scheduled.');
            $this->auditLogger->log(
                'article.scheduled',
                $article,
                ['timezone' => 'Africa/Tunis'],
                $oldValues,
                ['status' => $article->status, 'scheduled_at' => $article->scheduled_at],
                $request,
            );

            return $article;
        });

        $this->cacheInvalidator->invalidate();

        return $article;
    }

    public function archive(Article $article, User $reviewer, Request $request): Article
    {
        abort_unless(Gate::forUser($reviewer)->allows('archive', $article), 403);

        $article = DB::transaction(function () use ($article, $reviewer, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless(Gate::forUser($reviewer)->allows('archive', $article), 403);
            $oldValues = ['status' => $article->status, 'published_at' => $article->published_at];
            abort_unless($article->archiveFor($reviewer), 422, 'Only a published article can be archived.');
            $this->auditLogger->log(
                'article.archived',
                $article,
                null,
                $oldValues,
                ['status' => $article->status, 'published_at' => $article->published_at],
                $request,
            );

            return $article;
        });

        $this->cacheInvalidator->invalidate();

        return $article;
    }
}
