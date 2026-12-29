<?php

namespace App\Services;

use App\Models\Article;
use App\Models\ArticleVersion;
use App\Models\User;

class ArticleVersionManager
{
    private const SNAPSHOT_ATTRIBUTES = [
        'title', 'title_ar', 'subtitle', 'summary', 'byline', 'content', 'section_id',
        'category_id', 'locale', 'sources', 'keywords', 'seo_title', 'seo_description',
        'canonical_url', 'scheduled_at', 'published_at', 'cover_path',
    ];

    public function record(Article $article, User $user, ?string $changeNote = null): ArticleVersion
    {
        $nextVersion = ((int) $article->versions()->max('version_number')) + 1;

        return $article->versions()->create([
            'user_id' => $user->id,
            'version_number' => $nextVersion,
            'snapshot' => $this->snapshot($article),
            'change_note' => $changeNote,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(Article $article): array
    {
        return [
            'attributes' => $article->only(self::SNAPSHOT_ATTRIBUTES),
            'related_article_ids' => $article->relatedArticles()->orderBy('articles.id')->pluck('articles.id')->all(),
            'media_ids' => $article->media()->orderBy('media.id')->pluck('media.id')->all(),
            'tag_ids' => $article->tags()->orderBy('tags.id')->pluck('tags.id')->all(),
        ];
    }

    public function restore(ArticleVersion $version, Article $article, User $user): ArticleVersion
    {
        $snapshot = $version->snapshot;
        $article->fill($snapshot['attributes']);
        $mustReturnToReview = in_array($article->getRawOriginal('status'), ['approved', 'published', 'rejected'], true);

        if ($mustReturnToReview) {
            $article->published_at = null;
        }

        $article->save();
        if ($mustReturnToReview && $article->status !== 'submitted') {
            $article->status = 'submitted';
            $article->published_at = null;
            $article->save();
        }
        $article->relatedArticles()->sync($snapshot['related_article_ids'] ?? []);
        $article->media()->sync($snapshot['media_ids'] ?? []);
        $article->tags()->sync($snapshot['tag_ids'] ?? []);

        return $this->record($article, $user, 'Restauration de la version '.$version->version_number);
    }
}
