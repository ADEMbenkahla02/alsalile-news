<?php

namespace App\Http\Resources;

use App\Models\Article;
use App\Models\Media;
use App\Services\ArticleContentSanitizer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicArticleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);
        $data['content'] = app(ArticleContentSanitizer::class)->sanitize((string) $this->resource->content);

        if ($this->resource->relationLoaded('author')) {
            $author = $this->resource->getRelation('author');
            $data['author'] = $author === null
                ? null
                : (new PublicArticleAuthorResource($author))->resolve($request);
        }

        if ($this->resource->relationLoaded('relatedArticles')) {
            $data['related_articles'] = $this->resource->getRelation('relatedArticles')
                ->map(static fn (Article $article): array => [
                    'id' => $article->id,
                    'slug' => $article->slug,
                    'title' => $article->title,
                    'title_ar' => $article->title_ar,
                    'summary' => $article->summary,
                    'published_at' => $article->published_at,
                    'section' => $article->section,
                    'author' => $article->author === null
                        ? null
                        : (new PublicArticleAuthorResource($article->author))->resolve($request),
                ])
                ->all();
        }

        if ($this->resource->relationLoaded('media')) {
            $media = $this->resource->getRelation('media');
            $mediaResource = app(PublicArticleMediaResource::class);
            $data['media'] = $media
                ->map(fn (Media $mediaItem): array => $mediaResource->serialize($this->resource, $mediaItem))
                ->all();

            foreach ($media as $mediaItem) {
                $editorialUrl = route('editorial.media.file', $mediaItem);
                $publicUrl = route('api.v1.articles.media', [$this->resource, $mediaItem]);
                $data['content'] = str_replace(
                    [$editorialUrl, route('editorial.media.file', $mediaItem, false)],
                    [$publicUrl, route('api.v1.articles.media', [$this->resource, $mediaItem], false)],
                    $data['content'],
                );
            }
        }

        return $data;
    }
}
