<?php

namespace App\Services;

use App\Models\Article;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ArticleEditor
{
    public function __construct(
        private ArticleContentSanitizer $sanitizer,
        private ArticleVersionManager $versions,
        private AuditLogger $auditLogger,
        private PublicArticleCacheInvalidator $cacheInvalidator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $user, Request $request): Article
    {
        abort_unless(Gate::forUser($user)->allows('create', Article::class), 403);

        return DB::transaction(function () use ($data, $user, $request): Article {
            $relatedArticleIds = $data['related_article_ids'] ?? [];
            $mediaIds = $data['media_ids'] ?? [];
            $changeNote = $data['change_note'] ?? null;
            unset($data['related_article_ids'], $data['media_ids'], $data['change_note']);
            $data['content'] = $this->sanitizer->sanitize($data['content']);

            $article = Article::create([
                ...$data,
                'author_id' => $user->id,
                'slug' => Str::slug($data['title_ar'] ?? $data['title']).'-'.Str::lower(Str::random(8)),
                'status' => 'draft',
            ]);
            $article->relatedArticles()->sync($relatedArticleIds);
            $article->media()->sync($mediaIds);
            $this->versions->record($article, $user, $changeNote);
            $this->auditLogger->log(
                'article.created',
                $article,
                ['title' => $article->title],
                null,
                ['author_id' => $article->author_id, 'status' => $article->status],
                $request,
            );

            return $article;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Article $article, array $data, User $user, Request $request): Article
    {
        $article = DB::transaction(function () use ($article, $data, $user, $request): Article {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            abort_unless(Gate::forUser($user)->allows('update', $article), 403);

            $relatedArticleIds = $data['related_article_ids'] ?? null;
            $mediaIds = $data['media_ids'] ?? null;
            $changeNote = $data['change_note'] ?? null;
            $oldRelatedArticleIds = $article->relatedArticles()->orderBy('articles.id')->pluck('articles.id')->map(static fn ($id): int => (int) $id)->all();
            $oldMediaIds = $article->media()->orderBy('media.id')->pluck('media.id')->map(static fn ($id): int => (int) $id)->all();
            $relatedArticlesChanged = $relatedArticleIds !== null && $this->normalizedIds($relatedArticleIds) !== $oldRelatedArticleIds;
            $mediaChanged = $mediaIds !== null && $this->normalizedIds($mediaIds) !== $oldMediaIds;
            $originalStatus = $article->status;
            unset($data['related_article_ids'], $data['media_ids'], $data['change_note']);
            if (array_key_exists('content', $data)) {
                $data['content'] = $this->sanitizer->sanitize($data['content']);
            }

            $oldValues = $article->only([...array_keys($data), 'status']);
            $article->update($data);

            if ($relatedArticleIds !== null) {
                $article->relatedArticles()->sync($relatedArticleIds);
            }
            if ($mediaIds !== null) {
                $article->media()->sync($mediaIds);
            }

            if (($relatedArticlesChanged || $mediaChanged) && in_array($originalStatus, ['submitted', 'approved', 'rejected', 'published'], true)) {
                $article->approved_content_hash = null;
                $article->status = 'submitted';
                if ($originalStatus === 'published') {
                    $article->published_at = null;
                }
                $article->save();
            }

            $changedFields = array_intersect([...array_keys($data), 'status'], array_keys($article->getChanges()));
            $this->versions->record($article, $user, $changeNote);
            $newValues = $article->only($changedFields);
            $oldAuditValues = array_intersect_key($oldValues, array_flip($changedFields));
            if ($relatedArticlesChanged) {
                $oldAuditValues['related_article_ids'] = $oldRelatedArticleIds;
                $newValues['related_article_ids'] = $article->relatedArticles()->orderBy('articles.id')->pluck('articles.id')->map(static fn ($id): int => (int) $id)->all();
            }
            if ($mediaChanged) {
                $oldAuditValues['media_ids'] = $oldMediaIds;
                $newValues['media_ids'] = $article->media()->orderBy('media.id')->pluck('media.id')->map(static fn ($id): int => (int) $id)->all();
            }
            $this->auditLogger->log(
                'article.updated',
                $article,
                null,
                $oldAuditValues,
                $newValues,
                $request,
            );

            return $article;
        });

        $this->cacheInvalidator->invalidate();

        return $article->refresh();
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int, int>
     */
    private function normalizedIds(array $ids): array
    {
        $normalized = array_map('intval', $ids);
        sort($normalized);

        return $normalized;
    }
}
