<?php

namespace App\Http\Resources;

use App\Models\Article;
use App\Models\Media;

class PublicArticleMediaResource
{
    /**
     * @return array<string, int|string|null>
     */
    public function serialize(Article $article, Media $media): array
    {
        return [
            'url' => route('api.v1.articles.media', [$article, $media]),
            'mime_type' => $media->mime_type,
            'width' => $media->width,
            'height' => $media->height,
            'alt_text' => $media->alt_text,
            'caption' => $media->caption,
            'credit' => $media->credit,
        ];
    }
}
