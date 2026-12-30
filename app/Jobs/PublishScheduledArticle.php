<?php

namespace App\Jobs;

use App\Models\Article;
use App\Services\AuditLogger;
use App\Services\PublicArticleCacheInvalidator;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublishScheduledArticle implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public int $uniqueFor = 86400;

    public function __construct(public int $articleId) {}

    public function backoff(): array
    {
        return [30, 60, 120, 300];
    }

    public function uniqueId(): string
    {
        return (string) $this->articleId;
    }

    public function handle(PublicArticleCacheInvalidator $cacheInvalidator, AuditLogger $auditLogger): void
    {
        $changed = DB::transaction(function () use ($auditLogger): bool {
            $article = Article::query()->lockForUpdate()->find($this->articleId);

            if ($article === null || $article->status !== 'scheduled') {
                return false;
            }

            if ($article->scheduled_at === null || $article->scheduled_at->isFuture()) {
                return false;
            }

            $oldValues = ['status' => $article->status, 'scheduled_at' => $article->scheduled_at];
            if (! $article->hasCurrentApproval()) {
                if (! $article->returnScheduledArticleToReview()) {
                    return false;
                }

                $auditLogger->logWithoutModel(
                    'article.schedule_cancelled',
                    Article::class,
                    $article->id,
                    ['reason' => 'Approval fingerprint changed before publication.'],
                    $oldValues,
                    ['status' => $article->status, 'scheduled_at' => $article->scheduled_at],
                );

                return true;
            }

            if (! $article->publishWhenScheduled()) {
                return false;
            }

            $auditLogger->logWithoutModel(
                'article.published',
                Article::class,
                $article->id,
                ['scheduled' => true],
                $oldValues,
                ['status' => $article->status, 'published_at' => $article->published_at],
            );

            return true;
        });

        if ($changed) {
            $cacheInvalidator->invalidate();
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(AuditLogger::class)->logWithoutModel(
            'article.scheduled_publication_failed',
            Article::class,
            $this->articleId,
            ['exception_class' => $exception ? $exception::class : null],
        );
    }
}
